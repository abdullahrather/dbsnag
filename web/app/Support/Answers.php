<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Project;
use Dbsnag\Problem;
use Dbsnag\Settings;
use stdClass;

/**
 * What the last search found, together with what a person said about it.
 *
 * @phpstan-type Shown array{table: string, column: string, path: string|null, found: list<string>, reason: string, isOpen: bool, answer: string|null}
 */
final readonly class Answers
{
    private const string OPEN = '? ';

    public function __construct(private Project $project) {}

    /** @return list<Shown> */
    public function places(): array
    {
        $settings = $this->settings();
        $places = [];
        foreach (['findings', 'questions'] as $list) {
            foreach ($this->listed($list) as $item) {
                [$table, $column, $path, $reason] = [self::text($item, 'table'), self::text($item, 'column'), isset($item['path']) ? self::text($item, 'path') : null, self::text($item, 'reason')];
                $key = json_encode([$table, $column, $path], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
                $answer = $settings->answer($table, $column, $path)?->value;
                $places[$key] ??= ['table' => $table, 'column' => $column, 'path' => $path, 'found' => [], 'reason' => $reason, 'isOpen' => false, 'answer' => $answer];
                if ($list === 'questions') {
                    $places[$key]['reason'] = $reason;
                    $places[$key]['isOpen'] = $answer === null;
                } elseif (($item['certainty'] ?? null) !== 'possible') {
                    $places[$key]['found'][] = self::text($item, 'kind').(($item['inside'] ?? false) === true ? ' in texts' : '');
                }
            }
        }
        usort($places, static fn (array $a, array $b): int => [$a['table'], $a['column'], $a['path'] ?? ''] <=> [$b['table'], $b['column'], $b['path'] ?? '']);

        return $places;
    }

    /** @return list<array{from: string, to: string, answer: string|null}> what may point to another table */
    public function links(): array
    {
        // Only a smaller copy needs to know them.
        if (($this->project->settings['rows'] ?? []) === []) {
            return [];
        }
        $said = $this->project->settings['links'] ?? [];
        $links = [];
        foreach ($this->listed('links') as $item) {
            $from = self::text($item, 'from');
            $answer = is_array($said) && is_string($said[$from] ?? null) && ! str_starts_with($said[$from], self::OPEN) ? $said[$from] : null;
            $links[] = ['from' => $from, 'to' => self::text($item, 'to'), 'answer' => $answer];
        }

        return $links;
    }

    public function countOpen(): int
    {
        return count(array_filter($this->places(), static fn (array $place): bool => $place['isOpen'])) + count(array_filter($this->links(), static fn (array $link): bool => $link['answer'] === null));
    }

    /** @param string|null $answer null to take it back */
    public function say(string $table, string $column, ?string $path, ?string $answer): void
    {
        $tables = is_array($this->project->settings['tables'] ?? null) ? $this->project->settings['tables'] : [];
        $columns = is_array($tables[$table] ?? null) ? $tables[$table] : [];
        $said = $columns[$column] ?? [];
        // An answer for the column as a whole stands under an empty path once its fields have answers of their own.
        $said = is_array($said) ? $said : ['' => $said];
        $said[$path ?? ''] = $answer;
        $said = array_filter($said, static fn (mixed $one): bool => $one !== null);
        $columns[$column] = array_keys($said) === [''] ? $said[''] : $said;
        $tables[$table] = array_filter($columns, static fn (mixed $one): bool => $one !== []);
        $this->write('tables', array_filter($tables));
    }

    /** Adds what a copy asked for, because the database has changed since the last search. */
    public function add(mixed $report): void
    {
        $scan = $this->project->scan;
        if ($scan === null || ! is_array($report)) {
            return;
        }
        foreach (['questions', 'links'] as $list) {
            $old = is_array($scan[$list] ?? null) ? $scan[$list] : [];
            $places = array_map(self::place(...), $old);
            foreach (is_array($report[$list] ?? null) ? $report[$list] : [] as $item) {
                if (! in_array(self::place($item), $places, true)) {
                    $old[] = $item;
                }
            }
            $scan[$list] = array_values($old);
        }
        $this->project->scan = $scan;
        $this->project->save();
    }

    /** @param array<array-key, mixed> $value */
    public function write(string $part, array $value): void
    {
        $settings = [...$this->project->settings, $part => $value];
        self::check($settings);
        $this->project->settings = array_filter($settings, static fn (mixed $one): bool => $one !== []);
        $this->project->save();
    }

    /**
     * As it stands in a dbsnag.json.
     *
     * @param  array<string, mixed>  $settings
     */
    public static function json(array $settings): string
    {
        $parts = array_map(static fn (mixed $part): mixed => is_array($part) ? (object) $part : $part, $settings);

        return json_encode((object) ($parts + ['tables' => new stdClass]), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
    }

    /**
     * @param  array<string, mixed>  $settings
     *
     * @throws Problem
     */
    public static function check(array $settings): Settings
    {
        return Settings::parse(self::json($settings));
    }

    private function settings(): Settings
    {
        return self::check($this->project->settings);
    }

    /** @return list<array<array-key, mixed>> */
    private function listed(string $list): array
    {
        $items = $this->project->scan[$list] ?? null;

        return is_array($items) ? array_values(array_filter($items, is_array(...))) : [];
    }

    /** @return list<mixed> */
    private static function place(mixed $item): array
    {
        return is_array($item) ? [$item['table'] ?? $item['from'] ?? null, $item['column'] ?? null, $item['path'] ?? null] : [];
    }

    /** @param array<array-key, mixed> $item */
    private static function text(array $item, string $name): string
    {
        return is_string($item[$name] ?? null) ? $item[$name] : '';
    }
}
