<?php

declare(strict_types=1);

namespace Dbsnag;

final readonly class Table
{
    /**
     * @param  array<string, Column>  $columns
     * @param  list<string>  $primaryKey
     * @param  array<string, non-empty-list<string>>  $uniqueKeys  without the primary key
     * @param  list<ForeignKey>  $foreignKeys
     * @param  list<string>  $different  columns that keep some rows apart in another way, such as by LOWER(email)
     */
    public function __construct(public string $name, public array $columns, public array $primaryKey, public array $uniqueKeys, public array $foreignKeys, public array $different = []) {}

    /** @return array<string, Column> without those the database works out itself */
    public function written(): array
    {
        return array_filter($this->columns, static fn (Column $column): bool => ! $column->generated);
    }

    /**
     * Every column that can be written, as SQL.
     *
     * @param  list<string>  $others  further columns to read
     * @return list<string>
     */
    public function select(Database $database, array $others = []): array
    {
        $names = array_map(strval(...), array_keys($this->written()));

        return array_map(fn (string $name): string => $database->engine->read($this->columns[$name]), [...$names, ...array_values(array_diff($others, $names))]);
    }
}
