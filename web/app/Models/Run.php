<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Status;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One start of dbsnag.
 *
 * @property int $id
 * @property int $project_id
 * @property 'scan'|'copy' $kind
 * @property Status $status
 * @property string $log what the command said
 * @property array<string, mixed>|null $report
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable|null $finished_at
 * @property-read Project $project
 */
#[Fillable(['kind'])]
final class Run extends Model
{
    /** @var array<string, string> */
    protected $attributes = ['status' => 'waiting', 'log' => ''];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['status' => Status::class, 'report' => 'array', 'started_at' => 'immutable_datetime', 'finished_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @param Builder<Run> $query */
    public function scopeActive(Builder $query): void
    {
        $query->whereIn('status', Status::active());
    }

    /** @return array<string, mixed> without the log and the report, which can be long */
    public function shown(): array
    {
        return ['id' => $this->id, 'kind' => $this->kind, 'status' => $this->status, 'startedAt' => $this->started_at, 'finishedAt' => $this->finished_at];
    }
}
