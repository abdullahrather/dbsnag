<?php

declare(strict_types=1);

namespace Dbsnag\Tests;

use Dbsnag\Address;
use Dbsnag\Database;
use Dbsnag\Problem;
use PHPUnit\Framework\Attributes\DataProvider;

final class DatabaseTest extends DatabaseTestCase
{
    public function test_the_source_refuses_every_write(): void
    {
        $address = $this->create('CREATE TABLE people (id INT); INSERT INTO people VALUES (1)');
        foreach (['DELETE FROM people', 'INSERT INTO people VALUES (2)', 'DROP TABLE people', 'CREATE TABLE more (id INT)'] as $write) {
            try {
                Database::source($address)->run($write);
                self::fail("$write went through.");
            } catch (Problem $e) {
                self::assertStringContainsString('READ ONLY', $e->getMessage());
            }
        }
        self::assertSame([['id' => '1']], Database::source($address)->rows('SELECT id FROM people'));
    }

    public function test_the_source_shows_one_moment(): void
    {
        $address = $this->create('CREATE TABLE people (id INT) ENGINE=InnoDB; INSERT INTO people VALUES (1)');
        $source = Database::source($address);
        Database::target($address)->run('INSERT INTO people VALUES (2)');

        self::assertCount(1, $source->rows('SELECT id FROM people'));
    }

    public function test_values_are_passed_safely(): void
    {
        $address = $this->create("CREATE TABLE people (name VARCHAR(50)); INSERT INTO people VALUES ('O''Neil \\\\ \"x\"')");

        self::assertCount(1, Database::source($address)->rows('SELECT name FROM people WHERE name = ?', ['O\'Neil \\ "x"']));
    }

    public function test_a_failed_connection_says_why_without_the_password(): void
    {
        $address = $this->create();
        $this->expectException(Problem::class);
        $this->expectExceptionMessageMatches('/^(?!.*topsecret).*Access denied/');

        Database::source(new Address($address->host, $address->port, $address->database, 'nobody', 'topsecret'));
    }

    #[DataProvider('failing')]
    public function test_an_error_never_shows_a_value(string $sql, string $still): void
    {
        $address = $this->create("CREATE TABLE people (mail VARCHAR(50), born DATE, UNIQUE KEY one_mail (mail)); INSERT INTO people (mail) VALUES ('mia@example.org')");
        $target = Database::target($address);
        $target->run("SET SESSION sql_mode = 'STRICT_ALL_TABLES'");
        try {
            $target->run($sql);
            self::fail('It went through.');
        } catch (Problem $e) {
            self::assertStringNotContainsString('mia', $e->getMessage());
            self::assertStringContainsString('(value hidden)', $e->getMessage());
            self::assertStringContainsString($still, $e->getMessage());
        }
    }

    /** @return iterable<string, array{string, string}> */
    public static function failing(): iterable
    {
        yield 'twice the same' => ["INSERT INTO people (mail) VALUES ('mia@example.org')", 'one_mail'];
        yield 'wrong date' => ["INSERT INTO people (born) VALUES ('mia@example.org')", 'born'];
        yield 'text in the middle of the value' => ["INSERT INTO people (born) VALUES ('mia'' for ''mia@example.org')", 'Incorrect date value'];
        yield 'no column named' => ['UPDATE people SET born = NULL WHERE mail = 0 AND mail + 0 = 1 OR CAST(mail AS SIGNED) = 1', 'Truncated incorrect'];
        yield 'mistake in the statement' => ["INSERT INTO people (mail) VALUES ('mia@example.org' 'x' oops", 'syntax'];
    }

    public function test_a_missing_table_is_named(): void
    {
        $this->expectException(Problem::class);
        $this->expectExceptionMessage('nowhere');

        Database::source($this->create())->rows('SELECT 1 FROM nowhere');
    }

    public function test_a_large_table_does_not_have_to_fit_into_memory(): void
    {
        $address = $this->create('CREATE TABLE files (id INT AUTO_INCREMENT PRIMARY KEY, body MEDIUMTEXT)');
        $target = Database::target($address);
        for ($i = 0; $i < 100; $i++) {
            $target->run("INSERT INTO files (body) VALUES (REPEAT('x', 200000))");
        }
        $before = memory_get_usage();
        memory_reset_peak_usage();

        $count = 0;
        foreach (Database::source($address)->each('SELECT body FROM files') as $row) {
            $count += strlen((string) $row['body']) === 200_000 ? 1 : 0;
        }

        self::assertSame(100, $count);
        self::assertLessThan(3_000_000, memory_get_peak_usage() - $before, 'All rows together have 20 million bytes.');
    }
}
