<?php

declare(strict_types=1);

namespace Dbsnag\Tests\Find;

use Dbsnag\Database;
use Dbsnag\Find\Finder;
use Dbsnag\Find\Finding;
use Dbsnag\Find\Question;
use Dbsnag\Find\Scan;
use Dbsnag\Schema;
use Dbsnag\Tests\DatabaseTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class FinderTest extends DatabaseTestCase
{
    public function test_name_and_content_together_are_sure(): void
    {
        self::assertSame(['people.mail: email (sure)', 'people.vorname: first name (sure)', 'people.born_on: birthday (likely)'], $this->find(
            "CREATE TABLE people (id INT, mail VARCHAR(90), vorname VARCHAR(90), born_on DATE);
            INSERT INTO people VALUES (1, 'a@example.org', 'Anna', '1980-01-02'), (2, 'b@example.org', 'Xaviera', NULL)"
        ));
    }

    public function test_content_is_enough(): void
    {
        self::assertSame(['t.a: email (sure)', 't.b: full name (likely)', 't.c: bank account (sure)'], $this->find(
            "CREATE TABLE t (a VARCHAR(90), b VARCHAR(90), c VARBINARY(90), d VARCHAR(90));
            INSERT INTO t VALUES ('a@example.org', 'Anna Falkenrath', 'DE89370400440532013000', 'red'), ('b@example.org', 'Tobias Okonjo', NULL, 'Max'), ('c@example.org', 'Greta Achterberg', NULL, 'blue')"
        ));
    }

    public function test_streets_are_known_by_their_content(): void
    {
        self::assertSame(['t.line1: street (likely)', 't.note: street (likely, inside)'], $this->find(
            "CREATE TABLE t (line1 VARCHAR(90), note TEXT); INSERT INTO t VALUES ('Lindenweg 3', NULL), ('4 Mill Lane', 'bring it to Lindenweg 3 please'), ('Via Garibaldi 7', NULL)"
        ));
    }

    public function test_companies_with_a_persons_name_are_no_people(): void
    {
        self::assertSame([], $this->find(
            "CREATE TABLE t (maker VARCHAR(90)); INSERT INTO t VALUES ('Anna Berg GmbH'), ('Martin Weber & Söhne'), ('Thomas Walker Ltd'), ('Lampen AG')"
        ));
    }

    public function test_unusual_values_beside_usual_ones_are_of_the_same_kind(): void
    {
        self::assertSame(['t.a: phone (likely)', 't.b: first name (likely)', 't.c: last name (likely)'], $this->find(
            "CREATE TABLE t (a VARCHAR(40), b VARCHAR(40), c VARCHAR(40)); INSERT INTO t VALUES ('3770240063', 'Anna', 'Fogazzaro'), ('+39 377 0240063', 'Greta', 'Weber'), ('377024', 'Tobias', 'Pasolini')"
        ));
    }

    public function test_everyday_words_are_no_last_names(): void
    {
        self::assertSame([], $this->find("CREATE TABLE t (color VARCHAR(20), season VARCHAR(20)); INSERT INTO t VALUES ('Black', 'Winter'), ('White', 'Summer'), ('Green', 'Herbst'), ('Red', 'Spring'), ('Blue', 'Winter')"));
    }

    public function test_rare_data_inside_texts(): void
    {
        $scan = $this->scan("CREATE TABLE t (note TEXT); INSERT INTO t VALUES ('nothing'), ('write to a@example.org or call +49 151 23456789'), ('Marlene Falkenrath rang'), ('for Tobias Okonjo'), ('b@example.org')");

        self::assertSame(['t.note: email (sure, inside)', 't.note: phone (likely, inside)', 't.note: full name (likely, inside)'], self::lines($scan));
        self::assertSame('2 of 5 values contain it', $scan->findings[0]->reason);
    }

    public function test_fields_of_json(): void
    {
        self::assertSame([
            'e.data [client.name]: full name (likely)', 'e.data [client.phones.*]: phone (sure)', 'e.data [seen.{key}]: email (sure)', 'e.old [ip]: IP address (sure)',
        ], $this->find(
            <<<'SQL'
            CREATE TABLE e (data JSON, old TEXT);
            INSERT INTO e VALUES ('{"client": {"name": "Zoltana", "phones": ["+49 151 23456789"]}, "product": {"name": "Lamp"}, "seen": {"a@example.org": true}}', '{"ip": "203.0.113.7", "n": 3}')
            SQL
        ));
    }

    public function test_doubtful_ones_are_only_possible(): void
    {
        self::assertSame(['shops.email: email (possible)', 'shops.mail: email (possible)', 'shops.app_version: IP address (possible)'], $this->find(
            "CREATE TABLE shops (email VARCHAR(90), mail VARCHAR(90), app_version VARCHAR(90)); INSERT INTO shops VALUES ('info@example.org', 'weekly', '10.2.3.4')"
        ));
    }

    public function test_an_empty_table_is_judged_by_its_names(): void
    {
        self::assertSame(['users.name: full name (likely)', 'users.phone: phone (likely)'], $this->find('CREATE TABLE users (id INT, name VARCHAR(90), phone BIGINT)'));
    }

    public function test_only_a_part_of_a_large_table_is_read(): void
    {
        $sql = "INSERT INTO t WITH RECURSIVE n AS (SELECT 1 AS i UNION ALL SELECT i + 1 FROM n WHERE i < 900) SELECT i, IF(i > 450, CONCAT('u', i, '@example.org'), '-') FROM n";
        $scan = $this->scan("CREATE TABLE t (id INT PRIMARY KEY, x VARCHAR(90)); $sql", 90);

        self::assertSame(900, $scan->rows['t']['all']);
        self::assertGreaterThan(45, $scan->rows['t']['read']);
        self::assertLessThan(180, $scan->rows['t']['read']);
        // The second half of the table has the addresses, so reading the first rows only would miss them.
        self::assertCount(1, $scan->findings);
        self::assertSame(90, $this->scan("CREATE TABLE t (id INT, x VARCHAR(90)); $sql", 90)->rows['t']['read']);
    }

    public function test_many_different_keys_stay_within_bounds(): void
    {
        $data = json_encode(array_combine(array_map(static fn (int $i): string => "k$i", range(1, 2000)), array_map(static fn (int $i): string => "u$i@example.org", range(1, 2000))));

        self::assertLessThanOrEqual(501, count($this->scan("CREATE TABLE t (x JSON); INSERT INTO t VALUES ('$data')")->findings));
    }

    /** @return iterable<string, array{string, string, string|null}> type of a column, its value in row n as SQL, what is asked */
    public static function columns(): iterable
    {
        yield 'short texts' => ['zz VARCHAR(40)', "CONCAT('Qov Ülk', n)", 'nothing recognised, such as "Xxx Xxx9"'];
        yield 'dates' => ['zz DATE', "'1950-03-16' + INTERVAL n DAY", 'dates that could be birthdays'];
        yield 'dates of something that happens' => ['shipped_on DATE', "'1950-03-16' + INTERVAL n DAY", null];
        yield 'dates still to come' => ['zz DATE', 'CURRENT_DATE + INTERVAL n DAY', null];
        yield 'times' => ['zz DATETIME', "'2020-03-16 10:11:12' + INTERVAL n DAY", null];
        yield 'dates in a column for times' => ['zz DATETIME', "'1950-03-16' + INTERVAL n DAY", 'dates that could be birthdays'];
        yield 'long numbers' => ['zz BIGINT', '7712340000 + n', 'long numbers'];
        yield 'small numbers' => ['zz INT', 'n * 3', null];
        yield 'amounts' => ['zz DECIMAL(12,2)', '100000 + n', null];
        yield 'files' => ['zz BLOB', "X'FFD8FF'", 'files or other data that can\'t be searched'];
        yield 'places on a map' => ['zz POINT', 'POINT(n, n)', 'holds values of the type point, which dbsnag can\'t judge'];
        yield 'a choice from a list' => ['zz VARCHAR(40)', "IF(n % 2 = 0, 'Open', 'Closed')", null];
        yield 'IDs made by a computer' => ['zz CHAR(36)', 'UUID()', null];
        yield 'article numbers' => ['sku VARCHAR(40)', "CONCAT('QX-', n)", null];
        yield 'long texts' => ['zz TEXT', "CONCAT('the box is blue and the lid is green, number ', n)", null];
        yield 'long texts with names in some of them' => ['zz TEXT', "CONCAT('the box is blue and the lid is green', IF(n < 9, ', said Marlene Falkenrath', ''))", 'longer texts with full name in them, where an unusual spelling can go unnoticed'];
        yield 'empty' => ['zz VARCHAR(40)', "''", null];
        yield 'replaced anyway' => ['city VARCHAR(40)', "CONCAT('Qov Ülk', n)", null];
        yield 'worked out from others' => ['zz VARCHAR(40) AS (CONCAT(\'Qov Ülk\', id)) STORED', '', null];
        yield 'values that contradict the name' => ['birth_remark VARCHAR(40)', "CONCAT('Qov Ülk', n)", 'may be birthday: the name says so, but the values don\'t look like it, such as "Xxx Xxx9"'];
        yield 'fields of JSON' => ['zz JSON', "JSON_OBJECT('a', n, 'b', CONCAT('Qov', n))", '[b] nothing recognised, such as "Xxx9"'];
        yield 'names in some of the values' => ['zz VARCHAR(40)', "IF(n < 9, 'Marlene Falkenrath', CONCAT('Qov Ülk', n))", 'full name in some of the values, the others are unclear, such as "Xxxxxxx Xxxxxxxxxx"'];
    }

    #[DataProvider('columns')]
    public function test_it_asks_about_what_it_can_not_judge(string $column, string $value, ?string $question): void
    {
        $name = strtok($column, ' ');
        $scan = $this->scan('CREATE TABLE n (n INT PRIMARY KEY); INSERT INTO n VALUES '.implode(', ', array_map(static fn (int $n): string => "($n)", range(1, 60)))."; CREATE TABLE t (id INT PRIMARY KEY, $column);"
            .($value === '' ? 'INSERT INTO t (id) SELECT n FROM n' : "INSERT INTO t (id, $name) SELECT n, $value FROM n"));

        self::assertSame($question === null ? [] : [$question], self::questions($scan));
    }

    public function test_a_column_that_points_to_another_table_is_asked_there(): void
    {
        self::assertSame(['a.id: nothing recognised, such as "Xxx"'], self::questions($this->scan(
            "CREATE TABLE a (id VARCHAR(20) PRIMARY KEY); CREATE TABLE b (a VARCHAR(20), FOREIGN KEY (a) REFERENCES a(id)); INSERT INTO a VALUES ('Qov'), ('Ülk'); INSERT INTO b VALUES ('Qov'), ('Ülk')"
        ), true));
    }

    public function test_empty_columns_are_asked_when_there_are_rows_it_did_not_see(): void
    {
        self::assertSame(['empty in all rows looked at'], self::questions($this->scan("CREATE TABLE t (zz VARCHAR(20)); INSERT INTO t VALUES (''), (''), ('')", 2)));
    }

    /** @return list<string> */
    private function find(string $sql): array
    {
        return self::lines($this->scan($sql));
    }

    private function scan(string $sql, int $rows = 10_000): Scan
    {
        $database = Database::source($this->create($sql));

        return (new Finder($database, $rows))->scan(Schema::of($database));
    }

    /** @return list<string> */
    private static function lines(Scan $scan): array
    {
        return array_map(static fn (Finding $f): string => "$f->table.$f->column".($f->path === null ? '' : " [$f->path]").": {$f->kind->value} ({$f->certainty->value}".($f->inside ? ', inside)' : ')'), $scan->findings);
    }

    /** @return list<string> */
    private static function questions(Scan $scan, bool $isLong = false): array
    {
        return array_map(static fn (Question $question): string => ($isLong ? "$question->table.$question->column: " : '').($question->path === null ? '' : "[$question->path] ").$question->reason, $scan->questions);
    }
}
