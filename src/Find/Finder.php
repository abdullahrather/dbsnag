<?php

declare(strict_types=1);

namespace Dbsnag\Find;

use Dbsnag\Column;
use Dbsnag\Database;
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
        $findings = $rows = [];
        foreach ($schema->tables as $table) {
            [$found, $read, $all] = $this->table($table);
            $findings = [...$findings, ...$found];
            $rows[$table->name] = ['read' => $read, 'all' => $all];
        }

        return new Scan($findings, $rows);
    }

    /** @return array{list<Finding>, int, int} */
    private function table(Table $table): array
    {
        $places = $select = [];
        foreach ($table->columns as $name => $column) {
            $places[$name] = ['' => new Place($table->name, $name, Names::kind($table, $column))];
            if ($column->isText() || $column->type === 'json') {
                $select[] = Database::name($name);
            } elseif (in_array($column->type, self::BYTES, true)) {
                $select[] = 'LEFT('.Database::name($name).', 65536) AS '.Database::name($name);
            }
        }
        $all = (int) ($this->database->rows('SELECT COUNT(*) AS number FROM '.Database::name($table->name))[0]['number'] ?? 0);
        $read = $select === [] ? $all : 0; // Without texts, the names are all there is to see.
        if ($select !== []) {
            foreach ($this->database->each('SELECT '.implode(', ', $select).' FROM '.Database::name($table->name).$this->part($table, $all)) as $row) {
                $read++;
                foreach ($row as $name => $value) {
                    if ($value !== null) {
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

        return [$findings, $read, $all];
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

        return ' WHERE MOD(CRC32(CONCAT_WS(\',\', '.implode(', ', array_map(Database::name(...), $table->primaryKey)).')), '.intdiv($all, $this->rows).') = 0';
    }

    /** @param array<string, Place> $places */
    private function value(array &$places, Table $table, Column $column, string $value): void
    {
        // MariaDB keeps JSON as text, and many applications do too.
        $json = in_array(ltrim($value)[0] ?? '', ['{', '['], true) ? json_decode($value, true) : null;
        if (is_array($json)) {
            $this->fields($places, $table, $column, $json, '', $column->name);
        } else {
            $places['']->add($value);
        }
    }

    /**
     * @param  array<string, Place>  $places
     * @param  array<mixed>  $fields
     * @param  string  $of  what the fields belong to: in {"client": {"name": …}} it is the name of a client
     */
    private function fields(array &$places, Table $table, Column $column, array $fields, string $path, string $of): void
    {
        foreach ($fields as $key => $value) {
            $isName = is_string($key) && mb_strlen($key) <= 64;
            if ($isName && Patterns::in($key) !== []) {
                // Personal data as a key, which must not show up in a path either
                $this->place($places, $table, $column, $path.'{key}', $of, 'key', 'varchar')->add($key);
                $isName = false;
            }
            $name = $isName ? $key : $of;
            $here = $path.($isName ? $key : '*');
            if (is_array($value)) {
                $this->fields($places, $table, $column, $value, "$here.", $name);
            } elseif (is_string($value) || is_int($value)) {
                $this->place($places, $table, $column, $here, $isName ? $of : $table->name, $name, is_int($value) ? 'bigint' : 'varchar')->add((string) $value);
            }
        }
    }

    /** @param array<string, Place> $places */
    private function place(array &$places, Table $table, Column $column, string $path, string $of, string $name, string $type): Place
    {
        if (! isset($places[$path]) && count($places) >= self::FIELDS) {
            $path = '*';
            $name = 'key';
        }

        return $places[$path] ??= new Place($table->name, $column->name, Names::kind(new Table($of, [], [], [], []), new Column($name, $type, null, true, false, '')));
    }
}
