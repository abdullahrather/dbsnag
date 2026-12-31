<?php

declare(strict_types=1);

namespace Dbsnag;

final readonly class Column
{
    private const array TEXT = ['char', 'varchar', 'tinytext', 'text', 'mediumtext', 'longtext'];

    public function __construct(
        public string $name,
        /** Short type in lower case, such as varchar, int, json */
        public string $type,
        /** Longest text it takes, or null */
        public ?int $length,
        public bool $nullable,
        /** Worked out by the database from other columns, so it can't be written */
        public bool $generated,
        public string $comment,
        /** The type as the server writes it, where that says more */
        public ?string $native = null,
    ) {}

    public function isText(): bool
    {
        return in_array($this->type, self::TEXT, true);
    }
}
