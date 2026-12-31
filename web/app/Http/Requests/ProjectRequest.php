<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Project;
use Dbsnag\Database;
use Dbsnag\Mark;
use Dbsnag\Problem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/** @phpstan-import-type Place from Project */
final class ProjectRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        $rules = ['name' => ['required', 'string', 'max:100'], 'kind' => ['required', 'in:mysql,postgres']];
        foreach (['source', 'target'] as $which) {
            $rules += [
                "$which.host" => ['required', 'string', 'max:255', 'regex:/^[\w.:-]+$/D'],
                "$which.port" => ['required', 'integer', 'between:1,65535'],
                "$which.database" => ['required', 'string', 'max:64'],
                "$which.user" => ['required', 'string', 'max:128'],
                "$which.password" => ['nullable', 'string', 'max:255'],
            ];
        }

        return $rules;
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        $names = [];
        foreach (['source', 'target'] as $which) {
            foreach (['host', 'port', 'database', 'user', 'password'] as $field) {
                $names["$which.$field"] = $field;
            }
        }

        return $names;
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            foreach (['source', 'target'] as $which) {
                $old = $this->saved($which);
                // Otherwise the password could be sent to another server without anybody knowing it.
                if ($old !== null && $old['password'] !== '' && $this->string("$which.password")->isEmpty() && array_diff_assoc($this->login($which), $old) !== []) {
                    $validator->errors()->add("$which.password", 'Give the password again, because the server or the user is another one now.');
                }
            }
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $which = 'source';
            try {
                $source = Database::source(Project::address($this->place('source')));
                $which = 'target';
                Mark::check($source, Database::target(Project::address($this->place('target'))));
            } catch (Problem $problem) {
                $validator->errors()->add("$which.host", $problem->getMessage());
            }
        }];
    }

    /** @return Place */
    public function place(string $which): array
    {
        $password = $this->string("$which.password")->toString();

        return ['kind' => $this->input('kind') === 'postgres' ? 'postgres' : 'mysql', ...$this->login($which), 'database' => $this->string("$which.database")->toString(), 'password' => $password === '' ? $this->saved($which)['password'] ?? '' : $password];
    }

    /** @return array{host: string, port: int, user: string} */
    private function login(string $which): array
    {
        return ['host' => $this->string("$which.host")->toString(), 'port' => $this->integer("$which.port"), 'user' => $this->string("$which.user")->toString()];
    }

    /** @return Place|null */
    private function saved(string $which): ?array
    {
        $project = $this->route('project');

        return $project instanceof Project ? ($which === 'source' ? $project->source : $project->target) : null;
    }
}
