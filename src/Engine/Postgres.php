<?php

declare(strict_types=1);

namespace Dbsnag\Engine;

use Dbsnag\Address;
use Dbsnag\Column;
use Dbsnag\Database;
use Dbsnag\Mark;
use Dbsnag\Problem;
use Dbsnag\Schema;
use Generator;
use PDO;
use PDOException;

final readonly class Postgres implements Engine
{
    /** Schemas that belong to the server, and everything that came with an extension */
    public const string OWN = "n.nspname NOT IN ('pg_catalog', 'information_schema') AND n.nspname !~ '^pg_(toast|temp)'";

    private const array SESSION = [
        // Every name is written with its schema then, also by the server.
        'search_path' => '',
        'client_encoding' => 'UTF8',
        'DateStyle' => 'ISO, YMD',
        'IntervalStyle' => 'postgres',
        'TimeZone' => 'UTC',
        'bytea_output' => 'hex',
        'extra_float_digits' => '3',
        'standard_conforming_strings' => 'on',
        // An error is better than a copy without the rows this user may not see.
        'row_security' => 'off',
        'statement_timeout' => '0',
        'idle_in_transaction_session_timeout' => '0',
        'client_min_messages' => 'warning',
        // Functions may name tables that come later.
        'check_function_bodies' => 'off',
    ];

    /** About so many bytes are fetched at once. */
    private const int BYTES = 8_000_000;

    public function connect(Address $address): PDO
    {
        if (! extension_loaded('pdo_pgsql')) {
            throw new Problem('For PostgreSQL, PHP needs the extension pdo_pgsql.');
        }
        $quoted = array_map(static fn (string $value): string => "'".addcslashes($value, "'\\")."'", [$address->host, $address->database, $address->user, $address->password]);
        $pdo = new PDO(
            vsprintf("pgsql:host=%s;port=$address->port;dbname=%s;user=%s;password=%s;connect_timeout=10;application_name=dbsnag", $quoted),
            options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => true, PDO::ATTR_STRINGIFY_FETCHES => true],
        );
        foreach (self::SESSION as $name => $value) {
            $pdo->exec("SELECT set_config('$name', '$value', false)");
        }

        return $pdo;
    }

    public function begin(Database $source): void
    {
        $source->run('BEGIN ISOLATION LEVEL REPEATABLE READ READ ONLY');
    }

    /** The driver would take all rows into memory, so they are fetched with a cursor. */
    public function each(PDO $pdo, string $sql, array $values): Generator
    {
        $cursor = 'dbsnag_'.bin2hex(random_bytes(6));
        // Within a transaction, a mistake would make every later statement fail too. Going back to this point prevents that.
        $isOwn = ! $pdo->inTransaction();
        $pdo->exec($isOwn ? 'BEGIN' : "SAVEPOINT $cursor");
        try {
            $pdo->prepare("DECLARE $cursor NO SCROLL CURSOR FOR $sql")->execute($values);
            if (! $isOwn) {
                $pdo->exec("RELEASE $cursor");
            }
        } catch (PDOException $e) {
            $pdo->exec($isOwn ? 'ROLLBACK' : "ROLLBACK TO $cursor");
            throw $e;
        }
        try {
            $number = 100;
            do {
                $statement = $pdo->query("FETCH $number FROM $cursor");
                $rows = $statement === false ? [] : $statement->fetchAll(PDO::FETCH_ASSOC);
                $bytes = 0;
                foreach ($rows as $row) {
                    /** @var array<string, string|resource|null> $row */
                    foreach ($row as $name => $value) {
                        $row[$name] = is_resource($value) ? (string) stream_get_contents($value) : $value;
                        $bytes += strlen((string) $row[$name]);
                    }
                    /** @var array<string, string|null> $row */
                    yield $row;
                }
                $isLast = count($rows) < $number;
                $number = (int) max(1, min(5000, self::BYTES / max(1, $bytes / max(1, count($rows)))));
            } while (! $isLast);
        } finally {
            try {
                $pdo->exec("CLOSE $cursor");
                $isOwn && $pdo->exec('COMMIT');
            } catch (PDOException) {
                // After a mistake, only this is possible. The mistake itself is already on its way.
                $isOwn && $pdo->exec('ROLLBACK');
            }
        }
    }

    /** Values from the rows stand in the lines behind the first one, and in quotes where a value has the wrong form. */
    public function reason(PDOException $e): string
    {
        $message = is_string($e->errorInfo[2] ?? null) ? $e->errorInfo[2] : $e->getMessage();
        $message = (string) preg_replace('/^(?:SQLSTATE\[\w+\] (?:\[\d+\] )?)?(?:ERROR: +)?/', '', trim(explode("\n", $message)[0]));
        $class = substr((string) (is_string($e->errorInfo[0] ?? null) ? $e->errorInfo[0] : $e->getCode()), 0, 2);

        return in_array($class, ['08', '23', '25', '28', '2B', '3D', '3F', '42', '53', '55', '57', '0A'], true) ? $message : (string) preg_replace('/".*"/s', '(value hidden)', $message);
    }

    public function schema(Database $database): Schema
    {
        return (new PostgresSchema($database))->read();
    }

    public function name(string $name): string
    {
        return '"'.str_replace('"', '""', $name).'"';
    }

    /** Tables outside of the schema "public" are called "schema.table". */
    public function table(string $name): string
    {
        $parts = explode('.', $name, 2);

        return $this->name(isset($parts[1]) ? $parts[0] : 'public').'.'.$this->name($parts[1] ?? $parts[0]);
    }

    public static function short(string $schema, string $name): string
    {
        return $schema === 'public' ? $name : "$schema.$name";
    }

    public function read(Column $column): string
    {
        $name = $this->name($column->name);

        return match (true) {
            // JSON is searched value by value, and so are lists of texts then.
            self::isList($column) => "array_to_json($name)::text AS $name",
            // Without the blanks at the end, and "true" and "false" in every version of PHP
            $column->type === 'char', $column->native === 'boolean' => "$name::text AS $name",
            default => $name,
        };
    }

    public function literal(Database $database, Column $column, string $value): string
    {
        return match (true) {
            self::isList($column) => $database->quote(self::list(json_decode($value, true, flags: JSON_THROW_ON_ERROR))),
            $column->type === 'blob' => "'\\x".bin2hex($value)."'",
            default => $database->quote($value),
        };
    }

    private static function isList(Column $column): bool
    {
        return $column->type === 'json' && str_ends_with((string) $column->native, '[]');
    }

    /** ["Anna", null] becomes {"Anna",NULL}. */
    private static function list(mixed $value): string
    {
        return match (true) {
            is_array($value) => '{'.implode(',', array_map(self::list(...), $value)).'}',
            $value === null => 'NULL',
            default => '"'.addcslashes(is_scalar($value) ? (string) $value : '', '"\\').'"',
        };
    }

    public function insert(string $table, array $columns): string
    {
        // Otherwise the server would insist on giving numbers itself.
        return 'INSERT INTO '.$this->table($table).' ('.implode(', ', array_map($this->name(...), $columns)).') OVERRIDING SYSTEM VALUE VALUES ';
    }

    public function oneIn(int $number, array $key): string
    {
        return 'mod(abs(hashtext('.$this->joined($key).")::bigint), $number) = 0";
    }

    public function mixed(array $key): string
    {
        return 'md5('.$this->joined($key).'), '.implode(', ', array_map($this->name(...), $key));
    }

    /** @param non-empty-list<string> $key */
    private function joined(array $key): string
    {
        return "concat_ws(',', ".implode(', ', array_map($this->name(...), $key)).')';
    }

    public function has(Database $database, string $table): bool
    {
        return $database->rows('SELECT 1 AS yes WHERE to_regclass('.$database->quote($this->table($table)).') IS NOT NULL') !== [];
    }

    public function isEmpty(Database $database): bool
    {
        return $database->rows('SELECT 1 AS found FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace WHERE '.self::OWN." AND c.relkind IN ('r', 'p', 'v', 'm', 'f', 'S') AND ".self::noExtension('pg_class', 'c.oid')
            ." AND NOT (n.nspname = 'public' AND c.relname = '".Mark::TABLE."') LIMIT 1") === [];
    }

    public static function noExtension(string $catalog, string $oid): string
    {
        return "NOT EXISTS (SELECT 1 FROM pg_depend e WHERE e.classid = '$catalog'::regclass AND e.objid = $oid AND e.deptype = 'e')";
    }

    public function clear(Database $target): void
    {
        $target->run('BEGIN');
        try {
            foreach ($target->rows('SELECT n.nspname AS name FROM pg_namespace n WHERE '.self::OWN.' AND '.self::noExtension('pg_namespace', 'n.oid')) as $row) {
                $target->run('DROP SCHEMA '.$this->name((string) $row['name']).' CASCADE');
            }
            $target->run('CREATE SCHEMA public');
            $target->run('COMMIT');
        } catch (Problem $problem) {
            $target->run('ROLLBACK');
            throw $problem;
        }
    }

    public function prepare(Database $source, Database $target, Schema $schema): void
    {
        (new PostgresStructure($source, $target))->tables();
    }

    public function finish(Database $source, Database $target, Schema $schema): void
    {
        (new PostgresStructure($source, $target))->keys();
    }

    public function extras(Database $source, Database $target, Schema $schema): array
    {
        return (new PostgresStructure($source, $target))->extras();
    }
}
