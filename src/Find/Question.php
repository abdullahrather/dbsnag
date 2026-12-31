<?php

declare(strict_types=1);

namespace Dbsnag\Find;

/** A column, or a field of the JSON in it, of which only a person can say whether it holds personal data. */
final readonly class Question
{
    public function __construct(
        public string $table,
        public string $column,
        /** Where in the JSON, such as client.phones.*, or null */
        public ?string $path,
        /** Why it is asked, in words, and without any value */
        public string $reason,
    ) {}
}
