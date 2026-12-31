<?php

declare(strict_types=1);

namespace Dbsnag\Choose;

use Closure;
use Dbsnag\Database;
use Dbsnag\ForeignKey;
use Dbsnag\Problem;
use Dbsnag\Schema;
use Dbsnag\Table;
use Generator;

/**
 * Chooses rows for a smaller copy that still fits together: some rows to start with, everything that belongs to them (the
 * orders of a customer), and every row those need (the products in the orders). What belongs to a row that is only needed
 * stays out, or the other orders of each product would bring in all customers. Of the tables this never comes to, it takes
 * the rows whose links all lead to something in the copy.
 */
final class Chooser
{
    /** @var array<string, array<string, true>> */
    private array $rows = [];

    /** @var array<string, array<string, true>> the rows whose belongings come too */
    private array $full = [];

    /** @var array<string, array<string, array<string, true>>> by table and columns: values that others can point to */
    private array $targets = [];

    /** @var list<array{string, int, bool, string}> what to look for next: table, link, whether it belongs to a chosen row or is only needed, value */
    private array $next = [];

    /** @var array<int, array<string, true>> what was looked for already, by link, with what is needed and what belongs apart */
    private array $asked = [];

    /** @var array<string, list<int>> the links that lead to each table, by their number */
    private array $incoming = [];

    /** @var array<string, list<int>> the links that start in each table */
    private array $outgoing = [];

    /** @var list<ForeignKey> */
    private array $links = [];

    /** @var list<string> the table each link starts in */
    private array $from = [];

    public function __construct(private readonly Database $source, private readonly Schema $schema)
    {
        foreach ($schema->tables as $table) {
            foreach ($table->foreignKeys as $link) {
                $this->incoming[$link->otherTable][] = $this->outgoing[$table->name][] = count($this->links);
                $this->links[] = $link;
                $this->from[] = $table->name;
            }
        }
    }

    /** @param array<string, int|string> $start by table: how many rows, or a condition in SQL */
    public function choose(array $start): Choice
    {
        if ($start === []) {
            return Choice::everything();
        }
        foreach ($start as $name => $which) {
            $table = $this->schema->tables[$name] ?? throw new Problem("There is no table $name to start with.");
            $this->rows[$name] = [];
            $this->add($table, is_int($which) ? $this->some($table, $which) : " WHERE ($which)", true);
        }
        while ($this->next !== []) {
            $groups = [];
            foreach ($this->next as [$name, $number, $isFull, $value]) {
                $groups["$number ".(int) $isFull] ??= [$name, $isFull ? $this->links[$number]->columns : $this->links[$number]->otherColumns, $isFull, []];
                $groups["$number ".(int) $isFull][3][] = Choice::values($value);
            }
            $this->next = [];
            foreach ($groups as [$name, $columns, $isFull, $values]) {
                foreach (array_chunk($values, Choice::AT_ONCE) as $some) {
                    $this->add($this->schema->tables[$name], ' WHERE '.Choice::in($this->source, $this->schema->tables[$name], $columns, $some), $isFull);
                }
            }
        }
        $this->others(array_map(strval(...), array_keys($start)));

        return new Choice($this->rows);
    }

    /** Spread over the whole table, and the same ones every time */
    private function some(Table $table, int $number): string
    {
        $key = Choice::key($table);

        return ($key === null ? '' : ' ORDER BY '.$this->source->engine->mixed($key))." LIMIT $number";
    }

    /** Takes the rows found and notes what they need and what belongs to them. */
    private function add(Table $table, string $which, bool $isFull): void
    {
        foreach ($this->read($table, $which) as $id => $row) {
            if (! isset($this->rows[$table->name][$id])) {
                $this->rows[$table->name][$id] = true;
                $this->offer($table, $row);
                foreach ($this->outgoing[$table->name] ?? [] as $number) {
                    $this->ask($this->links[$number]->otherTable, $number, false, $this->pointer($number, $row));
                }
            }
            if ($isFull && ! isset($this->full[$table->name][$id])) {
                $this->full[$table->name][$id] = true;
                foreach ($this->incoming[$table->name] ?? [] as $number) {
                    $this->ask($this->from[$number], $number, true, self::value($this->links[$number]->otherColumns, $row));
                }
            }
        }
    }

    private function ask(string $table, int $number, bool $isFull, ?string $value): void
    {
        if ($value !== null && ! isset($this->asked[$number][(int) $isFull.$value])) {
            $this->asked[$number][(int) $isFull.$value] = true;
            $this->next[] = [$table, $number, $isFull, $value];
        }
    }

    /**
     * @return Generator<string, array<string, string|null>> by what tells the rows apart
     */
    private function read(Table $table, string $which): Generator
    {
        $key = Choice::key($table);
        $columns = $key ?? [];
        foreach ($this->outgoing[$table->name] ?? [] as $number) {
            $columns = [...$columns, ...$this->links[$number]->columns];
        }
        foreach ($this->incoming[$table->name] ?? [] as $number) {
            $columns = [...$columns, ...$this->links[$number]->otherColumns];
        }
        $select = $key === null ? $table->select($this->source, array_values(array_unique($columns))) : array_map(fn (string $name): string => $this->source->engine->read($table->columns[$name]), array_values(array_unique($columns)));
        foreach ($this->outgoing[$table->name] ?? [] as $number) {
            $select = [...$select, ...$this->asWrittenThere($table, $number)];
        }
        foreach ($this->source->each('SELECT '.implode(', ', $select).' FROM '.$this->source->engine->table($table->name).$which) as $row) {
            yield Choice::id($table, $row) => $row;
        }
    }

    /**
     * For most languages, the server takes "ünï" and "Ünï" for the same. So it has to say how the other row writes it.
     *
     * @return list<string>
     */
    private function asWrittenThere(Table $table, int $number): array
    {
        $link = $this->links[$number];
        if (array_filter($link->columns, static fn (string $name): bool => $table->columns[$name]->isText()) === []) {
            return [];
        }
        $isSame = implode(' AND ', array_map(fn (string $column, string $other): string => 'other.'.$this->source->name($other).' = '.$this->source->engine->table($table->name).'.'.$this->source->name($column), $link->columns, $link->otherColumns));

        return array_map(
            fn (string $other, int $i): string => '(SELECT other.'.$this->source->name($other).' FROM '.$this->source->engine->table($link->otherTable)." AS other WHERE $isSame LIMIT 1) AS ".$this->source->name("link $number $i"),
            $link->otherColumns, array_keys($link->otherColumns),
        );
    }

    /**
     * Notes the values of a row that others can point to.
     *
     * @param  array<string, string|null>  $row
     */
    private function offer(Table $table, array $row): void
    {
        foreach ($this->incoming[$table->name] ?? [] as $number) {
            $value = self::value($this->links[$number]->otherColumns, $row);
            if ($value !== null) {
                $this->targets[$table->name][Choice::join($this->links[$number]->otherColumns)][$value] = true;
            }
        }
    }

    /**
     * What the link in this row points to, or null for nothing.
     *
     * @param  array<string, string|null>  $row
     */
    private function pointer(int $number, array $row): ?string
    {
        $link = $this->links[$number];
        if (array_key_exists("link $number 0", $row)) {
            return self::value(array_map(static fn (int $i): string => "link $number $i", array_keys($link->columns)), $row);
        }

        // Without a foreign key to check it, many applications write 0 or nothing when there is no other row.
        return ! $link->isChecked && in_array($row[$link->columns[0]], ['0', ''], true) ? null : self::value($link->columns, $row);
    }

    /**
     * @param  non-empty-list<string>  $columns
     * @param  array<string, string|null>  $row
     */
    private static function value(array $columns, array $row): ?string
    {
        $values = [];
        foreach ($columns as $column) {
            if ($row[$column] === null) {
                return null;
            }
            $values[] = $row[$column];
        }

        return Choice::join($values);
    }

    /** @param list<string> $start */
    private function others(array $start): void
    {
        $reached = $this->reach($start, fn (string $table): array => array_map(fn (int $number): string => $this->from[$number], $this->incoming[$table] ?? []));
        $reached = $this->reach($reached, fn (string $table): array => array_map(fn (int $number): string => $this->links[$number]->otherTable, $this->outgoing[$table] ?? []));
        foreach ($reached as $name) {
            $this->rows[$name] ??= [];
        }
        $waiting = array_values(array_diff(array_map(strval(...), array_keys($this->schema->tables)), $reached));
        while ($waiting !== []) {
            // First the tables that only point to finished ones. When there are none, the rest points to each other in a circle.
            $ready = array_values(array_filter($waiting, fn (string $name): bool => array_filter($this->outgoing[$name] ?? [], fn (int $number): bool => in_array($this->links[$number]->otherTable, $waiting, true)) === []));
            $ready = $ready === [] ? $waiting : $ready;
            $this->fitting($ready);
            $waiting = array_values(array_diff($waiting, $ready));
        }
    }

    /**
     * @param  list<string>  $tables
     * @param  Closure(string): list<string>  $next
     * @return list<string>
     */
    private function reach(array $tables, Closure $next): array
    {
        for ($i = 0; $i < count($tables); $i++) {
            $tables = [...$tables, ...array_values(array_diff(array_unique($next($tables[$i])), $tables))];
        }

        return $tables;
    }

    /**
     * Takes the rows whose links all lead to rows in the copy.
     *
     * @param  list<string>  $tables
     */
    private function fitting(array $tables): void
    {
        $rows = [];
        foreach ($tables as $name) {
            if (! isset($this->outgoing[$name])) {
                continue; // whole
            }
            $this->rows[$name] = $rows[$name] = [];
            foreach ($this->read($this->schema->tables[$name], '') as $id => $row) {
                $rows[$name][$id] = $row;
            }
        }
        do {
            foreach ($rows as $name => $some) {
                unset($this->targets[$name]);
                foreach ($some as $row) {
                    $this->offer($this->schema->tables[$name], $row);
                }
            }
            $before = array_sum(array_map(count(...), $rows));
            foreach ($rows as $name => $some) {
                $rows[$name] = array_filter($some, fn (array $row): bool => $this->fits((string) $name, $row));
            }
        } while (array_sum(array_map(count(...), $rows)) < $before);
        foreach ($rows as $name => $some) {
            $this->rows[$name] = array_fill_keys(array_keys($some), true);
        }
    }

    /** @param array<string, string|null> $row */
    private function fits(string $table, array $row): bool
    {
        foreach ($this->outgoing[$table] ?? [] as $number) {
            $other = $this->links[$number]->otherTable;
            $value = $this->pointer($number, $row);
            if ($value !== null && isset($this->rows[$other]) && ! isset($this->targets[$other][Choice::join($this->links[$number]->otherColumns)][$value])) {
                return false;
            }
        }

        return true;
    }
}
