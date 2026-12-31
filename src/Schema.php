<?php

declare(strict_types=1);

namespace Dbsnag;

/** The structure of a database. */
final readonly class Schema
{
    /**
     * @param  array<string, Table>  $tables  by name, in the order of the alphabet
     * @param  list<string>  $views
     */
    public function __construct(public array $tables, public array $views) {}

    public static function of(Database $database): self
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

        return new self($tables, $names['VIEW']);
    }
}
