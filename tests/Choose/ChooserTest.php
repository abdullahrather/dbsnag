<?php

declare(strict_types=1);

namespace Dbsnag\Tests\Choose;

use Dbsnag\Choose\Chooser;
use Dbsnag\Copier;
use Dbsnag\Database;
use Dbsnag\Problem;
use Dbsnag\Schema;
use Dbsnag\Table;
use Dbsnag\Tests\DatabaseTestCase;

final class ChooserTest extends DatabaseTestCase
{
    private const string SHOP = "CREATE TABLE customers (id INT PRIMARY KEY, name VARCHAR(20), friend INT NULL, FOREIGN KEY (friend) REFERENCES customers(id));
        CREATE TABLE products (id INT PRIMARY KEY); CREATE TABLE pictures (id INT PRIMARY KEY, product INT, FOREIGN KEY (product) REFERENCES products(id));
        CREATE TABLE orders (id INT PRIMARY KEY, customer INT, FOREIGN KEY (customer) REFERENCES customers(id));
        CREATE TABLE items (order_id INT, nr INT, product INT, PRIMARY KEY (order_id, nr), FOREIGN KEY (order_id) REFERENCES orders(id), FOREIGN KEY (product) REFERENCES products(id));
        CREATE TABLE returns (id INT PRIMARY KEY, order_id INT, nr INT, FOREIGN KEY (order_id, nr) REFERENCES items(order_id, nr)); CREATE TABLE countries (code CHAR(2) PRIMARY KEY);
        INSERT INTO customers VALUES (1, 'a', NULL), (2, 'b', 1), (3, 'c', 2), (4, 'd', NULL); INSERT INTO products VALUES (10), (11), (12); INSERT INTO pictures VALUES (100, 10), (101, 11), (102, 12), (103, NULL);
        INSERT INTO orders VALUES (20, 1), (21, 2), (22, 4), (23, NULL); INSERT INTO items VALUES (20, 1, 10), (20, 2, 11), (21, 1, 10), (22, 1, 12); INSERT INTO returns VALUES (30, 20, 2), (31, 22, 1), (32, 22, NULL); INSERT INTO countries VALUES ('de'), ('fr')";

    public function test_what_belongs_to_a_row_comes_with_it_and_so_does_what_that_needs(): void
    {
        // 4 has order 22 with product 12. Nobody needs the other products, orders and customers.
        self::assertSame(['countries' => 2, 'customers' => '4', 'items' => '22', 'orders' => '22', 'pictures' => '102,103', 'products' => '12', 'returns' => '31'], $this->copied(self::SHOP, ['customers' => 'id = 4']));
    }

    public function test_the_other_orders_of_a_product_stay_out(): void
    {
        // Friends point to 1, so they belong to it, with all they have. 4 has nothing to do with them.
        self::assertSame(['countries' => 2, 'customers' => '1,2,3', 'items' => '20,20,21', 'orders' => '20,21', 'pictures' => '100,101,103', 'products' => '10,11', 'returns' => '30'], $this->copied(self::SHOP, ['customers' => 'id = 1']));
        self::assertSame('1,2,3', $this->copied(self::SHOP, ['customers' => 'id = 3'])['customers'], 'The friends it needs');
        self::assertSame('', $this->copied(self::SHOP, ['customers' => 'id = 3'])['orders'], 'but not their orders');
    }

    public function test_a_number_of_rows(): void
    {
        $sql = 'CREATE TABLE t (id INT PRIMARY KEY); INSERT INTO t VALUES (1), (2), (3), (4), (5), (6), (7), (8), (9); CREATE TABLE plain (a INT, b FLOAT); INSERT INTO plain VALUES (1, 0.1), (1, 0.2), (2, NULL)';
        $copied = $this->copied($sql, ['t' => 3, 'plain' => 2]);

        self::assertCount(3, explode(',', (string) $copied['t']));
        self::assertSame($copied, $this->copied($sql, ['t' => 3, 'plain' => 2]));
        self::assertSame('1,1', $copied['plain']);
        self::assertSame(['plain' => 3, 't' => ''], $this->copied($sql, ['t' => 0]));
    }

    public function test_tables_that_point_to_each_other(): void
    {
        $sql = 'CREATE TABLE a (id INT PRIMARY KEY, b INT); CREATE TABLE b (id INT PRIMARY KEY, a INT, FOREIGN KEY (a) REFERENCES a(id)); CREATE TABLE start (id INT PRIMARY KEY);
            INSERT INTO a VALUES (1, 1), (2, NULL); INSERT INTO b VALUES (1, 1), (2, 2); ALTER TABLE a ADD FOREIGN KEY (b) REFERENCES b(id); INSERT INTO start VALUES (1), (2);
            CREATE TABLE c (id INT PRIMARY KEY, start INT, c INT, FOREIGN KEY (start) REFERENCES start(id), FOREIGN KEY (c) REFERENCES c(id)); INSERT INTO c VALUES (1, 1, NULL), (2, 2, NULL), (3, 1, 2)';

        self::assertSame(['a' => '1,2', 'b' => '1,2', 'c' => '1,2,3', 'start' => '1,2'], $this->copied($sql, ['start' => 'id = 1']), 'Row 3 of c needs row 2, and that needs the other start.');
        self::assertSame(['a' => '1', 'b' => '1', 'c' => '1,2,3', 'start' => 2], $this->copied($sql, ['a' => 'id = 1']));
    }

    public function test_keys_of_every_kind(): void
    {
        $sql = "CREATE TABLE a (k VARBINARY(4) PRIMARY KEY); CREATE TABLE b (k VARBINARY(4), n INT, FOREIGN KEY (k) REFERENCES a(k)); INSERT INTO a VALUES (X'FF00'), (X'FE'); INSERT INTO b VALUES (X'FF00', 1), (X'FF00', 1), (X'FE', 2), (NULL, 3);
            CREATE TABLE c (k VARCHAR(20) PRIMARY KEY); CREATE TABLE d (k VARCHAR(20), n INT, FOREIGN KEY (k) REFERENCES c(k)); INSERT INTO c VALUES ('Ünï''1:2'), ('x'); INSERT INTO d VALUES ('ünï''1:2', 1), ('x', 2)";

        $target = $this->target($sql, ['a' => "k = X'FF00'", 'c' => "k <> 'x'"]);

        self::assertSame(['1', '1'], array_column($target->rows('SELECT n FROM b'), 'n'));
        self::assertSame(['1'], array_column($target->rows('SELECT n FROM d'), 'n'));
    }

    public function test_links_the_server_takes_for_the_same(): void
    {
        $sql = "CREATE TABLE c (k VARCHAR(20), part INT, PRIMARY KEY (k, part)); INSERT INTO c VALUES ('Ünï', 1), ('x', 1);
            CREATE TABLE d (id INT PRIMARY KEY, k VARCHAR(20), part INT, FOREIGN KEY (k, part) REFERENCES c(k, part)); INSERT INTO d VALUES (1, 'ünï', 1), (2, 'X', 1), (3, NULL, 1);
            CREATE TABLE start (id INT PRIMARY KEY, k VARCHAR(20), part INT, FOREIGN KEY (k, part) REFERENCES c(k, part)); INSERT INTO start VALUES (1, 'ÜNÏ', 1)";

        self::assertSame(['c' => 'Ünï', 'd' => '1,3', 'start' => '1'], $this->copied($sql, ['start' => 1]));
    }

    public function test_more_rows_than_fit_into_one_query(): void
    {
        $sql = 'CREATE TABLE a (id INT PRIMARY KEY); CREATE TABLE b (id INT PRIMARY KEY, a INT, FOREIGN KEY (a) REFERENCES a(id)); INSERT INTO a VALUES '.implode(', ', array_map(static fn (int $i): string => "($i)", range(1, 1300))).'; INSERT INTO b SELECT id, id FROM a';

        self::assertSame(1200, count(explode(',', (string) $this->copied($sql, ['a' => 'id <= 1200'])['b'])));
    }

    public function test_a_table_that_is_not_there(): void
    {
        $this->expectException(Problem::class);
        $this->expectExceptionMessage('There is no table custmers to start with.');
        $this->copied(self::SHOP, ['custmers' => 5]);
    }

    /**
     * @param  array<string, int|string>  $start
     * @return array<string, int|string> the first column of the rows in each table, or only their number when it was copied whole
     */
    private function copied(string $sql, array $start): array
    {
        $whole = [];
        $target = $this->target($sql, $start, $whole);
        $rows = [];
        foreach (Schema::of($target)->tables as $name => $table) {
            $values = array_column($target->rows('SELECT '.Database::name((string) array_key_first($table->columns)).' AS v FROM '.Database::name($name).' ORDER BY 1'), 'v');
            $rows[$name] = in_array($name, $whole, true) ? count($values) : implode(',', $values);
        }

        return $rows;
    }

    /**
     * @param  array<string, int|string>  $start
     * @param  list<string>  $whole
     */
    private function target(string $sql, array $start, array &$whole = []): Database
    {
        $source = Database::source($this->create($sql));
        $target = Database::target($this->create());
        $schema = Schema::of($source);
        $choice = (new Chooser($source, $schema))->choose($start);
        $whole = array_keys(array_filter($schema->tables, static fn (Table $table): bool => $choice->count($table) === null));
        (new Copier($source, $target, choice: $choice))->copy($schema);
        // Every link has to lead somewhere.
        foreach ($schema->tables as $table) {
            foreach ($table->foreignKeys as $key) {
                $on = implode(' AND ', array_map(static fn (string $a, string $b): string => 'x.'.Database::name($a).' = y.'.Database::name($b), $key->columns, $key->otherColumns));
                $set = implode(' AND ', array_map(static fn (string $a): string => 'x.'.Database::name($a).' IS NOT NULL', $key->columns));
                self::assertSame([], $target->rows('SELECT 1 FROM '.Database::name($table->name).' x LEFT JOIN '.Database::name($key->otherTable)." y ON $on WHERE $set AND y.".Database::name($key->otherColumns[0]).' IS NULL'));
            }
        }

        return $target;
    }
}
