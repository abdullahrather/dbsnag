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
     */
    public function __construct(public string $name, public array $columns, public array $primaryKey, public array $uniqueKeys, public array $foreignKeys) {}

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
    public function select(array $others = []): array
    {
        // MySQL shows only six digits of a FLOAT. Adding zero turns it into a DOUBLE, which is shown in full.
        $select = array_map(static fn (Column $column): string => $column->type === 'float' ? Database::name($column->name).' + 0e0 AS '.Database::name($column->name) : Database::name($column->name), array_values($this->written()));

        return [...$select, ...array_map(Database::name(...), array_values(array_diff($others, array_keys($this->written()))))];
    }
}
