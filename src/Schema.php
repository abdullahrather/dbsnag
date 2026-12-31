<?php

declare(strict_types=1);

namespace Dbsnag;

/** The structure of a database. */
final readonly class Schema
{
    /**
     * @param  array<string, Table>  $tables  by name, in the order of the alphabet
     * @param  list<string>  $views
     */
    public function __construct(public array $tables, public array $views) {}

    public static function of(Database $database): self
    {
        return $database->engine->schema($database);
    }
}
