<?php

declare(strict_types=1);

namespace Dbsnag\Find;

/** A piece of personal data inside a text. Offset and length are in bytes. */
final readonly class Hit
{
    public function __construct(public Kind $kind, public int $offset, public string $text) {}
}
