<?php

declare(strict_types=1);

namespace Dbsnag;

use Closure;

/** Copies the tables of one database into another one that is still empty. */
final readonly class Copier
{
    /** An INSERT is sent when it has this many rows or bytes, so it stays well below what servers accept by default. */
    private const int ROWS = 500;

    private const int BYTES = 1_000_000;

    /** Written as hex: as text, the server would check or convert the bytes. */
    private const array BINARY = [
        'binary', 'varbinary', 'tinyblob', 'blob', 'mediumblob', 'longblob', 'vector',
        'geometry', 'point', 'linestring', 'polygon', 'multipoint', 'multilinestring', 'multipolygon', 'geometrycollection', 'geomcollection',
    ];

    /** @param Closure(Table, array<string, string|null>): array<string, string|null>|null $change  gets each row before it is written */
    public function __construct(private Database $source, private Database $target, private ?Closure $change = null) {}

    /**
     * @param  Closure(string, int): void|null  $progress  gets each finished table with its number of rows
     */
    public function copy(Schema $schema, ?Closure $progress = null): void
    {
        if ($this->target->rows('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() LIMIT 1') !== []) {
            throw new Problem("{$this->target->address} isn't empty. The copy needs an empty database, so nothing gets overwritten by accident.");
        }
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
        $columns = array_filter($table->columns, static fn (Column $column): bool => ! $column->generated);
        if ($columns === []) {
            return 0;
        }
        $names = array_map(static fn (Column $column): string => Database::name($column->name), $columns);
        // MySQL shows only six digits of a FLOAT. Adding zero turns it into a DOUBLE, which is shown in full.
        $select = array_map(static fn (Column $column): string => $column->type === 'float' ? Database::name($column->name).' + 0e0 AS '.Database::name($column->name) : Database::name($column->name), $columns);
        $from = ' FROM '.Database::name($table->name);
        $insert = 'INSERT INTO '.Database::name($table->name).' ('.implode(', ', $names).') VALUES ';

        $count = 0;
        $batch = [];
        $bytes = 0;
        $this->target->run('START TRANSACTION');
        foreach ($this->source->each('SELECT '.implode(', ', $select).$from) as $row) {
            if ($this->change !== null) {
                $row = ($this->change)($table, $row);
            }
            $values = [];
            foreach ($columns as $column) {
                $values[] = $this->literal($column, $row[$column->name]);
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

    private function literal(Column $column, ?string $value): string
    {
        if ($value === null) {
            return 'NULL';
        }

        // Comes as a number. Between quotes it would be taken for characters.
        if ($column->type === 'bit' && ctype_digit($value)) {
            return $value;
        }

        return in_array($column->type, self::BINARY, true) ? "x'".bin2hex($value)."'" : $this->target->quote($value);
    }
}
