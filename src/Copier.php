<?php

declare(strict_types=1);

namespace Dbsnag;

use Closure;
use Dbsnag\Choose\Choice;

/** Copies the tables of one database into another one that is still empty. */
final readonly class Copier
{
    /** An INSERT is sent when it has this many rows or bytes, so it stays well below what servers accept by default. */
    private const int ROWS = 500;

    private const int BYTES = 1_000_000;

    /** @param Closure(Table, array<string, string|null>): array<string, string|null>|null $change  gets each row before it is written */
    public function __construct(private Database $source, private Database $target, private ?Closure $change = null, private Choice $choice = new Choice([])) {}

    /**
     * @param  Closure(string, int): void|null  $progress  gets each finished table with its number of rows
     */
    public function copy(Schema $schema, ?Closure $progress = null): void
    {
        $this->target->mustBeEmpty();
        // Tables may refer to each other in a circle, so no order would satisfy the checks.
        $this->target->run('SET SESSION foreign_key_checks = 0, SESSION unique_checks = 0');
        foreach ($schema->tables as $table) {
            $this->target->run((string) ($this->source->rows('SHOW CREATE TABLE '.Database::name($table->name))[0]['Create Table'] ?? ''));
        }
        foreach ($schema->tables as $table) {
            $rows = $this->rows($table);
            if ($progress !== null) {
                $progress($table->name, $rows);
            }
        }
        $this->target->run('SET SESSION foreign_key_checks = 1, SESSION unique_checks = 1');
    }

    private function rows(Table $table): int
    {
        $columns = $table->written();
        $select = $table->select();
        if ($select === []) {
            return 0;
        }
        $names = array_map(static fn (Column $column): string => Database::name($column->name), $columns);
        $insert = 'INSERT INTO '.Database::name($table->name).' ('.implode(', ', $names).') VALUES ';

        $count = 0;
        $batch = [];
        $bytes = 0;
        $this->target->run('START TRANSACTION');
        foreach ($this->choice->each($this->source, $table, $select) as $row) {
            if ($this->change !== null) {
                $row = ($this->change)($table, $row);
            }
            $values = [];
            foreach ($columns as $column) {
                $values[] = $this->target->literal($column, $row[$column->name]);
            }
            $line = '('.implode(', ', $values).')';
            if ($batch !== [] && (count($batch) === self::ROWS || $bytes + strlen($line) > self::BYTES)) {
                $this->target->run($insert.implode(', ', $batch));
                $batch = [];
                $bytes = 0;
            }
            $batch[] = $line;
            $bytes += strlen($line);
            $count++;
        }
        if ($batch !== []) {
            $this->target->run($insert.implode(', ', $batch));
        }
        $this->target->run('COMMIT');

        return $count;
    }
}
