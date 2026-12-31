<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Model::shouldBeStrict();
        // Whoever guesses can change the name or the address, but not both limits.
        RateLimiter::for('login', static fn (Request $request): array => [
            Limit::perMinute(5)->by('name '.mb_strtolower($request->string('name')->toString())),
            Limit::perMinute(20)->by('ip '.$request->ip()),
        ]);
    }
}
