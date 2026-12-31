<?php

declare(strict_types=1);

use App\Http\Controllers\AccountController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::middleware('guest')->group(function (): void {
    Route::get('setup', [AccountController::class, 'setup'])->name('setup');
    Route::post('setup', [AccountController::class, 'create']);
    Route::get('login', [AccountController::class, 'show'])->name('login');
    Route::post('login', [AccountController::class, 'login'])->middleware('throttle:login');
});

Route::middleware('auth')->group(function (): void {
    Route::get('/', fn () => Inertia::render('Home'))->name('home');
    Route::post('logout', [AccountController::class, 'logout'])->name('logout');
});
