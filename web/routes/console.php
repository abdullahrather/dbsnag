<?php

declare(strict_types=1);

use App\Enums\Status;
use App\Models\Run;
use Illuminate\Support\Facades\Artisan;

/** Runs at every start: whatever was running before broke off with the program itself. */
Artisan::command('runs:recover', function (): void {
    Run::query()->active()->where('status', '!=', Status::Waiting)->update(['status' => Status::Failed, 'finished_at' => now()]);
})->purpose('Marks what was running when dbsnag was shut down as failed');
