<?php

declare(strict_types=1);

namespace Dbsnag\Tests;

use Dbsnag\Address;
use Dbsnag\Database;
use Dbsnag\Problem;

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

    public function test_an_error_never_shows_a_value(): void
    {
        $address = $this->create("CREATE TABLE people (mail VARCHAR(50) UNIQUE, born DATE); INSERT INTO people (mail) VALUES ('mia@example.org')");
        $target = Database::target($address);
        $target->run("SET SESSION sql_mode = 'STRICT_ALL_TABLES'");
        foreach (["INSERT INTO people (mail) VALUES ('mia@example.org')", "INSERT INTO people (born) VALUES ('mia@example.org')"] as $sql) {
            try {
                $target->run($sql);
                self::fail("$sql went through.");
            } catch (Problem $e) {
                self::assertStringNotContainsString('mia@', $e->getMessage());
                self::assertStringContainsString('(value hidden)', $e->getMessage());
            }
        }
    }
}
