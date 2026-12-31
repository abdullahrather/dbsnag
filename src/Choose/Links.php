<?php

declare(strict_types=1);

namespace Dbsnag\Choose;

use Dbsnag\Column;
use Dbsnag\Database;
use Dbsnag\ForeignKey;
use Dbsnag\Problem;
use Dbsnag\Schema;
use Dbsnag\Table;

/** Finds columns that point to another table although no foreign key says so, as in most older databases. */
final readonly class Links
{
    private const array WHOLE = ['tinyint', 'smallint', 'mediumint', 'int', 'bigint'];

    /** So many different values are looked up in the other table. */
    private const int VALUES = 1000;

    public function __construct(private Database $database) {}

    /** @return array<string, string> such as "orders.customer_id" => "customers.id" */
    public function guess(Schema $schema): array
    {
        $targets = $this->targets($schema);
        $links = [];
        foreach ($schema->tables as $table) {
            $known = array_merge(...array_map(static fn (ForeignKey $key): array => $key->columns, $table->foreignKeys));
            foreach ($table->columns as $column) {
                if (in_array($column->name, $known, true)) {
                    continue;
                }
                foreach (self::names($table, $column) as $name) {
                    if (! isset($targets[$name])) {
                        continue;
                    }
                    [$other, $key] = $targets[$name];
                    if (($other !== $table || $key !== $column) && self::group($column) === self::group($key) && $this->matches($table, $column, $other, $key)) {
                        $links["$table->name.$column->name"] = "$other->name.$key->name";

                        continue 2;
                    }
                }
            }
        }

        ksort($links); // Servers put capital letters in different places.

        return $links;
    }

    /** @return array<string, array{Table, Column}> by the names a column pointing there would have */
    private function targets(Schema $schema): array
    {
        $targets = $twice = [];
        foreach ($schema->tables as $table) {
            if (count($table->primaryKey) !== 1) {
                continue;
            }
            $key = $table->columns[$table->primaryKey[0]];
            $words = explode('_', self::plain(self::own($table)));
            // wp_posts is also called posts, and one of them is a post.
            $names = [];
            for ($i = 0; $i < count($words); $i++) {
                $name = implode('', array_slice($words, $i));
                $names = [...$names, $name, ...self::singular($name)];
            }
            $own = str_replace('_', '', self::plain($key->name));
            foreach (array_unique([...array_map(static fn (string $name): string => "{$name}id", $names), ...$own === 'id' ? [] : [$own]]) as $name) {
                if (isset($targets[$name]) && $targets[$name][0] !== $table) {
                    $twice[$name] = true;
                }
                $targets[$name] = [$table, $key];
            }
        }

        return array_diff_key($targets, $twice);
    }

    /** @return list<string> */
    private static function names(Table $table, Column $column): array
    {
        $words = explode('_', self::plain($column->name));
        // customer_id, id_customer and fk_customer mean the same.
        if (count($words) > 1 && in_array($words[0], ['id', 'fk'], true)) {
            $words = [...array_slice($words, 1), 'id'];
        }
        $names = [];
        // billing_customer_id also points to a customer, but the longest name that fits is the best one.
        for ($i = 0; $i < count($words); $i++) {
            $names[] = implode('', array_slice($words, $i));
        }
        if (in_array(implode('', $words), ['parentid', 'parent'], true) && count($table->primaryKey) === 1) {
            $own = explode('_', self::plain(self::own($table)));
            $names[] = $own[count($own) - 1].'id';
        }

        return $names === ['id'] ? [] : array_values(array_diff($names, ['id']));
    }

    /** @return list<string> */
    private static function singular(string $name): array
    {
        return match (true) {
            str_ends_with($name, 'ies') => [substr($name, 0, -3).'y'],
            str_ends_with($name, 'ses'), str_ends_with($name, 'xes') => [substr($name, 0, -2), substr($name, 0, -1)],
            str_ends_with($name, 's') => [substr($name, 0, -1)],
            default => [],
        };
    }

    /** The name without the schema of PostgreSQL: crm.people are people. */
    private static function own(Table $table): string
    {
        return substr($table->name, (int) strrpos(".$table->name", '.'));
    }

    private static function plain(string $name): string
    {
        return strtolower((string) preg_replace('/(?<=[a-z\d])(?=[A-Z])/', '_', $name));
    }

    private static function group(Column $column): string
    {
        return in_array($column->type, self::WHOLE, true) ? 'number' : ($column->isText() ? 'text' : $column->type);
    }

    /** Whether nearly all values are there. A few may point to rows that were deleted since. */
    private function matches(Table $table, Column $column, Table $other, Column $key): bool
    {
        $name = $this->database->name($column->name);
        // Older applications write 0 or nothing where no row is meant.
        $isMeant = $column->type === 'uuid' ? '' : " AND $name <> ".($column->isText() ? "''" : '0');
        try {
            $row = $this->database->rows(
                "SELECT COUNT(*) AS number, COUNT(other.found) AS found FROM (SELECT DISTINCT $name AS value FROM ".$this->database->engine->table($table->name)." WHERE $name IS NOT NULL$isMeant LIMIT ".self::VALUES.') AS sample
                LEFT JOIN (SELECT '.$this->database->name($key->name).' AS found FROM '.$this->database->engine->table($other->name).') AS other ON other.found = sample.value'
            )[0];
        } catch (Problem) {
            return false; // Texts in different languages can't be compared, so nothing points there.
        }

        return $row['number'] !== '0' && (int) $row['found'] >= 0.9 * (int) $row['number'];
    }
}
