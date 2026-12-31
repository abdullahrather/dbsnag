<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** The one account of this installation: whoever opens it first makes it. */
final class AccountController
{
    public function setup(): Response|RedirectResponse
    {
        return User::query()->exists() ? redirect()->route('login') : Inertia::render('SignIn', ['isNew' => true]);
    }

    public function create(Request $request): RedirectResponse
    {
        $request->validate(['name' => ['required', 'string', 'max:60'], 'password' => ['required', 'confirmed', Password::min(12)]]);
        // Two visitors at the same moment may not both get in.
        $user = DB::transaction(static function () use ($request): User {
            abort_if(User::query()->exists(), 403);

            return User::query()->forceCreate(['id' => 1, 'name' => $request->string('name')->toString(), 'password' => $request->string('password')->toString()]);
        });
        Auth::login($user);
        $request->session()->regenerate();

        return redirect('/');
    }

    public function show(): Response|RedirectResponse
    {
        return User::query()->exists() ? Inertia::render('SignIn', ['isNew' => false]) : redirect()->route('setup');
    }

    public function login(Request $request): RedirectResponse
    {
        $request->validate(['name' => ['required', 'string'], 'password' => ['required', 'string']]);
        if (! Auth::attempt(['name' => $request->string('name')->toString(), 'password' => $request->string('password')->toString()])) {
            throw ValidationException::withMessages(['name' => 'Name or password is wrong.']);
        }
        $request->session()->regenerate();

        return redirect()->intended('/');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
