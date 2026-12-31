<?php

declare(strict_types=1);

use App\Http\Middleware\Headers;
use App\Http\Middleware\Inertia;
use App\Models\User;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__.'/../routes/web.php', commands: __DIR__.'/../routes/console.php', health: '/up')
    ->withMiddleware(function (Middleware $middleware): void {
        // Behind another server that does the HTTPS. Only its word about the visitor's address counts then.
        $middleware->trustProxies(at: getenv('TRUSTED_PROXIES') ?: []);
        $middleware->web(append: [Headers::class, Inertia::class]);
        $middleware->redirectGuestsTo(fn (): string => User::query()->exists() ? route('login') : route('setup'));
        $middleware->redirectUsersTo('/');
    })
    ->withExceptions(function (Exceptions $exceptions): void {})
    ->create();
