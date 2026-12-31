<?php

declare(strict_types=1);

namespace Dbsnag;

final readonly class ForeignKey
{
    /**
     * @param  non-empty-list<string>  $columns
     * @param  non-empty-list<string>  $otherColumns
     */
    public function __construct(
        public string $name,
        public array $columns,
        public string $otherTable,
        public array $otherColumns,
        /** Whether the server makes sure that the other row exists. A person can also name links it knows nothing about. */
        public bool $isChecked = true,
    ) {}
}
