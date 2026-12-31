<?php

declare(strict_types=1);

namespace Dbsnag\Tests;

use Dbsnag\Database;
use Dbsnag\Schema;

final class SchemaTest extends DatabaseTestCase
{
    public function test_it_reads_tables_keys_and_relations(): void
    {
        $schema = Schema::of(Database::source($this->create(<<<'SQL'
            CREATE TABLE regions (country CHAR(2), code VARCHAR(5), PRIMARY KEY (country, code));
            CREATE TABLE people (
                id INT PRIMARY KEY, mail VARCHAR(120) NOT NULL COMMENT 'login', invited_by INT, country CHAR(2), region VARCHAR(5),
                mail_length INT GENERATED ALWAYS AS (CHAR_LENGTH(mail)) STORED,
                UNIQUE KEY one_mail (mail), KEY just_an_index (region),
                CONSTRAINT inviter FOREIGN KEY (invited_by) REFERENCES people (id),
                CONSTRAINT place FOREIGN KEY (country, region) REFERENCES regions (country, code)
            );
            CREATE TABLE `odd ``name` (`a b` TEXT);
            CREATE VIEW mails AS SELECT mail FROM people;
            SQL)));

        self::assertSame(['odd `name', 'people', 'regions'], array_keys($schema->tables));
        self::assertSame(['mails'], $schema->views);
        $people = $schema->tables['people'];
        self::assertSame(['id', 'mail', 'invited_by', 'country', 'region', 'mail_length'], array_keys($people->columns));
        self::assertSame(['id'], $people->primaryKey);
        self::assertSame(['one_mail' => ['mail']], $people->uniqueKeys);
        $mail = $people->columns['mail'];
        self::assertSame(['varchar', 120, false, false, 'login'], [$mail->type, $mail->length, $mail->nullable, $mail->generated, $mail->comment]);
        self::assertTrue($people->columns['mail_length']->generated);
        self::assertCount(2, $people->foreignKeys);
        [$inviter, $place] = $people->foreignKeys;
        self::assertSame(['inviter', ['invited_by'], 'people', ['id']], [$inviter->name, $inviter->columns, $inviter->otherTable, $inviter->otherColumns]);
        self::assertSame(['place', ['country', 'region'], 'regions', ['country', 'code']], [$place->name, $place->columns, $place->otherTable, $place->otherColumns]);
        self::assertSame(['country', 'code'], $schema->tables['regions']->primaryKey);
        self::assertSame([], $schema->tables['odd `name']->primaryKey);
    }

    public function test_a_key_over_an_expression_is_not_taken_for_a_key_over_the_rest(): void
    {
        if ($this->is_mariadb()) {
            $this->expectNotToPerformAssertions(); // MariaDB has no such keys

            return;
        }
        $schema = Schema::of(Database::source($this->create('CREATE TABLE t (a INT, b VARCHAR(20), c INT, UNIQUE KEY mixed (a, (LOWER(b))), UNIQUE KEY plain (a, c))')));

        self::assertSame(['plain' => ['a', 'c']], $schema->tables['t']->uniqueKeys);
    }

    public function test_a_table_that_keeps_its_old_rows(): void
    {
        $versioned = $this->is_mariadb() ? ' WITH SYSTEM VERSIONING' : '';

        self::assertSame(['t'], array_keys(Schema::of(Database::source($this->create("CREATE TABLE t (a INT)$versioned")))->tables));
    }

    public function test_an_empty_database(): void
    {
        self::assertSame([], Schema::of(Database::source($this->create()))->tables);
    }
}
