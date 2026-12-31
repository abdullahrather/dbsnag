<?php

declare(strict_types=1);

namespace Dbsnag;

final readonly class ForeignKey
{
    /**
     * @param  non-empty-list<string>  $columns
     * @param  non-empty-list<string>  $otherColumns
     */
    public function __construct(public string $name, public array $columns, public string $otherTable, public array $otherColumns) {}
}
