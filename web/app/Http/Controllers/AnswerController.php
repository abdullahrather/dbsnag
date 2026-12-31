<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Project;
use App\Support\Answers;
use Dbsnag\Problem;
use Dbsnag\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** What a person says about the columns, the rows and the links. All of it is what a dbsnag.json holds. */
final class AnswerController
{
    public function columns(Request $request, Project $project): RedirectResponse
    {
        /** @var array{places: list<array{table: string, column: string, path?: string|null}>, answer?: string|null} $data */
        $data = $request->validate([
            'places' => ['required', 'array', 'list', 'max:5000'],
            'places.*.table' => ['required', 'string', 'max:64'],
            'places.*.column' => ['required', 'string', 'max:64'],
            'places.*.path' => ['nullable', 'string', 'max:1000'],
            'answer' => ['nullable', Rule::in(Settings::allowed())],
        ]);
        $answers = new Answers($project);
        foreach ($data['places'] as $place) {
            $answers->say($place['table'], $place['column'], $place['path'] ?? null, $data['answer'] ?? null);
        }

        return back();
    }

    public function rows(Request $request, Project $project): RedirectResponse
    {
        /** @var array{rows: list<array{table: string, which: string}>} $data */
        $data = $request->validate(['rows' => ['present', 'array', 'list'], 'rows.*.table' => ['required', 'string', 'distinct', 'max:64'], 'rows.*.which' => ['required', 'string', 'max:1000']]);
        $rows = [];
        foreach ($data['rows'] as ['table' => $table, 'which' => $which]) {
            $rows[$table] = ctype_digit($which) ? (int) $which : $which;
        }

        return $this->write($project, 'rows', $rows, 'rows')->with('notice', $rows === [] ? 'The copy gets all rows.' : 'Saved.');
    }

    public function link(Request $request, Project $project): RedirectResponse
    {
        $request->validate(['from' => ['required', 'string'], 'to' => ['required', 'string']]);
        $links = is_array($project->settings['links'] ?? null) ? $project->settings['links'] : [];

        return $this->write($project, 'links', [...$links, $request->string('from')->toString() => $request->string('to')->toString()], 'to');
    }

    public function allow(Request $request, Project $project): RedirectResponse
    {
        $request->validate(['place' => ['required', 'string'], 'reason' => ['required', 'string', 'max:300']]);
        $allowed = is_array($project->settings['allowed'] ?? null) ? $project->settings['allowed'] : [];

        return $this->write($project, 'allowed', [...$allowed, $request->string('place')->toString() => $request->string('reason')->toString()], 'reason')->with('notice', 'Saved. It counts from the next copy on.');
    }

    public function download(Project $project): Response
    {
        return response(Answers::json($project->settings), headers: ['Content-Type' => 'application/json', 'Content-Disposition' => 'attachment; filename="dbsnag.json"']);
    }

    public function upload(Request $request, Project $project): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:2048']]);
        $file = $request->file('file');
        $json = $file instanceof UploadedFile ? (string) $file->get() : '';
        try {
            Settings::parse($json);
        } catch (Problem $problem) {
            throw ValidationException::withMessages(['file' => $problem->getMessage()]);
        }
        /** @var array<string, mixed> $settings */
        $settings = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        $project->settings = $settings;
        $project->save();

        return back()->with('notice', 'Your settings are taken over.');
    }

    /** @param array<array-key, mixed> $value */
    private function write(Project $project, string $part, array $value, string $field): RedirectResponse
    {
        try {
            (new Answers($project))->write($part, $value);
        } catch (Problem $problem) {
            throw ValidationException::withMessages([$field => $problem->getMessage()]);
        }

        return back();
    }
}
