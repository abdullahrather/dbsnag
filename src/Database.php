<?php

declare(strict_types=1);

namespace Dbsnag;

use Generator;
use PDO;
use PDOException;

/** A connection to one MySQL or MariaDB database. */
final readonly class Database
{
    private function __construct(private PDO $pdo, public Address $address) {}

    /** The database to copy: the server itself refuses every write, and all reads show the same moment. */
    public static function source(Address $address): self
    {
        $database = self::connect($address);
        $database->run('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $database->run('SET SESSION TRANSACTION READ ONLY');
        $database->run('START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY');

        return $database;
    }

    /** The database the copy goes into. */
    public static function target(Address $address): self
    {
        return self::connect($address);
    }

    private static function connect(Address $address): self
    {
        try {
            $pdo = new PDO(
                sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $address->host, $address->port, $address->database),
                $address->user,
                $address->password,
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => true, PDO::ATTR_STRINGIFY_FETCHES => true, PDO::ATTR_TIMEOUT => 10],
            );
        } catch (PDOException $e) {
            throw new Problem("I can't connect to $address: ".self::reason($e));
        }
        $database = new self($pdo, $address);
        // Without this, dates such as 0000-00-00 can't be copied and times would move with the time zone.
        $database->run("SET SESSION sql_mode = 'NO_AUTO_VALUE_ON_ZERO', SESSION time_zone = '+00:00'");

        return $database;
    }

    /** Runs a statement that gives no rows. */
    public function run(string $sql): void
    {
        try {
            $this->pdo->exec($sql);
        } catch (PDOException $e) {
            throw new Problem("$this->address: ".self::reason($e));
        }
    }

    /**
     * @param  array<string|int|null>  $values
     * @return list<array<string, string|null>>
     */
    public function rows(string $sql, array $values = []): array
    {
        return iterator_to_array($this->each($sql, $values), false);
    }

    /**
     * One row after the other, so a large table never has to fit into memory.
     *
     * @param  array<string|int|null>  $values
     * @return Generator<int, array<string, string|null>>
     */
    public function each(string $sql, array $values = []): Generator
    {
        try {
            $statement = $this->pdo->prepare($sql, [PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => false]);
            $statement->execute(array_values($values));
        } catch (PDOException $e) {
            throw new Problem("$this->address: ".self::reason($e));
        }
        try {
            while (is_array($row = $statement->fetch(PDO::FETCH_ASSOC))) {
                /** @var array<string, string|null> $row */
                yield $row;
            }
        } finally {
            $statement->closeCursor();
        }
    }

    public static function name(string $name): string
    {
        return '`'.str_replace('`', '``', $name).'`';
    }

    /** What went wrong, without values from the database: MySQL puts them into some messages, between quotes. */
    private static function reason(PDOException $e): string
    {
        $message = is_string($e->errorInfo[2] ?? null) ? $e->errorInfo[2] : $e->getMessage();
        if (in_array($e->errorInfo[1] ?? null, [1062, 1292, 1366, 1406, 3140, 3819], true)) {
            $message = (string) preg_replace("/'.*'(?= for )/Us", '(value hidden)', $message);
        }

        return $message;
    }
}
