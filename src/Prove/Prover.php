<?php

declare(strict_types=1);

namespace Dbsnag\Prove;

use Closure;
use Dbsnag\Database;
use Dbsnag\Json;
use Dbsnag\Schema;

/** Reads the finished copy and looks for the real values that were replaced, wherever they may stand. */
final readonly class Prover
{
    /** Types that hold neither texts nor long numbers */
    private const array SHORT = ['tinyint', 'smallint', 'mediumint', 'int', 'bit', 'year', 'date', 'time', 'datetime', 'timestamp', 'float', 'double', 'enum', 'set'];

    /** So many different values are confirmed one by one. More of them are no chance. */
    private const int CONFIRMED = 1000;

    public function __construct(private Database $copy, private Witness $witness) {}

    /** @param Closure(): void $again sends all real values past the witness once more */
    public function prove(Schema $schema, Closure $again): Proof
    {
        $found = [];
        $cells = 0;
        foreach ($schema->tables as $table) {
            $columns = array_filter($table->columns, static fn ($column): bool => ! in_array($column->type, self::SHORT, true));
            if ($columns === []) {
                continue;
            }
            foreach ($this->copy->each('SELECT '.implode(', ', array_map(Database::name(...), array_keys($columns))).' FROM '.Database::name($table->name)) as $row) {
                foreach ($row as $name => $value) {
                    if ($value === null || $value === '') {
                        continue;
                    }
                    $cells++;
                    foreach ($this->recognise($value) as $known) {
                        $found[$known]["$table->name.$name"] = ($found[$known]["$table->name.$name"] ?? 0) + 1;
                    }
                }
            }
        }
        $counts = $this->witness->counts();
        if ($found !== []) {
            $this->witness->lookFor(array_map(strval(...), array_slice(array_keys($found), 0, self::CONFIRMED)));
            $again();
        }
        $left = [];
        foreach (array_slice($found, 0, self::CONFIRMED, true) as $value => $places) {
            foreach ($this->witness->isConfirmed((string) $value) ? $places : [] as $place => $number) {
                $left[$place] = ($left[$place] ?? 0) + $number;
            }
        }
        ksort($left);

        return new Proof($left, $counts, $cells);
    }

    /** @return list<string> */
    private function recognise(string $value): array
    {
        if (! Json::is($value)) {
            return $this->witness->recognise($value);
        }
        $found = [];
        // Written in JSON, "ü" can be \u00fc.
        Json::map($value, '', function (string $path, string $name, string $of, string $text) use (&$found): null {
            $found = [...$found, ...$this->witness->recognise($text)];

            return null;
        });

        return $found;
    }
}
