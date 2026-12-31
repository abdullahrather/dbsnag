<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\ProjectRequest;
use App\Models\Project;
use App\Models\Run;
use App\Support\Answers;
use Dbsnag\Answer;
use Dbsnag\Find\Kind;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final class ProjectController
{
    public function index(): Response
    {
        return Inertia::render('Home', ['projects' => Project::query()->with('lastRun')->orderBy('name')->get()->map(static fn (Project $project): array => [
            'id' => $project->id,
            'name' => $project->name,
            'source' => Project::shown($project->source),
            'target' => Project::shown($project->target),
            'lastRun' => $project->lastRun?->shown(),
            'open' => (new Answers($project))->countOpen(),
        ])]);
    }

    public function create(): Response
    {
        return Inertia::render('Edit', ['project' => null]);
    }

    public function store(ProjectRequest $request): RedirectResponse
    {
        $project = Project::query()->create(['name' => $request->string('name')->toString(), 'source' => $request->place('source'), 'target' => $request->place('target')]);

        return redirect()->route('projects.show', $project);
    }

    public function show(Project $project): Response
    {
        $answers = new Answers($project);

        return Inertia::render('Project', [
            'project' => ['id' => $project->id, 'name' => $project->name, 'source' => Project::shown($project->source), 'target' => Project::shown($project->target), 'scannedAt' => $project->scanned_at],
            'places' => $project->scan === null ? null : $answers->places(),
            'links' => $answers->links(),
            'tables' => $project->scan['tables'] ?? [],
            'rows' => (object) (is_array($project->settings['rows'] ?? null) ? $project->settings['rows'] : []),
            'choices' => ['kinds' => array_column(Kind::cases(), 'value'), 'others' => array_column(Answer::cases(), 'value')],
            'runs' => $project->runs()->select(['id', 'project_id', 'kind', 'status', 'started_at', 'finished_at'])->limit(20)->get()->map(static fn (Run $run): array => $run->shown()),
        ]);
    }

    public function edit(Project $project): Response
    {
        return Inertia::render('Edit', ['project' => ['id' => $project->id, 'name' => $project->name, 'source' => Project::shown($project->source), 'target' => Project::shown($project->target)]]);
    }

    public function update(ProjectRequest $request, Project $project): RedirectResponse
    {
        $project->update(['name' => $request->string('name')->toString(), 'source' => $request->place('source'), 'target' => $request->place('target')]);

        return redirect()->route('projects.show', $project)->with('notice', 'Saved.');
    }

    public function destroy(Project $project): RedirectResponse
    {
        abort_if($project->runs()->active()->exists(), 409, 'Stop what is running first.');
        $project->delete();

        return redirect('/')->with('notice', "$project->name is removed from here. Both databases stay as they are.");
    }
}
