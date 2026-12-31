<?php

declare(strict_types=1);

namespace Dbsnag\Tests\Engine;

use Dbsnag\Address;
use Dbsnag\Copier;
use Dbsnag\Database;
use Dbsnag\Schema;
use Dbsnag\Tests\DatabaseTestCase;

final class MySqlExtrasTest extends DatabaseTestCase
{
    /** @return array{Database, list<string>} the copy, and what was left out */
    private function copy(Address $from): array
    {
        $to = $this->create();
        [$source, $target] = [Database::source($from), Database::target($to)];
        $schema = Schema::of($source);
        (new Copier($source, $target))->copy($schema);
        $leftOut = $target->engine->extras($source, $target, $schema);

        return [Database::target($to), $leftOut];
    }

    public function test_views_that_use_each_other_and_a_function(): void
    {
        [$copy, $leftOut] = $this->copy($this->create(<<<'SQL'
            CREATE TABLE people (id INT, name VARCHAR(20)); INSERT INTO people VALUES (1, 'mia'), (2, 'tom');
            CREATE FUNCTION shout(word VARCHAR(20)) RETURNS VARCHAR(30) DETERMINISTIC RETURN CONCAT(UPPER(word), '!');
            CREATE VIEW z_all AS SELECT id, shout(name) AS loud FROM people;
            CREATE VIEW a_first AS SELECT loud FROM z_all WHERE id = 1;
            SQL));

        self::assertSame([], $leftOut);
        self::assertSame([['loud' => 'MIA!']], $copy->rows('SELECT loud FROM a_first'));
    }

    public function test_a_view_reads_the_copy_and_not_the_source(): void
    {
        $from = $this->create('CREATE TABLE people (id INT); INSERT INTO people VALUES (1); CREATE VIEW everybody AS SELECT id FROM people');
        [$copy] = $this->copy($from);
        Database::target($from)->run('INSERT INTO people VALUES (2)');

        self::assertCount(1, $copy->rows('SELECT id FROM everybody'));
    }

    public function test_a_trigger_works_in_the_copy_but_does_not_fire_while_copying(): void
    {
        [$copy, $leftOut] = $this->copy($this->create(<<<'SQL'
            CREATE TABLE a_log (what VARCHAR(20)); CREATE TABLE people (id INT);
            INSERT INTO people VALUES (1);
            CREATE TRIGGER new_person AFTER INSERT ON people FOR EACH ROW INSERT INTO a_log VALUES ('new');
            SQL));

        self::assertSame([], $leftOut);
        self::assertSame([], $copy->rows('SELECT what FROM a_log'));
        $copy->run('INSERT INTO people VALUES (2)');
        self::assertCount(1, $copy->rows('SELECT what FROM a_log'));
    }

    public function test_a_procedure_keeps_the_settings_it_was_made_with(): void
    {
        [$copy, $leftOut] = $this->copy($this->create(<<<'SQL'
            CREATE TABLE people (id INT, name VARCHAR(20));
            SET SESSION sql_mode = 'ANSI_QUOTES,PIPES_AS_CONCAT';
            CREATE PROCEDURE add_person(IN word VARCHAR(20)) INSERT INTO "people" VALUES (1, word || '!');
            SQL));

        self::assertSame([], $leftOut);
        $copy->run("CALL add_person('mia')");
        self::assertSame([['name' => 'mia!']], $copy->rows('SELECT name FROM people'));
    }

    public function test_what_names_the_source_database_is_left_out(): void
    {
        $from = $this->create('CREATE TABLE people (id INT)');
        Database::target($from)->run("CREATE PROCEDURE clear_all() DELETE FROM $from->database.people");
        Database::target($from)->run("CREATE TRIGGER t BEFORE INSERT ON people FOR EACH ROW SET NEW.id = (SELECT COUNT(*) FROM `$from->database` . people)");
        [$copy, $leftOut] = $this->copy($from);

        self::assertCount(2, $leftOut);
        self::assertStringContainsString('procedure clear_all: it names the source database', $leftOut[0]);
        self::assertSame([], $copy->rows('SELECT 1 FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE()'));
    }

    public function test_a_trigger_does_not_hide_a_left_out_function_of_the_same_name(): void
    {
        $from = $this->create('CREATE TABLE people (id INT); CREATE TRIGGER x BEFORE INSERT ON people FOR EACH ROW SET NEW.id = 1');
        Database::target($from)->run("CREATE FUNCTION x() RETURNS INT READS SQL DATA RETURN (SELECT COUNT(*) FROM $from->database.people)");

        self::assertCount(1, $this->copy($from)[1]);
    }

    public function test_events_and_broken_views_are_reported(): void
    {
        [, $leftOut] = $this->copy($this->create(<<<'SQL'
            CREATE TABLE people (id INT); CREATE TABLE old (id INT); CREATE VIEW broken AS SELECT id FROM old; DROP TABLE old;
            CREATE EVENT nightly ON SCHEDULE EVERY 1 DAY DO DELETE FROM people;
            SQL));

        self::assertCount(2, $leftOut);
        self::assertStringContainsString('event nightly', $leftOut[0]);
        self::assertStringContainsString('view broken', $leftOut[1]);
    }
}
