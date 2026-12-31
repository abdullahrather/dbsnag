<?php

declare(strict_types=1);

namespace Dbsnag\Replace;

use Closure;
use Dbsnag\Answer;
use Dbsnag\Column;
use Dbsnag\Database;
use Dbsnag\Find\Certainty;
use Dbsnag\Find\Kind;
use Dbsnag\Find\Names;
use Dbsnag\Find\Patterns;
use Dbsnag\Find\Scan;
use Dbsnag\ForeignKey;
use Dbsnag\Json;
use Dbsnag\Problem;
use Dbsnag\Schema;
use Dbsnag\Serialized;
use Dbsnag\Settings;
use Dbsnag\Table;

/** Decides for every column what happens to its values, and does it row by row. */
final class Replacer
{
    private const array NUMBERS = ['tinyint', 'smallint', 'mediumint', 'int', 'bigint', 'decimal', 'float', 'double', 'year'];

    /** @var array<string, array<string, array<string, Kind|list<Kind>>>> by table, column and path; a list for texts with data inside */
    private array $plan = [];

    /** @var array<string, array<string, int|null>> the length a value may have, where linked columns allow different ones */
    private array $lengths = [];

    /** @var array<string, array<string, true>> */
    private array $unique = [];

    /** @var array<string, true> tables of which only a part was looked at */
    private array $partly = [];

    /** @var array<string, array<string, Answer>> what a person said about the column as a whole */
    private array $said = [];

    /** @var array<string, bool> columns to search as texts, and whether anything was found in them */
    private array $texted = [];

    private readonly Texts $texts;

    public function __construct(private readonly Schema $schema, Scan $scan, private readonly Fake $fake, private readonly Settings $settings)
    {
        $this->texts = new Texts($fake);
        foreach ($scan->findings as $finding) {
            $path = $finding->path ?? '';
            $before = $this->plan[$finding->table][$finding->column][$path] ?? [];
            if ($finding->certainty === Certainty::Possible) {
                // Whatever the column is: an address in it could get mail from a test. But 10.2.3.4 may be a version.
                if ($finding->kind !== Kind::Ip) {
                    $this->plan[$finding->table][$finding->column][$path] = $before;
                }
            } elseif ($finding->inside) {
                $this->plan[$finding->table][$finding->column][$path] = is_array($before) ? [...$before, $finding->kind] : $before;
            } else {
                $this->plan[$finding->table][$finding->column][$path] = $finding->kind;
            }
        }
        foreach ($scan->rows as $table => $rows) {
            if ($rows['read'] < $rows['all']) {
                $this->partly[$table] = true;
            }
        }
        foreach ($schema->tables as $table) {
            foreach ([$table->primaryKey, $table->different, ...array_values($table->uniqueKeys)] as $key) {
                foreach ($key as $column) {
                    $this->unique[$table->name][$column] = true;
                }
            }
            foreach ($table->columns as $column) {
                $this->lengths[$table->name][$column->name] = $column->length;
                $answer = $settings->answer($table->name, $column->name);
                if ($answer instanceof Kind) {
                    self::check($answer, $table, $column);
                    $this->plan[$table->name][$column->name][''] = $answer;
                } elseif ($answer === Answer::Keep || $answer === Answer::Empty || $answer === Answer::Filler) {
                    unset($this->plan[$table->name][$column->name]['']);
                    $this->said[$table->name][$column->name] = $answer;
                } elseif ($answer === Answer::Text) {
                    $before = $this->plan[$table->name][$column->name][''] ?? [];
                    $this->plan[$table->name][$column->name][''] = is_array($before) ? $before : [];
                    $this->texted["$table->name.$column->name"] = false;
                }
            }
        }
        foreach ($schema->tables as $table) {
            foreach ($this->said[$table->name] ?? [] as $column => $answer) {
                match ($answer) {
                    Answer::Empty => $this->checkEmpty($table, $table->columns[$column]),
                    Answer::Filler => $this->checkFiller($table, $table->columns[$column]),
                    default => null,
                };
            }
        }
        $this->link();
    }

    /** A made-up town doesn't fit into a column for dates. */
    private static function check(Kind $kind, Table $table, Column $column): void
    {
        $fits = match (true) {
            in_array($column->type, ['date', 'datetime', 'timestamp', 'year'], true) => $kind === Kind::Birthday,
            in_array($column->type, self::NUMBERS, true), $column->isText(), $column->type === 'json', str_ends_with($column->type, 'blob'), str_ends_with($column->type, 'binary') => true,
            default => false,
        };
        if (! $fits) {
            throw new Problem("The settings say \"$kind->value\" for $table->name.$column->name, but it holds values of the type $column->type.".($column->nullable ? ' It can be: keep, empty.' : ' It can be: keep.'));
        }
    }

    private function checkEmpty(Table $table, Column $column): void
    {
        $isText = $column->isText() || str_ends_with($column->type, 'blob') || str_ends_with($column->type, 'binary');
        if (! $column->nullable && (! $isText || isset($this->unique[$table->name][$column->name]))) {
            throw new Problem("The settings say \"empty\" for $table->name.$column->name, but the column needs a value.");
        }
    }

    private function checkFiller(Table $table, Column $column): void
    {
        if (! self::isText($column)) {
            throw new Problem("The settings say \"filler\" for $table->name.$column->name, but it holds no texts.");
        }
        if (isset($this->unique[$table->name][$column->name]) || array_filter($table->foreignKeys, static fn (ForeignKey $key): bool => in_array($column->name, $key->columns, true)) !== []) {
            throw new Problem("The settings say \"filler\" for $table->name.$column->name, but its values have to be different or are linked to others. \"ID number\" keeps that.");
        }
    }

    private static function isText(Column $column): bool
    {
        return $column->isText() || $column->type === 'json' || str_ends_with($column->type, 'blob') || str_ends_with($column->type, 'binary');
    }

    /** What a foreign key connects has to get the same values, so both sides are treated alike. */
    private function link(): void
    {
        do {
            $before = [$this->plan, $this->lengths, $this->unique];
            foreach ($this->schema->tables as $table) {
                foreach ($table->foreignKeys as $key) {
                    foreach ($key->columns as $i => $column) {
                        $a = [$table->name, $column];
                        $b = [$key->otherTable, $key->otherColumns[$i]];
                        foreach ([[$a, $b], [$b, $a]] as [[$fromTable, $from], [$toTable, $to]]) {
                            $kind = $this->plan[$fromTable][$from][''] ?? null;
                            if ($kind instanceof Kind && ($this->said[$toTable][$to] ?? null) === Answer::Keep) {
                                throw new Problem("The settings say to keep $toTable.$to, but $fromTable.$from, which is linked to it, gets replaced. Give both the same setting.");
                            }
                            if ($kind instanceof Kind && ! ($this->plan[$toTable][$to][''] ?? null) instanceof Kind) {
                                $this->plan[$toTable][$to][''] = $kind;
                            }
                            if (isset($this->unique[$fromTable][$from])) {
                                $this->unique[$toTable][$to] = true;
                            }
                            $lengths = array_filter([$this->lengths[$fromTable][$from] ?? null, $this->lengths[$toTable][$to] ?? null], is_int(...));
                            $this->lengths[$toTable][$to] = $lengths === [] ? null : min($lengths);
                        }
                    }
                }
            }
        } while ($before !== [$this->plan, $this->lengths, $this->unique]);
    }

    /** Reads the names of all people first, so that texts can be searched for them. */
    public function learn(Database $source): void
    {
        foreach ($this->schema->tables as $table) {
            $names = [];
            foreach ($this->plan[$table->name] ?? [] as $column => $paths) {
                $kind = $paths[''] ?? null;
                if (in_array($kind, [Kind::FirstName, Kind::LastName, Kind::FullName, Kind::Username], true)) {
                    $names[$column] = $kind;
                }
            }
            if ($names === []) {
                continue;
            }
            foreach ($source->each($source->select($table, array_map(strval(...), array_keys($names)))) as $row) {
                foreach ($row as $column => $value) {
                    if ($value !== null && isset($names[$column])) {
                        $this->texts->learn($names[$column], mb_scrub($value));
                    }
                }
            }
        }
    }

    /**
     * @param  array<string, string|null>  $row
     * @return array<string, string|null>
     */
    public function row(Table $table, array $row): array
    {
        foreach ($row as $name => $value) {
            $said = $this->said[$table->name][$name] ?? null;
            if ($said === Answer::Empty) {
                $row[$name] = $value === null || $table->columns[$name]->nullable ? null : '';
            } elseif ($said === Answer::Filler && $value !== null && ! Json::is($value)) {
                $row[$name] = $this->serialized($table, $name, $value, $this->fake->filler(...)) ?? $this->fake->filler($value, $table->columns[$name]->length);
            } elseif ($said !== Answer::Keep && $value !== null && $value !== '') {
                $row[$name] = $this->value($table, $table->columns[$name], $value);
                if (isset($this->texted["$table->name.$name"]) && $row[$name] !== $value) {
                    $this->texted["$table->name.$name"] = true;
                }
            }
        }

        return $row;
    }

    /** @return list<string> columns that a person called texts to search, but in which nothing was found */
    public function silent(): array
    {
        return array_map(strval(...), array_keys(array_filter($this->texted, static fn (bool $isFound): bool => ! $isFound)));
    }

    private function value(Table $table, Column $column, string $value): string
    {
        $paths = $this->plan[$table->name][$column->name] ?? [];
        $isText = self::isText($column);
        if ($paths === [] && ! isset($this->said[$table->name][$column->name]) && ! ($isText && isset($this->partly[$table->name]))) {
            return $value;
        }
        $kind = $paths[''] ?? [];
        if (in_array($column->type, self::NUMBERS, true)) {
            return $kind instanceof Kind ? $this->fake->number($kind, $value) : $value;
        }
        if ($isText && Json::is($value)) {
            // Fields that no row had when the table was looked at, or too many to tell them apart
            $isNew = isset($this->partly[$table->name]) || array_key_exists(Json::ANY, $paths);

            return Json::map($value, $column->name, function (string $path, string $name, string $of, string $text, bool $isNumber) use ($paths, $table, $column, $isNew): ?string {
                $said = $this->settings->answer($table->name, $column->name, $path);
                if ($said === Answer::Keep || ($said === null && ! array_key_exists($path, $paths) && ! $isNew)) {
                    return null;
                }
                if ($said === Answer::Empty) {
                    return $isNumber ? '0' : '';
                }
                if ($said === Answer::Filler) {
                    return $isNumber ? $this->fake->number(Kind::IdNumber, $text) : $this->fake->filler($text);
                }
                $kind = $said === Answer::Text ? (is_array($paths[$path] ?? null) ? $paths[$path] : []) : $said;
                $kind ??= array_key_exists($path, $paths) ? $paths[$path] : Names::kind(new Table($of === '' ? $table->name : $of, [], [], [], []), new Column($name, $isNumber ? 'bigint' : 'varchar', null, true, false, '')) ?? [];

                return match (true) {
                    $isNumber => $kind instanceof Kind ? $this->fake->number($kind, $text) : null,
                    is_array($kind) => $this->texts->replace($text, $kind),
                    default => $this->fake->value($kind, $text),
                };
            });
        }
        $new = ! $isText ? null : $this->serialized($table, $column->name, $value, fn (string $text): string => is_array($kind) ? $this->texts->replace($text, $kind) : $this->fake->value($kind, $text), is_array($kind));
        if ($new !== null) {
            return $new;
        }
        if (is_array($kind)) {
            return $isText ? $this->texts->replace($value, $kind) : $value;
        }

        return $this->fake->value($kind, $value, $column->isText() || str_ends_with($column->type, 'binary') ? $this->lengths[$table->name][$column->name] ?? null : null, isset($this->unique[$table->name][$column->name]));
    }

    /**
     * Such values aren't asked about field by field: a single table of WordPress would raise hundreds of questions.
     *
     * @param  Closure(string): string  $change
     * @param  bool  $isNamed  whether the name of a field counts, as with "billing_first_name"
     * @return string|null null when it isn't what PHP's serialize() writes
     */
    private function serialized(Table $table, string $column, string $value, Closure $change, bool $isNamed = false): ?string
    {
        return Serialized::map($value, $column, function (string $name, string $of, string $text) use ($table, $column, $change, $isNamed): string {
            if ($name === '') {
                return Patterns::in($text) === [] ? $text : $this->texts->replace($text);
            }
            $kind = $isNamed && $name !== $column && $text !== '' ? Names::kind(new Table($of === $column ? $table->name : $of, [], [], [], []), new Column($name, 'varchar', null, true, false, '')) : null;

            return $kind === null ? $change($text) : $this->fake->value($kind, $text);
        });
    }
}
