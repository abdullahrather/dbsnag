<?php

declare(strict_types=1);

namespace Dbsnag\Replace;

use Dbsnag\Column;
use Dbsnag\Database;
use Dbsnag\Find\Certainty;
use Dbsnag\Find\Kind;
use Dbsnag\Find\Names;
use Dbsnag\Find\Scan;
use Dbsnag\Json;
use Dbsnag\Schema;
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

    private readonly Texts $texts;

    public function __construct(private readonly Schema $schema, Scan $scan, private readonly Fake $fake)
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
            foreach ([$table->primaryKey, ...array_values($table->uniqueKeys)] as $key) {
                foreach ($key as $column) {
                    $this->unique[$table->name][$column] = true;
                }
            }
            foreach ($table->columns as $column) {
                $this->lengths[$table->name][$column->name] = $column->length;
            }
        }
        $this->link();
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
                if ($kind === Kind::FirstName || $kind === Kind::LastName || $kind === Kind::FullName) {
                    $names[$column] = $kind;
                }
            }
            if ($names === []) {
                continue;
            }
            foreach ($source->each('SELECT '.implode(', ', array_map(static fn (int|string $name): string => Database::name((string) $name), array_keys($names))).' FROM '.Database::name($table->name)) as $row) {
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
            if ($value !== null && $value !== '') {
                $row[$name] = $this->value($table, $table->columns[$name], $value);
            }
        }

        return $row;
    }

    private function value(Table $table, Column $column, string $value): string
    {
        $paths = $this->plan[$table->name][$column->name] ?? [];
        $isText = $column->isText() || $column->type === 'json' || str_ends_with($column->type, 'blob') || str_ends_with($column->type, 'binary');
        if ($paths === [] && ! ($isText && isset($this->partly[$table->name]))) {
            return $value;
        }
        $kind = $paths[''] ?? [];
        if (in_array($column->type, self::NUMBERS, true)) {
            return $kind instanceof Kind ? $this->fake->number($kind, $value) : $value;
        }
        if ($isText && Json::is($value)) {
            // Fields that no row had when the table was looked at, or too many to tell them apart
            $isNew = isset($this->partly[$table->name]) || array_key_exists(Json::ANY, $paths);

            return Json::map($value, $column->name, function (string $path, string $name, string $of, string $text, bool $isNumber) use ($paths, $table, $isNew): ?string {
                if (! array_key_exists($path, $paths) && ! $isNew) {
                    return null;
                }
                $kind = array_key_exists($path, $paths) ? $paths[$path] : Names::kind(new Table($of === '' ? $table->name : $of, [], [], [], []), new Column($name, $isNumber ? 'bigint' : 'varchar', null, true, false, '')) ?? [];

                return match (true) {
                    $isNumber => $kind instanceof Kind ? $this->fake->number($kind, $text) : null,
                    is_array($kind) => $this->texts->replace($text, $kind),
                    default => $this->fake->value($kind, $text),
                };
            });
        }
        if (is_array($kind)) {
            return $isText ? $this->texts->replace($value, $kind) : $value;
        }

        return $this->fake->value($kind, $value, $column->isText() || str_ends_with($column->type, 'binary') ? $this->lengths[$table->name][$column->name] ?? null : null, isset($this->unique[$table->name][$column->name]));
    }
}
