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
 * For a smaller copy, "rows" says where to start: {"customers": 100} or {"customers": "country = 'DE'"}. And
 * "links" names what points to another table without a foreign key: {"orders.customer_id": "customers.id"}, or "no".
 *
 * "allowed" says why real values may stay in a column: {"shops.owner": "the owners are on our website"}.
 */
final readonly class Settings
{
    /** The answer to a link that is none */
    private const string NO = 'no';

    /**
     * @param  array<string, array<string, string|array<string, string>>>  $tables
     * @param  array<string, int|string>  $rows  how many rows of a table to start with, or a condition in SQL
     * @param  array<string, string>  $links
     * @param  array<string, string>  $allowed  why, by table and column
     */
    private function __construct(private array $tables, public array $rows = [], private array $links = [], public array $allowed = []) {}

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
        $read = is_array($read) ? $read + ['tables' => [], 'rows' => [], 'links' => [], 'allowed' => []] : [];
        if (! is_array($read['tables'] ?? null) || ! is_array($read['rows']) || ! is_array($read['links']) || ! is_array($read['allowed']) || count($read) !== 4) {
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

        $links = [];
        foreach ($read['links'] as $from => $to) {
            if (! is_string($to) || (! self::isOpen($to) && $to !== self::NO && ! str_contains($to, '.'))) {
                throw new Problem("The link of $from has to name a table and its column, such as \"customers.id\", or be \"no\".");
            }
            $links[(string) $from] = $to;
        }

        $allowed = [];
        foreach ($read['allowed'] as $place => $reason) {
            if (! is_string($reason) || trim($reason) === '') {
                throw new Problem("Say why real values may stay in $place.");
            }
            $allowed[(string) $place] = $reason;
        }

        return new self($tables, $rows, $links, $allowed);
    }

    /** The structure with the links a person named. */
    public function link(Schema $schema): Schema
    {
        $places = [];
        foreach ($schema->tables as $table) {
            foreach ($table->columns as $column) {
                $places["$table->name.$column->name"] = [$table, $column];
            }
        }
        $tables = $schema->tables;
        foreach ($this->links as $from => $to) {
            if ($to === self::NO || self::isOpen($to)) {
                continue;
            }
            foreach ([$from, $to] as $name) {
                if (! isset($places[$name])) {
                    throw new Problem("The settings name the link $from to $to, but there is no $name.");
                }
            }
            $table = $tables[$places[$from][0]->name];
            $tables[$table->name] = new Table($table->name, $table->columns, $table->primaryKey, $table->uniqueKeys, [...$table->foreignKeys, new ForeignKey('', [$places[$from][1]->name], $places[$to][0]->name, [$places[$to][1]->name], false)], $table->different);
        }

        return new Schema($tables, $schema->views);
    }

    /**
     * @param  array<string, string>  $guesses
     * @return array<string, string> those a person said nothing about
     */
    public function openLinks(array $guesses): array
    {
        return array_filter($guesses, fn (string $from): bool => self::isOpen($this->links[$from] ?? '?'), ARRAY_FILTER_USE_KEY);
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

    /**
     * Writes the open questions beside the answers there already are.
     *
     * @param  array<string, string>  $guesses  links that a person has to confirm
     */
    public function with(Scan $scan, array $guesses = []): string
    {
        $links = [...$this->links, ...array_map(static fn (string $to): string => "? $to", $this->openLinks($guesses))];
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

        return json_encode([...$this->rows === [] ? [] : ['rows' => (object) $this->rows], ...$links === [] ? [] : ['links' => (object) $links], ...$this->allowed === [] ? [] : ['allowed' => (object) $this->allowed], 'tables' => (object) $tables], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR)."\n";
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
