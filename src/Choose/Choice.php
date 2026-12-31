<?php

declare(strict_types=1);

namespace Dbsnag\Choose;

use Dbsnag\Column;
use Dbsnag\Database;
use Dbsnag\Table;
use Generator;

/** Which rows of each table go into the copy. */
final readonly class Choice
{
    /** Rows asked for in one query */
    public const int AT_ONCE = 500;

    /** @param array<string, array<string, true>> $rows by table and by what tells its rows apart; tables that aren't in here are copied whole */
    public function __construct(private array $rows) {}

    public static function everything(): self
    {
        return new self([]);
    }

    /** @return int|null how many rows, or null for all of them */
    public function count(Table $table): ?int
    {
        return isset($this->rows[$table->name]) ? count($this->rows[$table->name]) : null;
    }

    /**
     * @param  non-empty-list<string>  $select  what to read, written as SQL. Tables without a key need all their columns here.
     * @return Generator<int, array<string, string|null>>
     */
    public function each(Database $source, Table $table, array $select): Generator
    {
        $sql = 'SELECT '.implode(', ', $select).' FROM '.$source->engine->table($table->name);
        $rows = $this->rows[$table->name] ?? null;
        if ($rows === null) {
            yield from $source->each($sql);

            return;
        }
        $key = self::key($table);
        if ($key === null) {
            foreach ($rows === [] ? [] : $source->each($sql) as $row) {
                if (isset($rows[self::id($table, $row)])) {
                    yield $row;
                }
            }

            return;
        }
        foreach (array_chunk(array_keys($rows), self::AT_ONCE) as $ids) {
            yield from $source->each("$sql WHERE ".self::in($source, $table, $key, array_map(static fn (int|string $id): array => self::values((string) $id), $ids)));
        }
    }

    /** @return non-empty-list<string>|null the columns that tell the rows apart */
    public static function key(Table $table): ?array
    {
        foreach ([$table->primaryKey, ...array_values($table->uniqueKeys)] as $key) {
            // A unique key allows NULL several times.
            if ($key !== [] && array_filter($key, static fn (string $name): bool => $table->columns[$name]->nullable || $table->columns[$name]->generated || in_array($table->columns[$name]->type, ['float', 'double'], true)) === []) {
                return $key;
            }
        }

        return null;
    }

    /** @param array<string, string|null> $row */
    public static function id(Table $table, array $row): string
    {
        $key = self::key($table);

        return $key === null
            ? hash('xxh128', serialize(array_map(static fn (Column $column): ?string => $row[$column->name] ?? null, array_values($table->written()))))
            : self::join(array_map(static fn (string $name): string => (string) $row[$name], $key));
    }

    /** @param list<string> $values */
    public static function join(array $values): string
    {
        // The length in front keeps ('a', 'bc') and ('ab', 'c') apart.
        return implode('', array_map(static fn (string $value): string => strlen($value).":$value", $values));
    }

    /** @return list<string> */
    public static function values(string $joined): array
    {
        $values = [];
        while ($joined !== '') {
            [$length, $rest] = explode(':', $joined, 2);
            $values[] = substr($rest, 0, (int) $length);
            $joined = substr($rest, (int) $length);
        }

        return $values;
    }

    /**
     * @param  non-empty-list<string>  $columns
     * @param  list<list<string>>  $rows  the values of these columns
     */
    public static function in(Database $source, Table $table, array $columns, array $rows): string
    {
        $written = [];
        foreach ($rows as $values) {
            $written[] = implode(', ', array_map(static fn (string $name, string $value): string => $source->literal($table->columns[$name], $value), $columns, $values));
        }
        $names = implode(', ', array_map($source->name(...), $columns));

        return count($columns) === 1
            ? "$names IN (".implode(', ', $written).')'
            : "($names) IN (".'('.implode('), (', $written).')'.')';
    }
}
