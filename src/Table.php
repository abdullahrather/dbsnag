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
}
