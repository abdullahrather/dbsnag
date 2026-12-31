<?php

declare(strict_types=1);

namespace Dbsnag;

use Generator;
use PDO;
use PDOException;

/** A connection to one MySQL or MariaDB database. */
final readonly class Database
{
    /** Errors whose quoted parts are names of accounts, databases, tables, columns or settings */
    private const array NAMES_ONLY = [1044, 1045, 1049, 1050, 1051, 1054, 1142, 1143, 1146, 1227, 1290, 1305, 1356, 1792, 1836, 2002, 2005, 2006];

    /** Without this, dates such as 0000-00-00 can't be copied, and a row with the number 0 would get a new one. */
    public const string SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';

    /** Written as hex: as text, the server would check or convert the bytes. */
    private const array BINARY = [
        'binary', 'varbinary', 'tinyblob', 'blob', 'mediumblob', 'longblob', 'vector',
        'geometry', 'point', 'linestring', 'polygon', 'multipoint', 'multilinestring', 'multipolygon', 'geometrycollection', 'geomcollection',
    ];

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
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => true, PDO::ATTR_STRINGIFY_FETCHES => true, PDO::ATTR_TIMEOUT => 10, PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => false],
            );
        } catch (PDOException $e) {
            throw new Problem("I can't connect to $address: ".self::reason($e));
        }
        $database = new self($pdo, $address);
        // The same time zone on both sides, or times would move.
        $database->run("SET SESSION sql_mode = '".self::SQL_MODE."', SESSION time_zone = '+00:00'");

        return $database;
    }

    /** Before anything is written into it */
    public function mustBeEmpty(): void
    {
        if ($this->rows('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME <> \''.Mark::TABLE.'\' LIMIT 1') !== []) {
            throw new Problem("$this->address isn't empty. The copy needs an empty database, so nothing gets overwritten by accident.");
        }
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
            $statement = $this->pdo->prepare($sql);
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

    /** A value as it is written in SQL. */
    public function quote(string $value): string
    {
        return (string) $this->pdo->quote($value);
    }

    /** A value of a column as it is written in SQL. */
    public function literal(Column $column, ?string $value): string
    {
        if ($value === null) {
            return 'NULL';
        }

        // Comes as a number. Between quotes it would be taken for characters.
        if ($column->type === 'bit' && ctype_digit($value)) {
            return $value;
        }

        return in_array($column->type, self::BINARY, true) ? "x'".bin2hex($value)."'" : $this->quote($value);
    }

    public static function name(string $name): string
    {
        return '`'.str_replace('`', '``', $name).'`';
    }

    /** What went wrong. MySQL puts values from the rows into many messages, so quoted parts only stay where they are names. */
    private static function reason(PDOException $e): string
    {
        $message = is_string($e->errorInfo[2] ?? null) ? $e->errorInfo[2] : $e->getMessage();
        if (in_array($e->errorInfo[1] ?? $e->getCode(), self::NAMES_ONLY, true)) {
            return $message;
        }
        $place = preg_match("/ for (?:key|column) '[^' ]+'(?: at row \\d+)?$/D", $message, $match) === 1 ? $match[0] : '';

        return preg_replace("/'.*'/s", '(value hidden)', substr($message, 0, strlen($message) - strlen($place))).$place;
    }
}
