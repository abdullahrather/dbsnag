<?php

declare(strict_types=1);

namespace Dbsnag;

use Dbsnag\Engine\Engine;
use Generator;
use PDO;
use PDOException;

/** A connection to one database. */
final readonly class Database
{
    private function __construct(private PDO $pdo, public Address $address, public Engine $engine) {}

    /** The database to copy: the server itself refuses every write, and all reads show the same moment. */
    public static function source(Address $address): self
    {
        $database = self::target($address);
        $database->engine->begin($database);

        return $database;
    }

    /** The database the copy goes into. */
    public static function target(Address $address): self
    {
        $engine = $address->engine();
        try {
            return new self($engine->connect($address), $address, $engine);
        } catch (PDOException $e) {
            throw new Problem("I can't connect to $address: ".$engine->reason($e));
        }
    }

    /** Before anything is written into it */
    public function mustBeEmpty(): void
    {
        if (! $this->engine->isEmpty($this)) {
            throw new Problem("$this->address isn't empty. The copy needs an empty database, so nothing gets overwritten by accident.");
        }
    }

    /** Runs a statement that gives no rows. */
    public function run(string $sql): void
    {
        try {
            $this->pdo->exec($sql);
        } catch (PDOException $e) {
            throw new Problem("$this->address: ".$this->engine->reason($e));
        }
    }

    /**
     * @param  list<string|int|null>  $values
     * @return list<array<string, string|null>>
     */
    public function rows(string $sql, array $values = []): array
    {
        return iterator_to_array($this->each($sql, $values), false);
    }

    /**
     * One row after the other, so a large table never has to fit into memory.
     *
     * @param  list<string|int|null>  $values
     * @return Generator<int, array<string, string|null>>
     */
    public function each(string $sql, array $values = []): Generator
    {
        try {
            yield from $this->engine->each($this->pdo, $sql, $values);
        } catch (PDOException $e) {
            throw new Problem("$this->address: ".$this->engine->reason($e));
        }
    }

    /** A value as it is written in SQL. */
    public function quote(string $value): string
    {
        return (string) $this->pdo->quote($value);
    }

    /** A value of a column as it is written in SQL. */
    public function literal(Column $column, ?string $value): string
    {
        return $value === null ? 'NULL' : $this->engine->literal($this, $column, $value);
    }

    public function name(string $name): string
    {
        return $this->engine->name($name);
    }

    /**
     * Reads some columns of a table.
     *
     * @param  non-empty-list<string>  $columns
     */
    public function select(Table $table, array $columns): string
    {
        return 'SELECT '.implode(', ', array_map(fn (string $name): string => $this->engine->read($table->columns[$name]), $columns)).' FROM '.$this->engine->table($table->name);
    }
}
