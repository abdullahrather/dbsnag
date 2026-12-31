<?php

declare(strict_types=1);

namespace Dbsnag\Find;

use Dbsnag\Column;
use Dbsnag\Database;
use Dbsnag\ForeignKey;
use Dbsnag\Json;
use Dbsnag\Schema;
use Dbsnag\Table;

/** Looks through a database for personal data. */
final readonly class Finder
{
    private const array BYTES = ['binary', 'varbinary', 'tinyblob', 'blob', 'mediumblob', 'longblob'];

    /** Fields of one JSON column that are told apart. Keys that differ in every row would otherwise fill the memory. */
    private const int FIELDS = 500;

    /** @param int $rows about how many rows of each table to look at */
    public function __construct(private Database $database, private int $rows = 10_000) {}

    public function scan(Schema $schema): Scan
    {
        $findings = $rows = $questions = [];
        foreach ($schema->tables as $table) {
            [$found, $asked, $read, $all] = $this->table($table);
            $findings = [...$findings, ...$found];
            $questions = [...$questions, ...$asked];
            $rows[$table->name] = ['read' => $read, 'all' => $all];
        }

        return new Scan($findings, $rows, $questions);
    }

    /** @return array{list<Finding>, list<Question>, int, int} */
    private function table(Table $table): array
    {
        $places = $select = [];
        // What points to another table is judged there.
        $keys = [
            ...array_filter($table->primaryKey, static fn (string $name): bool => ! $table->columns[$name]->isText()),
            ...array_merge(...array_map(static fn (ForeignKey $key): array => $key->columns, $table->foreignKeys)),
        ];
        foreach ($table->columns as $name => $column) {
            $places[$name] = ['' => new Place($table->name, $name, Names::kind($table, $column), new Shape($column, in_array($name, $keys, true)))];
            if ($column->isText() || $column->type === 'json' || Shape::wants($column)) {
                $select[] = $this->database->engine->read($column);
            } elseif (in_array($column->type, self::BYTES, true)) {
                $select[] = 'SUBSTRING('.$this->database->name($name).', 1, 65536) AS '.$this->database->name($name);
            }
        }
        $all = (int) ($this->database->rows('SELECT COUNT(*) AS number FROM '.$this->database->engine->table($table->name))[0]['number'] ?? 0);
        $read = $select === [] ? $all : 0; // Without texts, the names are all there is to see.
        if ($select !== []) {
            foreach ($this->database->each('SELECT '.implode(', ', $select).' FROM '.$this->database->engine->table($table->name).$this->part($table, $all)) as $row) {
                $read++;
                foreach ($row as $name => $value) {
                    if ($value !== null && Shape::wants($table->columns[$name])) {
                        $places[$name]['']->see($value);
                    } elseif ($value !== null) {
                        $this->value($places[$name], $table, $table->columns[$name], $value);
                    }
                }
            }
        }

        $findings = [];
        foreach ($places as $fields) {
            ksort($fields); // MySQL and MariaDB keep the keys of JSON in different orders.
            foreach ($fields as $path => $place) {
                $findings = [...$findings, ...$place->findings($path === '' ? null : (string) $path)];
            }
        }

        $found = array_map(static fn (Finding $finding): string => $finding->column, array_filter($findings, static fn (Finding $finding): bool => $finding->path === null && $finding->certainty !== Certainty::Possible));
        $kinds = array_map(static fn (Finding $finding): Kind => $finding->kind, $findings);
        if (in_array(Kind::FirstName, $kinds, true) && ! in_array(Kind::LastName, $kinds, true)) {
            foreach (array_diff(array_keys($places), $found) as $name) {
                $finding = $places[$name]['']->lastNames();
                $findings = $finding === null ? $findings : [...$findings, $finding];
            }
        }

        $questions = [];
        foreach ($places as $name => $fields) {
            ksort($fields);
            foreach ($fields as $path => $place) {
                $path = $path === '' ? null : (string) $path;
                $own = array_values(array_filter($findings, static fn (Finding $finding): bool => $finding->column === $name && $finding->path === $path));
                $questions[] = $place->question($path, $own, $read < $all);
            }
        }

        return [$findings, array_values(array_filter($questions)), $read, $all];
    }

    /** Rows from the whole table and not only the oldest ones, and the same ones every time. */
    private function part(Table $table, int $all): string
    {
        if ($all <= $this->rows) {
            return '';
        }
        if ($table->primaryKey === []) {
            return " LIMIT $this->rows";
        }

        return ' WHERE '.$this->database->engine->oneIn(intdiv($all, $this->rows), $table->primaryKey);
    }

    /** @param array<string, Place> $places */
    private function value(array &$places, Table $table, Column $column, string $value): void
    {
        // MariaDB keeps JSON as text, and many applications do too.
        if (! Json::is($value)) {
            $places['']->add($value);

            return;
        }
        Json::map($value, $column->name, function (string $path, string $name, string $of, string $text, bool $isNumber) use (&$places, $table, $column): null {
            $this->place($places, $table, $column, $path, $of === '' ? $table->name : $of, $name, $isNumber ? 'bigint' : 'varchar')->add($text);

            return null;
        });
    }

    /** @param array<string, Place> $places */
    private function place(array &$places, Table $table, Column $column, string $path, string $of, string $name, string $type): Place
    {
        if (! isset($places[$path]) && count($places) >= self::FIELDS) {
            $path = '*';
            $name = 'key';
        }

        return $places[$path] ??= new Place($table->name, $column->name, Names::kind(new Table($of, [], [], [], []), $field = new Column($name, $type, null, true, false, '')), new Shape($field, false));
    }
}
