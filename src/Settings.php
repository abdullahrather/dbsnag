<?php

declare(strict_types=1);

namespace Dbsnag;

use Dbsnag\Find\Certainty;
use Dbsnag\Find\Finding;
use Dbsnag\Find\Kind;
use Dbsnag\Find\Question;
use Dbsnag\Find\Scan;
use JsonException;

/**
 * What a person said about the columns, kept in a file beside the project:
 *
 *     {"tables": {"members": {"poblacion": "city", "payload": {"client.name": "full name"}}, "*": {"description": "keep"}}}
 *
 * The table * stands for all tables. A question not answered yet stands there with a ? in front.
 *
 * For a smaller copy, "rows" says where to start: {"customers": 100} or {"customers": "country = 'DE'"}.
 */
final readonly class Settings
{
    /**
     * @param  array<string, array<string, string|array<string, string>>>  $tables
     * @param  array<string, int|string>  $rows  how many rows of a table to start with, or a condition in SQL
     */
    private function __construct(private array $tables, public array $rows = []) {}

    public static function none(): self
    {
        return new self([]);
    }

    public static function parse(string $json): self
    {
        try {
            $read = json_decode($json, true, 8, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new Problem('The settings are no valid JSON: '.$e->getMessage().'.');
        }
        $read = is_array($read) ? $read + ['tables' => [], 'rows' => []] : [];
        if (! is_array($read['tables'] ?? null) || ! is_array($read['rows']) || count($read) !== 2) {
            throw new Problem('The settings have to look like {"tables": {"members": {"town": "city"}}}.');
        }
        $tables = [];
        foreach ($read['tables'] as $table => $columns) {
            if (! is_array($columns)) {
                throw new Problem("The settings of the table $table have to name its columns.");
            }
            foreach ($columns as $column => $said) {
                $fields = [];
                foreach (is_array($said) ? $said : ['' => $said] as $path => $answer) {
                    if (! is_string($answer) || (! self::isOpen($answer) && self::meaning($answer) === null)) {
                        throw new Problem("I don't understand the setting of $table.$column. It can be one of: ".implode(', ', self::allowed()).'.');
                    }
                    $fields[(string) $path] = $answer;
                }
                $tables[(string) $table][(string) $column] = is_array($said) ? $fields : $fields[''];
            }
        }

        $rows = [];
        foreach ($read['rows'] as $table => $which) {
            if ((! is_int($which) || $which < 0) && (! is_string($which) || trim($which) === '')) {
                throw new Problem("The rows of $table to start with have to be a number, or a condition such as \"id < 100\".");
            }
            $rows[(string) $table] = $which;
        }

        return new self($tables, $rows);
    }

    /** @return list<string> */
    public static function allowed(): array
    {
        return [...array_column(Answer::cases(), 'value'), ...array_column(Kind::cases(), 'value')];
    }

    /** @param string|null $path the field, when the column holds JSON */
    public function answer(string $table, string $column, ?string $path = null): Kind|Answer|null
    {
        foreach ([$table, '*'] as $name) {
            $said = $this->tables[$name][$column] ?? null;
            if (is_array($said)) {
                $said = $said[$path ?? ''] ?? null;
            } elseif ($said !== null && $path !== null && ! in_array(self::meaning($said), [Answer::Keep, Answer::Empty, Answer::Filler], true)) {
                // The fields of a JSON value differ, so one kind for all of them would be wrong.
                $said = null;
            }
            if ($said !== null && self::meaning($said) !== null) {
                return self::meaning($said);
            }
        }

        return null;
    }

    /** The scan as it is with the answers: what a person said counts more than what was found. */
    public function apply(Scan $scan): Scan
    {
        $findings = [];
        $done = [];
        foreach ([...$scan->findings, ...$scan->questions] as $place) {
            $answer = $this->answer($place->table, $place->column, $place->path);
            if ($answer === null) {
                if ($place instanceof Finding) {
                    $findings[] = $place;
                }
            } elseif ($answer instanceof Kind && ! isset($done[$place->table][$place->column][$place->path ?? ''])) {
                $findings[] = new Finding($place->table, $place->column, $place->path, $answer, Certainty::Sure, false, 'the settings say so');
                $done[$place->table][$place->column][$place->path ?? ''] = true;
            } elseif ($answer === Answer::Text && $place instanceof Finding && $place->inside) {
                $findings[] = $place;
            }
        }
        $isOpen = fn (Question $question): bool => $this->answer($question->table, $question->column, $question->path) === null;

        return new Scan($findings, $scan->rows, array_values(array_filter($scan->questions, $isOpen)));
    }

    /** Writes the open questions beside the answers there already are. */
    public function with(Scan $scan): string
    {
        $tables = $this->tables;
        foreach ($this->apply($scan)->questions as $question) {
            $said = $tables[$question->table][$question->column] ?? [];
            if ($question->path === null && ! is_array($said)) {
                $said = [];
            }
            if ($question->path === null && $said === []) {
                $tables[$question->table][$question->column] = "? $question->reason";
            } else {
                $tables[$question->table][$question->column] = [...is_array($said) ? $said : ['' => $said], $question->path ?? '' => "? $question->reason"];
            }
        }

        return json_encode([...$this->rows === [] ? [] : ['rows' => (object) $this->rows], 'tables' => (object) $tables], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR)."\n";
    }

    private static function meaning(string $said): Kind|Answer|null
    {
        return Answer::tryFrom($said) ?? Kind::tryFrom($said);
    }

    private static function isOpen(string $said): bool
    {
        return str_starts_with($said, '?');
    }
}
