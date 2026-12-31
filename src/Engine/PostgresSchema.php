<?php

declare(strict_types=1);

namespace Dbsnag\Engine;

use Dbsnag\Column;
use Dbsnag\Database;
use Dbsnag\ForeignKey;
use Dbsnag\Mark;
use Dbsnag\Problem;
use Dbsnag\Schema;
use Dbsnag\Table;

/** Reads the structure of a PostgreSQL database. */
final readonly class PostgresSchema
{
    /** The names the search knows. What isn't here and isn't harmless is "other", and a person has to say what is in it. */
    private const array TYPES = [
        'text' => 'text', 'varchar' => 'varchar', 'bpchar' => 'char', 'citext' => 'text', 'name' => 'varchar', 'inet' => 'varchar',
        'int2' => 'smallint', 'int4' => 'int', 'int8' => 'bigint', 'numeric' => 'decimal', 'float4' => 'float', 'float8' => 'double',
        'json' => 'json', 'jsonb' => 'json', 'bytea' => 'blob',
        'date' => 'date', 'timestamp' => 'timestamp', 'timestamptz' => 'timestamp', 'time' => 'time', 'timetz' => 'time', 'interval' => 'time',
        'bool' => 'bit', 'bit' => 'bit', 'varbit' => 'bit', 'uuid' => 'uuid', 'money' => 'money', 'oid' => 'oid',
    ];

    private const array TEXTS = ['text', 'varchar', 'bpchar', 'citext', 'name'];

    private const array HARMLESS_LISTS = ['int2', 'int4', 'int8', 'numeric', 'float4', 'float8', 'bool', 'uuid', 'time', 'timetz', 'interval', 'timestamp', 'timestamptz'];

    public function __construct(private Database $database) {}

    public function read(): Schema
    {
        $names = ['tables' => [], 'views' => []];
        foreach ($this->database->rows(
            "SELECT c.oid, n.nspname AS schema, c.relname AS name, c.relkind AS kind, EXISTS (SELECT 1 FROM pg_inherits i WHERE i.inhrelid = c.oid)::int AS inherits
            FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
            WHERE c.relkind IN ('r', 'p', 'v', 'm') AND NOT c.relispartition AND ".Postgres::OWN.' AND '.Postgres::noExtension('pg_class', 'c.oid').'
            ORDER BY n.nspname <> \'public\', n.nspname COLLATE "C", c.relname COLLATE "C"'
        ) as $row) {
            $name = Postgres::short((string) $row['schema'], (string) $row['name']);
            if ($row['inherits'] === '1') {
                throw new Problem("The table $name inherits from another one. dbsnag can't copy that yet.");
            }
            if (str_contains($row['schema'].($row['schema'] === 'public' ? $row['name'] : ''), '.')) {
                throw new Problem("dbsnag can't copy the table $name, because of the dot in its name.");
            }
            $names[in_array($row['kind'], ['r', 'p'], true) ? 'tables' : 'views'][(int) $row['oid']] = $name;
        }
        $names['tables'] = array_diff($names['tables'], [Mark::TABLE]);

        $types = $this->types();
        $columns = $numbers = [];
        foreach ($this->database->rows(
            'SELECT a.attrelid AS tab, a.attnum AS number, a.attname AS name, a.atttypid AS type, a.atttypmod AS size, format_type(a.atttypid, a.atttypmod) AS native,
                a.attnotnull::int AS filled, (a.attgenerated <> \'\')::int AS generated, col_description(a.attrelid, a.attnum) AS comment
            FROM pg_attribute a JOIN pg_class c ON c.oid = a.attrelid JOIN pg_namespace n ON n.oid = c.relnamespace
            WHERE a.attnum > 0 AND NOT a.attisdropped AND c.relkind IN (\'r\', \'p\') AND NOT c.relispartition AND '.Postgres::OWN.' ORDER BY a.attrelid, a.attnum'
        ) as $row) {
            [$type, $size, $isList] = self::type($types, (int) $row['type'], (int) $row['size']);
            $columns[(int) $row['tab']][(string) $row['name']] = new Column(
                (string) $row['name'],
                $type,
                in_array($type, ['varchar', 'char'], true) && $size > 4 ? $size - 4 : null,
                $row['filled'] !== '1',
                $row['generated'] === '1',
                (string) $row['comment'],
                rtrim((string) $row['native'], '[]').($isList ? '[]' : ''),
            );
            $numbers[(int) $row['tab']][(int) $row['number']] = (string) $row['name'];
        }

        $keys = [];
        foreach ($this->database->rows(
            'SELECT i.indrelid AS tab, i.indisprimary::int AS main, c.relname AS name, array_to_string(ARRAY(SELECT unnest(i.indkey) LIMIT i.indnkeyatts), \',\') AS numbers
            FROM pg_index i JOIN pg_class c ON c.oid = i.indexrelid
            WHERE i.indisunique AND i.indisvalid AND i.indpred IS NULL AND i.indexprs IS NULL ORDER BY c.relname COLLATE "C"'
        ) as $row) {
            $keys[(int) $row['tab']][$row['main'] === '1' ? '' : (string) $row['name']] = self::named($numbers[(int) $row['tab']] ?? [], (string) $row['numbers']);
        }
        // Unique only in part of the rows, or by something worked out: no way to find a row, but made-up values have to be different too.
        $different = [];
        foreach ($this->database->rows(
            "SELECT DISTINCT i.indrelid AS tab, d.refobjsubid AS number FROM pg_index i JOIN pg_depend d ON d.classid = 'pg_class'::regclass AND d.objid = i.indexrelid AND d.refclassid = 'pg_class'::regclass AND d.refobjid = i.indrelid
            WHERE i.indisunique AND d.refobjsubid > 0 AND (i.indpred IS NOT NULL OR i.indexprs IS NOT NULL) ORDER BY 1, 2"
        ) as $row) {
            $different[(int) $row['tab']] = [...$different[(int) $row['tab']] ?? [], ...self::named($numbers[(int) $row['tab']] ?? [], (string) $row['number'])];
        }
        $foreign = [];
        foreach ($this->database->rows(
            "SELECT conrelid AS tab, conname AS name, confrelid AS other, array_to_string(conkey, ',') AS numbers, array_to_string(confkey, ',') AS other_numbers
            FROM pg_constraint WHERE contype = 'f' AND conparentid = 0 ORDER BY conname COLLATE \"C\""
        ) as $row) {
            $other = (int) $row['other'];
            $here = self::named($numbers[(int) $row['tab']] ?? [], (string) $row['numbers']);
            $there = self::named($numbers[$other] ?? [], (string) $row['other_numbers']);
            if (isset($names['tables'][$other]) && $here !== [] && $there !== []) {
                $foreign[(int) $row['tab']][] = new ForeignKey((string) $row['name'], $here, $names['tables'][$other], $there);
            }
        }

        $tables = [];
        foreach ($names['tables'] as $oid => $name) {
            $unique = array_filter($keys[$oid] ?? []);
            $primary = $unique[''] ?? [];
            unset($unique['']);
            $tables[$name] = new Table($name, $columns[$oid] ?? [], $primary, $unique, $foreign[$oid] ?? [], $different[$oid] ?? []);
        }

        return new Schema($tables, array_values($names['views']));
    }

    /** @return array<int, array{name: string, kind: string, base: int, size: int, item: int, isOwn: bool}> */
    private function types(): array
    {
        $types = [];
        foreach ($this->database->rows(
            "SELECT t.oid, t.typname AS name, t.typtype AS kind, t.typbasetype AS base, t.typtypmod AS size, CASE WHEN t.typcategory = 'A' THEN t.typelem ELSE 0 END AS item, (n.nspname = 'pg_catalog')::int AS own
            FROM pg_type t JOIN pg_namespace n ON n.oid = t.typnamespace"
        ) as $row) {
            $types[(int) $row['oid']] = ['name' => (string) $row['name'], 'kind' => (string) $row['kind'], 'base' => (int) $row['base'], 'size' => (int) $row['size'], 'item' => (int) $row['item'], 'isOwn' => $row['own'] === '1'];
        }

        return $types;
    }

    /**
     * @param  array<int, array{name: string, kind: string, base: int, size: int, item: int, isOwn: bool}>  $types
     * @return array{string, int, bool} the name the search knows, the length with four more, and whether it is a list
     */
    private static function type(array $types, int $oid, int $size): array
    {
        // A type of one's own that is another one with a condition
        while (($types[$oid]['kind'] ?? '') === 'd') {
            $size = $types[$oid]['size'];
            $oid = $types[$oid]['base'];
        }
        $type = $types[$oid] ?? null;
        if ($type !== null && $type['item'] !== 0) {
            $item = $types[$type['item']] ?? null;
            $name = match (true) {
                in_array($item['name'] ?? '', self::TEXTS, true) => 'json',
                in_array($item['name'] ?? '', self::HARMLESS_LISTS, true), ($item['kind'] ?? '') === 'e' => 'list',
                default => 'other',
            };

            return [$name, 0, true];
        }

        return [match (true) {
            $type === null => 'other',
            $type['kind'] === 'e' => 'enum',
            $type['kind'] === 'r', $type['kind'] === 'm' => 'range',
            $type['isOwn'] || $type['name'] === 'citext' => self::TYPES[$type['name']] ?? 'other',
            default => 'other',
        }, $size, false];
    }

    /**
     * @param  array<int, string>  $names  of the columns, by their numbers
     * @return list<string> nothing when one of them isn't there
     */
    private static function named(array $names, string $numbers): array
    {
        $found = array_map(static fn (string $number): ?string => $names[(int) $number] ?? null, explode(',', $numbers));

        return in_array(null, $found, true) ? [] : $found;
    }
}
