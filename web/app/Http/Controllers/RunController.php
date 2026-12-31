<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\Status;
use App\Jobs\RunDbsnag;
use App\Models\Project;
use App\Models\Run;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

final class RunController
{
    public function store(Request $request, Project $project): RedirectResponse
    {
        $request->validate(['kind' => ['required', 'in:scan,copy']]);
        // The table of runs is locked with the first write, so two clicks don't start two runs.
        $run = DB::transaction(static function () use ($request, $project): ?Run {
            $project->touch();
            if ($project->runs()->active()->exists()) {
                return null;
            }

            return $project->runs()->create(['kind' => $request->string('kind')->toString()]);
        });
        if ($run !== null) {
            RunDbsnag::dispatch($run->id);
        }

        return redirect()->route('runs.show', $run ?? $project->runs()->active()->firstOrFail());
    }

    public function show(Run $run): Response
    {
        return Inertia::render('Run', [
            'run' => [...$run->shown(), 'log' => mb_scrub($run->log), 'report' => $run->report],
            'project' => ['id' => $run->project->id, 'name' => $run->project->name],
        ]);
    }

    public function stop(Run $run): RedirectResponse
    {
        Run::query()->whereKey($run->id)->where('status', Status::Waiting)->update(['status' => Status::Stopped, 'finished_at' => now()]);
        Run::query()->whereKey($run->id)->where('status', Status::Running)->update(['status' => Status::Stopping]);

        return redirect()->route('runs.show', $run);
    }
}
