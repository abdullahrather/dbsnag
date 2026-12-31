<?php

declare(strict_types=1);

namespace Dbsnag\Tests;

use Dbsnag\Address;
use Dbsnag\Copier;
use Dbsnag\Database;
use Dbsnag\Problem;
use Dbsnag\Schema;

final class CopierTest extends DatabaseTestCase
{
    /** @return array{Address, array<string, int>} where the copy is, and the number of rows by table */
    private function copy(Address $from): array
    {
        $to = $this->create();
        $source = Database::source($from);
        $counts = [];
        (new Copier($source, Database::target($to)))->copy(Schema::of($source), function (string $table, int $rows) use (&$counts): void {
            $counts[$table] = $rows;
        });

        return [$to, $counts];
    }

    /** Copies one table called t, and checks that the copy has the same structure and the same bytes. */
    private function assert_same_after_copy(string $sql, int $rows): void
    {
        $from = $this->create($sql);
        [$to, $counts] = $this->copy($from);

        self::assertSame(['t' => $rows], $counts);
        [$a, $b] = [Database::source($from), Database::source($to)];
        self::assertSame($a->rows('SHOW CREATE TABLE t'), $b->rows('SHOW CREATE TABLE t'));
        $hex = implode(', ', array_map(static fn (string $column): string => 'HEX('.Database::name($column).') AS '.Database::name($column), array_keys(Schema::of($a)->tables['t']->columns)));
        $before = $a->rows("SELECT $hex FROM t ORDER BY 1");
        self::assertCount($rows, $before);
        self::assertSame($before, $b->rows("SELECT $hex FROM t ORDER BY 1"));
    }

    public function test_empty_and_missing_values_stay_different(): void
    {
        $this->assert_same_after_copy("CREATE TABLE t (id INT, a VARCHAR(9), b INT, c TEXT, d DATE); INSERT INTO t VALUES (1, '', 0, '', '2024-02-29'), (2, NULL, NULL, NULL, NULL), (3, 'NULL', 7, '0', '1000-01-01')", 3);
    }

    public function test_every_character(): void
    {
        $this->assert_same_after_copy("CREATE TABLE t (id INT, a TEXT); INSERT INTO t VALUES (1, 'O''Neil said \"a\\\\b\\\\n\"'), (2, 'Zoë 李雷 🙂 %_?:x'), (3, CONCAT('a', CHAR(0), CHAR(9), CHAR(10), CHAR(13), CHAR(26), 'z'))", 3);
    }

    public function test_an_old_character_set(): void
    {
        $this->assert_same_after_copy("CREATE TABLE t (id INT, a VARCHAR(20)) CHARACTER SET latin1; INSERT INTO t VALUES (1, 'Müller ß €')", 1);
    }

    public function test_binary_values(): void
    {
        $this->assert_same_after_copy("CREATE TABLE t (id INT, a BLOB, b BINARY(4), c VARBINARY(9), d BIT(10), e POINT, f BIT(64)); INSERT INTO t VALUES (1, x'00FF8027225C0A', x'01', x'', b'1000000001', ST_GeomFromText('POINT(1.5 -2)'), ~0)", 1);
    }

    public function test_numbers_keep_every_digit(): void
    {
        $this->assert_same_after_copy('CREATE TABLE t (id INT, a FLOAT, b DOUBLE, c DECIMAL(30,10), d BIGINT UNSIGNED); INSERT INTO t VALUES (1, 16777215, 0.1, 12345678901234567890.0123456789, 18446744073709551615), (2, 1.2345678, 1e-300, -1, 0)', 2);
        $from = $this->create('CREATE TABLE t (a FLOAT); INSERT INTO t VALUES (16777215), (1.2345678)');
        [$to] = $this->copy($from);
        self::assertSame(Database::source($from)->rows('SELECT a + 0e0 AS a FROM t ORDER BY 1'), Database::source($to)->rows('SELECT a + 0e0 AS a FROM t ORDER BY 1'));
    }

    public function test_times_and_impossible_dates(): void
    {
        $this->assert_same_after_copy("CREATE TABLE t (id INT, a DATE, b DATETIME(6), c TIMESTAMP NULL, d TIME, e YEAR); SET SESSION sql_mode = ''; INSERT INTO t VALUES (1, '0000-00-00', '2024-06-01 12:30:00.123456', '2024-03-31 01:30:00', '-120:00:01', 2024)", 1);
    }

    public function test_json_lists_and_choices(): void
    {
        $this->assert_same_after_copy("CREATE TABLE t (id INT, a JSON, b ENUM('new','it''s'), c SET('x','y')); INSERT INTO t VALUES (1, '{\"mail\": \"zoë@example.org\", \"n\": 1.0, \"path\": \"a\\\\\\\\b\"}', 'it''s', 'x,y')", 1);
    }

    public function test_a_row_with_the_number_zero(): void
    {
        $this->assert_same_after_copy("CREATE TABLE t (id INT AUTO_INCREMENT PRIMARY KEY, a INT); SET SESSION sql_mode = 'NO_AUTO_VALUE_ON_ZERO'; INSERT INTO t VALUES (0, 1), (5, 2)", 2);
    }

    public function test_generated_columns_are_worked_out_again(): void
    {
        $this->assert_same_after_copy('CREATE TABLE t (id INT, a INT, twice INT GENERATED ALWAYS AS (a * 2) STORED, more INT GENERATED ALWAYS AS (a + 1) VIRTUAL); INSERT INTO t (id, a) VALUES (1, 21)', 1);
    }

    public function test_more_rows_than_fit_into_one_insert(): void
    {
        $this->assert_same_after_copy('CREATE TABLE t (id INT PRIMARY KEY, a TEXT); INSERT INTO t SELECT a.n * 100 + b.n * 10 + c.n, REPEAT(\'x\', 3000) FROM '.implode(', ', array_map(static fn (string $name): string => '(SELECT 0 AS n UNION SELECT 1 UNION SELECT 2 UNION SELECT 3 UNION SELECT 4 UNION SELECT 5 UNION SELECT 6 UNION SELECT 7 UNION SELECT 8 UNION SELECT 9) '.$name, ['a', 'b', 'c'])), 1000);
    }

    public function test_tables_that_refer_to_each_other_in_a_circle(): void
    {
        $from = $this->create(<<<'SQL'
            CREATE TABLE people (id INT PRIMARY KEY, team INT, chief INT, FOREIGN KEY (chief) REFERENCES people (id));
            CREATE TABLE teams (id INT PRIMARY KEY, leader INT, FOREIGN KEY (leader) REFERENCES people (id));
            ALTER TABLE people ADD FOREIGN KEY (team) REFERENCES teams (id);
            SET SESSION foreign_key_checks = 0;
            INSERT INTO people VALUES (1, 1, 2), (2, 1, 1); INSERT INTO teams VALUES (1, 2);
            SQL);
        [$to, $counts] = $this->copy($from);

        self::assertSame(['people' => 2, 'teams' => 1], $counts);
        self::assertEquals(Schema::of(Database::source($from)), Schema::of(Database::source($to)));
    }

    public function test_a_database_with_something_in_it_is_left_alone(): void
    {
        $to = $this->create('CREATE TABLE mine (id INT); INSERT INTO mine VALUES (1)');
        $source = Database::source($this->create('CREATE TABLE t (id INT)'));
        try {
            (new Copier($source, Database::target($to)))->copy(Schema::of($source));
            self::fail('It was copied.');
        } catch (Problem $e) {
            self::assertStringContainsString("isn't empty", $e->getMessage());
        }
        self::assertSame(['mine'], array_keys(Schema::of(Database::source($to))->tables));
    }
}
