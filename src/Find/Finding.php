<?php

declare(strict_types=1);

namespace Dbsnag\Find;

/** Personal data in one column, or in one field of the JSON in it. */
final readonly class Finding
{
    public function __construct(
        public string $table,
        public string $column,
        /** Where in the JSON, such as client.phones.*, or null */
        public ?string $path,
        public Kind $kind,
        public Certainty $certainty,
        /** The data stands somewhere inside longer texts, instead of being the whole value */
        public bool $inside,
        /** Why, in words, and without any value */
        public string $reason,
    ) {}
}
