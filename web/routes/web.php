<?php

declare(strict_types=1);

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AnswerController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\RunController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function (): void {
    Route::get('setup', [AccountController::class, 'setup'])->name('setup');
    Route::post('setup', [AccountController::class, 'create']);
    Route::get('login', [AccountController::class, 'show'])->name('login');
    Route::post('login', [AccountController::class, 'login'])->middleware('throttle:login');
});

Route::middleware('auth')->group(function (): void {
    Route::get('/', [ProjectController::class, 'index'])->name('home');
    Route::resource('projects', ProjectController::class)->except('index');
    Route::put('projects/{project}/columns', [AnswerController::class, 'columns']);
    Route::put('projects/{project}/rows', [AnswerController::class, 'rows']);
    Route::put('projects/{project}/links', [AnswerController::class, 'link']);
    Route::put('projects/{project}/allowed', [AnswerController::class, 'allow']);
    Route::get('projects/{project}/dbsnag.json', [AnswerController::class, 'download']);
    Route::post('projects/{project}/settings', [AnswerController::class, 'upload']);
    Route::post('projects/{project}/runs', [RunController::class, 'store'])->name('runs.store');
    Route::get('runs/{run}', [RunController::class, 'show'])->name('runs.show');
    Route::post('runs/{run}/stop', [RunController::class, 'stop'])->name('runs.stop');
    Route::post('logout', [AccountController::class, 'logout'])->name('logout');
});
