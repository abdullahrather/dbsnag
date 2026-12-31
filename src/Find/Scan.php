<?php

declare(strict_types=1);

namespace Dbsnag\Find;

final readonly class Scan
{
    /**
     * @param  list<Finding>  $findings
     * @param  array<string, array{read: int, all: int}>  $rows  how many rows of each table were looked at
     * @param  list<Question>  $questions
     */
    public function __construct(public array $findings, public array $rows, public array $questions = []) {}
}
