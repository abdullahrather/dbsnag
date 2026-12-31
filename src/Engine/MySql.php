<?php

declare(strict_types=1);

namespace Dbsnag\Engine;

use Dbsnag\Address;
use Dbsnag\Column;
use Dbsnag\Database;
use Dbsnag\ForeignKey;
use Dbsnag\Mark;
use Dbsnag\Problem;
use Dbsnag\Schema;
use Dbsnag\Table;
use Generator;
use PDO;
use PDOException;

/** MySQL and MariaDB */
final readonly class MySql implements Engine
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

    public function connect(Address $address): PDO
    {
        if (! extension_loaded('pdo_mysql')) {
            throw new Problem('For MySQL and MariaDB, PHP needs the extension pdo_mysql.');
        }
        try {
            $pdo = new PDO(
                sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $address->host, $address->port, $address->database),
                $address->user,
                $address->password,
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => true, PDO::ATTR_STRINGIFY_FETCHES => true, PDO::ATTR_TIMEOUT => 10, PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => false],
            );
        } catch (PDOException $e) {
            // It waits for a greeting that only MySQL sends.
            throw ($e->errorInfo[1] ?? null) === 2006 ? new Problem("$address doesn't answer like MySQL. If it is PostgreSQL, the address starts with postgres://.") : $e;
        }
        // The same time zone on both sides, or times would move.
        $pdo->exec("SET SESSION sql_mode = '".self::SQL_MODE."', SESSION time_zone = '+00:00'");

        return $pdo;
    }

    public function begin(Database $source): void
    {
        $source->run('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $source->run('SET SESSION TRANSACTION READ ONLY');
        $source->run('START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY');
    }

    public function each(PDO $pdo, string $sql, array $values): Generator
    {
        $statement = $pdo->prepare($sql);
        $statement->execute($values);
        try {
            while (is_array($row = $statement->fetch(PDO::FETCH_ASSOC))) {
                /** @var array<string, string|null> $row */
                yield $row;
            }
        } finally {
            $statement->closeCursor();
        }
    }

    /** MySQL puts values from the rows into many messages, so quoted parts only stay where they are names. */
    public function reason(PDOException $e): string
    {
        $message = is_string($e->errorInfo[2] ?? null) ? $e->errorInfo[2] : $e->getMessage();
        if (in_array($e->errorInfo[1] ?? $e->getCode(), self::NAMES_ONLY, true)) {
            return $message;
        }
        $place = preg_match("/ for (?:key|column) '[^' ]+'(?: at row \\d+)?$/D", $message, $match) === 1 ? $match[0] : '';

        return preg_replace("/'.*'/s", '(value hidden)', substr($message, 0, strlen($message) - strlen($place))).$place;
    }

    public function schema(Database $database): Schema
    {
        $names = ['BASE TABLE' => [], 'VIEW' => []];
        foreach ($database->rows('SELECT TABLE_NAME AS name, TABLE_TYPE AS type FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() ORDER BY TABLE_NAME') as $row) {
            // MariaDB calls a table that keeps its old rows SYSTEM VERSIONED.
            $names[$row['type'] === 'SYSTEM VERSIONED' ? 'BASE TABLE' : (string) $row['type']][] = (string) $row['name'];
        }
        // Says something about that database, and isn't a part of it
        $names['BASE TABLE'] = array_values(array_diff($names['BASE TABLE'], [Mark::TABLE]));

        $columns = [];
        foreach ($database->rows(
            'SELECT TABLE_NAME AS tab, COLUMN_NAME AS name, DATA_TYPE AS type, CHARACTER_MAXIMUM_LENGTH AS length, IS_NULLABLE AS nullable, GENERATION_EXPRESSION AS expression, COLUMN_COMMENT AS comment
            FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() ORDER BY TABLE_NAME, ORDINAL_POSITION'
        ) as $row) {
            $columns[(string) $row['tab']][(string) $row['name']] = new Column(
                (string) $row['name'],
                strtolower((string) $row['type']),
                $row['length'] === null ? null : (int) $row['length'],
                $row['nullable'] === 'YES',
                ($row['expression'] ?? '') !== '',
                (string) $row['comment'],
            );
        }

        $keys = [];
        foreach ($database->rows(
            'SELECT TABLE_NAME AS tab, INDEX_NAME AS name, COLUMN_NAME AS col FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA = DATABASE() AND NON_UNIQUE = 0 ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX'
        ) as $row) {
            $keys[(string) $row['tab']][(string) $row['name']][] = $row['col'];
        }

        /** @var array<string, array<string, array{other: string, columns: non-empty-list<string>, otherColumns: non-empty-list<string>}>> $foreign */
        $foreign = [];
        foreach ($database->rows(
            'SELECT TABLE_NAME AS tab, CONSTRAINT_NAME AS name, COLUMN_NAME AS col, REFERENCED_TABLE_NAME AS other, REFERENCED_COLUMN_NAME AS other_col
            FROM information_schema.KEY_COLUMN_USAGE
            WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_SCHEMA = DATABASE() ORDER BY TABLE_NAME, CONSTRAINT_NAME, ORDINAL_POSITION'
        ) as $row) {
            $before = $foreign[(string) $row['tab']][(string) $row['name']] ?? null;
            $foreign[(string) $row['tab']][(string) $row['name']] = [
                'other' => (string) $row['other'],
                'columns' => [...$before['columns'] ?? [], (string) $row['col']],
                'otherColumns' => [...$before['otherColumns'] ?? [], (string) $row['other_col']],
            ];
        }

        $tables = [];
        foreach ($names['BASE TABLE'] as $name) {
            // A key over an expression, such as LOWER(mail), has a part without a column. The rest of it alone isn't unique.
            $unique = array_filter(array_map(
                static fn (array $columns): array => in_array(null, $columns, true) ? [] : array_map(strval(...), $columns),
                $keys[$name] ?? [],
            ));
            $primary = $unique['PRIMARY'] ?? [];
            unset($unique['PRIMARY']);
            $foreignKeys = [];
            foreach ($foreign[$name] ?? [] as $constraint => $key) {
                $foreignKeys[] = new ForeignKey((string) $constraint, $key['columns'], $key['other'], $key['otherColumns']);
            }
            $tables[$name] = new Table($name, $columns[$name] ?? [], $primary, $unique, $foreignKeys);
        }

        return new Schema($tables, $names['VIEW']);
    }

    public function name(string $name): string
    {
        return '`'.str_replace('`', '``', $name).'`';
    }

    public function table(string $name): string
    {
        return $this->name($name);
    }

    public function read(Column $column): string
    {
        // MySQL shows only six digits of a FLOAT. Adding zero turns it into a DOUBLE, which is shown in full.
        return $this->name($column->name).($column->type === 'float' ? ' + 0e0 AS '.$this->name($column->name) : '');
    }

    public function literal(Database $database, Column $column, string $value): string
    {
        // Comes as a number. Between quotes it would be taken for characters.
        if ($column->type === 'bit' && ctype_digit($value)) {
            return $value;
        }

        return in_array($column->type, self::BINARY, true) ? "x'".bin2hex($value)."'" : $database->quote($value);
    }

    public function insert(string $table, array $columns): string
    {
        return 'INSERT INTO '.$this->table($table).' ('.implode(', ', array_map($this->name(...), $columns)).') VALUES ';
    }

    public function oneIn(int $number, array $key): string
    {
        return "MOD({$this->hash($key)}, $number) = 0";
    }

    public function mixed(array $key): string
    {
        return $this->hash($key).', '.implode(', ', array_map($this->name(...), $key));
    }

    /** @param non-empty-list<string> $key */
    private function hash(array $key): string
    {
        return "CRC32(CONCAT_WS(',', ".implode(', ', array_map($this->name(...), $key)).'))';
    }

    public function has(Database $database, string $table): bool
    {
        return $database->rows('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '.$database->quote($table)) !== [];
    }

    public function isEmpty(Database $database): bool
    {
        return $database->rows("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME <> '".Mark::TABLE."' LIMIT 1") === [];
    }

    public function clear(Database $target): void
    {
        $target->run('SET SESSION foreign_key_checks = 0');
        $names = array_column($target->rows("SELECT TABLE_NAME AS name FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'VIEW'"), 'name');
        foreach ($names as $name) {
            $target->run('DROP VIEW '.$this->name((string) $name));
        }
        foreach ($target->rows('SELECT ROUTINE_TYPE AS kind, ROUTINE_NAME AS name FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE()') as $row) {
            $target->run("DROP {$row['kind']} ".$this->name((string) $row['name']));
        }
        $names = array_column($target->rows("SELECT TABLE_NAME AS name FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() ORDER BY TABLE_NAME = '".Mark::TABLE."'"), 'name');
        foreach ($names as $name) {
            $target->run('DROP TABLE '.$this->name((string) $name));
        }
        $target->run('SET SESSION foreign_key_checks = 1');
    }

    public function prepare(Database $source, Database $target, Schema $schema): void
    {
        // Tables may refer to each other in a circle, so no order would satisfy the checks.
        $target->run('SET SESSION foreign_key_checks = 0, SESSION unique_checks = 0');
        foreach ($schema->tables as $table) {
            $target->run((string) ($source->rows('SHOW CREATE TABLE '.$this->name($table->name))[0]['Create Table'] ?? ''));
        }
    }

    public function finish(Database $source, Database $target, Schema $schema): void
    {
        $target->run('SET SESSION foreign_key_checks = 1, SESSION unique_checks = 1');
    }

    public function extras(Database $source, Database $target, Schema $schema): array
    {
        return (new MySqlExtras($source, $target))->copy($schema);
    }
}
