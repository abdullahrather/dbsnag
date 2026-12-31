<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\Status;
use App\Models\Project;
use App\Models\Run;
use App\Support\Answers;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;
use Throwable;

/** Starts the command in a process of its own, writes down what it says, and stops it when a person asks for that. */
final class RunDbsnag implements ShouldQueue
{
    use Queueable;

    /** A large database takes hours. */
    public int $timeout = 0;

    public int $tries = 1;

    public function __construct(private readonly int $run) {}

    public function handle(): void
    {
        $run = Run::query()->with('project')->find($this->run);
        // Deleted or stopped while it was waiting
        if ($run === null || Run::query()->whereKey($run->id)->where('status', Status::Waiting)->update(['status' => Status::Running, 'started_at' => now()]) === 0) {
            return;
        }
        $folder = storage_path('app/private/run-'.$run->id);
        File::ensureDirectoryExists($folder, 0700);
        try {
            $this->start($run->refresh(), $folder);
        } finally {
            File::deleteDirectory($folder);
        }
    }

    private function start(Run $run, string $folder): void
    {
        $project = $run->project;
        // A scan shows everything that is there to be said about, also what already has an answer.
        $settings = $run->kind === 'scan' ? array_intersect_key($project->settings, ['rows' => true]) : $project->settings;
        File::put("$folder/dbsnag.json", Answers::json($settings));

        // The rest of the environment, such as the key of this application, is none of its business.
        $env = ['DBSNAG_FROM' => Project::url($project->source), 'DBSNAG_TO' => Project::url($project->target)];
        foreach (array_keys(getenv() + $_ENV) as $name) {
            $env[(string) $name] ??= false;
        }
        $process = new Process(
            [PHP_BINARY, base_path('vendor/abdullahrather/dbsnag/bin/dbsnag'), $run->kind, "--settings=$folder/dbsnag.json", "--report=$folder/report.json", ...$run->kind === 'copy' ? ['--replace'] : []],
            env: $env,
            timeout: null,
        );
        $process->start();
        $isStopped = false;
        while ($process->isRunning()) {
            usleep(300_000);
            $this->write($run, $process);
            if (! $isStopped && Run::query()->whereKey($run->id)->whereIn('status', [Status::Running])->doesntExist()) {
                $isStopped = true;
                $process->stop(5);
            }
        }
        $this->write($run, $process);

        $report = is_file("$folder/report.json") ? json_decode(File::get("$folder/report.json"), true, flags: JSON_THROW_ON_ERROR) : null;
        $run->report = is_array($report) ? array_filter($report, is_string(...), ARRAY_FILTER_USE_KEY) : null;
        $run->status = match (true) {
            $isStopped => Status::Stopped,
            $process->getExitCode() === 0 => Status::Done,
            $process->getExitCode() === 1 && $run->report !== null => Status::Left,
            ($run->report['result'] ?? null) === 'open questions' => Status::Asked,
            default => Status::Failed,
        };
        $run->finished_at = now()->toImmutable();
        $run->save();
        if ($run->status === Status::Asked) {
            (new Answers($project))->add($run->report);
        }
        if ($run->kind === 'scan' && $run->status === Status::Done) {
            $project->forceFill(['scan' => $run->report, 'scanned_at' => $run->finished_at])->save();
        }
    }

    private function write(Run $run, Process $process): void
    {
        $new = $process->getIncrementalOutput().$process->getIncrementalErrorOutput();
        $process->clearOutput()->clearErrorOutput();
        if ($new !== '') {
            DB::update('UPDATE runs SET log = log || ? WHERE id = ?', [$new, $run->id]);
        }
    }

    public function failed(?Throwable $problem): void
    {
        Run::query()->whereKey($this->run)->active()->update(['status' => Status::Failed, 'finished_at' => now()]);
    }
}
