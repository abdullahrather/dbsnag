<?php

declare(strict_types=1);

namespace Dbsnag\Engine;

use Dbsnag\Address;
use Dbsnag\Column;
use Dbsnag\Database;
use Dbsnag\Schema;
use Generator;
use PDO;
use PDOException;

/** What differs between the servers. */
interface Engine
{
    /** @throws PDOException */
    public function connect(Address $address): PDO;

    /** Statements right after connecting to the database to copy: the server itself has to refuse every write, and all reads show the same moment. */
    public function begin(Database $source): void;

    /**
     * One row after the other, so a large table never has to fit into memory.
     *
     * @param  list<string|int|null>  $values
     * @return Generator<int, array<string, string|null>>
     *
     * @throws PDOException
     */
    public function each(PDO $pdo, string $sql, array $values): Generator;

    /** What went wrong, without values from the rows. */
    public function reason(PDOException $e): string;

    public function schema(Database $database): Schema;

    public function name(string $name): string;

    public function table(string $name): string;

    /** How to read a column so that nothing gets lost */
    public function read(Column $column): string;

    /** A value of a column as it is written in SQL */
    public function literal(Database $database, Column $column, string $value): string;

    /**
     * The beginning of a statement that writes rows, up to their values
     *
     * @param  list<string>  $columns
     */
    public function insert(string $table, array $columns): string;

    /**
     * A condition that takes about one row in so many, spread over the table, and the same ones every time
     *
     * @param  non-empty-list<string>  $key
     */
    public function oneIn(int $number, array $key): string;

    /**
     * An order that mixes the rows, and is the same every time
     *
     * @param  non-empty-list<string>  $key
     */
    public function mixed(array $key): string;

    public function has(Database $database, string $table): bool;

    public function isEmpty(Database $database): bool;

    /** Removes everything. The mark goes last, so that this can be started again when it breaks off. */
    public function clear(Database $target): void;

    /** Makes the tables, still without rows. */
    public function prepare(Database $source, Database $target, Schema $schema): void;

    /** What has to wait until the rows are in */
    public function finish(Database $source, Database $target, Schema $schema): void;

    /**
     * Copies what isn't a table.
     *
     * @return list<string> what was left out, and why
     */
    public function extras(Database $source, Database $target, Schema $schema): array;
}
