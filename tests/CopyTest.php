<?php

declare(strict_types=1);

namespace Dbsnag\Tests;

use Dbsnag\Database;
use Dbsnag\Mark;

final class CopyTest extends DatabaseTestCase
{
    protected function tearDown(): void
    {
        putenv('DBSNAG_FROM');
        putenv('DBSNAG_TO');
        parent::tearDown();
    }

    public function test_it_makes_a_copy_with_made_up_people(): void
    {
        $from = $this->create("CREATE TABLE people (id INT PRIMARY KEY, email VARCHAR(90)); CREATE VIEW mails AS SELECT email FROM people;
            INSERT INTO people VALUES (1, 'marlene@firma.de'), (2, 'tobias@firma.de')");
        $to = $this->create();

        [$code, $out, $err] = $this->cli('copy', self::url($from), self::url($to));

        self::assertSame([0, ''], [$code, $err]);
        self::assertStringContainsString('email  email  sure', $out);
        self::assertStringContainsString('  people: 2 rows', $out);
        self::assertStringContainsString('None of the 2 real values that were replaced is in the copy.', $out);
        self::assertStringNotContainsString('firma.de', $out);
        self::assertStringNotContainsString('@example.', $out);
        $copied = array_column(Database::target($to)->rows('SELECT email FROM mails'), 'email');
        self::assertCount(2, preg_grep('/@example\.(com|net|org)$/', $copied) ?: []);
        self::assertSame(['marlene@firma.de', 'tobias@firma.de'], array_column(Database::source($from)->rows('SELECT email FROM people ORDER BY id'), 'email'));
    }

    public function test_every_copy_is_made_up_anew(): void
    {
        putenv('DBSNAG_FROM='.self::url($this->create("CREATE TABLE people (email VARCHAR(90)); INSERT INTO people VALUES ('marlene@firma.de')")));
        $made = [];
        foreach ([1, 2] as $i) {
            $to = $this->create();
            putenv('DBSNAG_TO='.self::url($to));
            self::assertSame(0, $this->cli('copy')[0]);
            $made[] = Database::target($to)->rows('SELECT email FROM people')[0]['email'];
        }

        self::assertNotSame($made[0], $made[1]);
    }

    public function test_it_writes_only_into_an_empty_database(): void
    {
        $from = $this->create("CREATE TABLE people (email VARCHAR(90)); INSERT INTO people VALUES ('marlene@firma.de')");

        foreach ([$from, $this->create('CREATE TABLE precious (id INT)')] as $to) {
            [$code, $out, $err] = $this->cli('copy', self::url($from), self::url($to));

            self::assertSame([2, ''], [$code, $out]);
            self::assertStringContainsString("isn't empty", $err);
        }
        self::assertSame('marlene@firma.de', Database::source($from)->rows('SELECT email FROM people')[0]['email']);
    }

    public function test_it_copies_nothing_before_every_question_is_answered(): void
    {
        $from = $this->create("CREATE TABLE people (id INT PRIMARY KEY, poblacion VARCHAR(90)); INSERT INTO people VALUES (1, 'Qovstad')");
        $to = $this->create();

        [$code, $out, $err] = $this->cli('copy', self::url($from), self::url($to));

        self::assertSame(2, $code);
        self::assertStringContainsString('people.poblacion: nothing recognised', $out);
        self::assertStringContainsString('Nothing was copied, because 1 of these places may hold personal data.', $err);
        self::assertSame([], Database::target($to)->rows('SHOW TABLES'));

        $file = (string) tempnam(sys_get_temp_dir(), 'dbsnag');
        file_put_contents($file, '{"tables": {"people": {"poblacion": "city"}}}');
        try {
            self::assertSame(0, $this->cli('copy', "--settings=$file", self::url($from), self::url($to))[0]);
        } finally {
            unlink($file);
        }
        self::assertNotSame('Qovstad', Database::target($to)->rows('SELECT poblacion FROM people')[0]['poblacion']);
    }

    public function test_a_smaller_copy(): void
    {
        $from = $this->create("CREATE TABLE people (id INT PRIMARY KEY, email VARCHAR(90)); CREATE TABLE orders (id INT PRIMARY KEY, person INT, FOREIGN KEY (person) REFERENCES people(id));
            INSERT INTO people VALUES (1, 'marlene@firma.de'), (2, 'tobias@firma.de'), (3, 'greta@firma.de'); INSERT INTO orders VALUES (1, 1), (2, 2), (3, 2)");
        $to = $this->create();
        $file = (string) tempnam(sys_get_temp_dir(), 'dbsnag');
        file_put_contents($file, '{"rows": {"people": "id = 2"}}');
        try {
            [$code, $out, $err] = $this->cli('copy', "--settings=$file", self::url($from), self::url($to));
        } finally {
            unlink($file);
        }

        self::assertSame([0, ''], [$code, $err]);
        self::assertStringContainsString("  orders: 2 of 3 rows\n  people: 1 of 3 rows\n", $out);
        self::assertSame(['2', '3'], array_column(Database::target($to)->rows('SELECT id FROM orders ORDER BY id'), 'id'));
    }

    public function test_a_smaller_copy_waits_until_links_without_a_foreign_key_are_confirmed(): void
    {
        $from = $this->create('CREATE TABLE people (id INT PRIMARY KEY); CREATE TABLE orders (id INT PRIMARY KEY, person_id INT, people_id INT); INSERT INTO people VALUES (1), (2); INSERT INTO orders VALUES (1, 0, 1), (2, 0, 2), (3, 0, 0)');
        $to = $this->create();
        $file = (string) tempnam(sys_get_temp_dir(), 'dbsnag');
        try {
            file_put_contents($file, '{"rows": {"people": "id = 2"}}');
            [$code, $out, $err] = $this->cli('copy', "--settings=$file", self::url($from), self::url($to));
            self::assertSame(2, $code);
            self::assertStringContainsString("write \"no\":\n  orders.people_id -> people.id\n", $out);
            self::assertStringContainsString('Nothing was copied', $err);

            $this->cli('scan', "--settings=$file", '--save', self::url($from));
            file_put_contents($file, str_replace('? ', '', (string) file_get_contents($file)));
            self::assertSame(0, $this->cli('copy', "--settings=$file", self::url($from), self::url($to))[0]);
        } finally {
            unlink($file);
        }

        self::assertSame(['2'], array_column(Database::target($to)->rows('SELECT id FROM orders ORDER BY id'), 'id'));
    }

    public function test_it_fails_when_a_real_value_is_left(): void
    {
        $from = $this->create("CREATE TABLE people (id INT PRIMARY KEY, email VARCHAR(90)); CREATE TABLE log (id INT PRIMARY KEY, zz VARCHAR(90), extra JSON, remark VARCHAR(90));
            INSERT INTO people VALUES (1, 'marlene@firma.de'), (2, 'tobias@firma.de'); INSERT INTO log VALUES (1, 'sent marlene@firma.de', '{\"zz\": \"marlene@firma.de\"}', 'Qov'), (2, 'nothing', NULL, 'Ülk')");
        $file = (string) tempnam(sys_get_temp_dir(), 'dbsnag');
        file_put_contents($file, '{"tables": {"log": {"zz": "keep", "extra": "keep", "remark": "text"}}}');
        try {
            [$code, $out, $err] = $this->cli('copy', "--settings=$file", "--report=$file.html", self::url($from), self::url($this->create()));
            $report = (string) file_get_contents("$file.html");
        } finally {
            unlink($file);
            @unlink("$file.html");
        }

        self::assertSame([1, ''], [$code, $err]);
        self::assertStringContainsString('This copy still holds personal data.', $report);
        self::assertStringNotContainsString('firma', $report);
        self::assertStringContainsString("  log.extra: 1 real value\n  log.zz: 1 real value\nThis copy still holds personal data. Don't pass it on.\n  log.remark: searched as a text, as you said, but nothing was found.", $out);
        self::assertStringNotContainsString('firma', $out);
    }

    public function test_a_report_that_can_not_be_written_is_noticed_before_the_work(): void
    {
        $from = self::url($this->create('CREATE TABLE things (id INT)'));
        $to = $this->create();

        self::assertSame([2, '', "I can't write the file /nowhere/report.html.\n"], $this->cli('copy', '--report=/nowhere/report.html', $from, self::url($to)));
        self::assertSame([], Database::target($to)->rows('SHOW TABLES'));
    }

    public function test_a_real_value_may_stay_for_a_reason(): void
    {
        $from = $this->create("CREATE TABLE people (id INT PRIMARY KEY, email VARCHAR(90)); CREATE TABLE shop (contact VARCHAR(90)); INSERT INTO people VALUES (1, 'marlene@firma.de'); INSERT INTO shop VALUES ('marlene@firma.de')");
        $file = (string) tempnam(sys_get_temp_dir(), 'dbsnag');
        file_put_contents($file, '{"tables": {"shop": {"contact": "keep"}}, "allowed": {"shop.contact": "it is on our website", "shop.other": "unused"}}');
        try {
            [$code, $out] = $this->cli('copy', "--settings=$file", self::url($from), self::url($this->create()));
        } finally {
            unlink($file);
        }

        self::assertSame(0, $code);
        self::assertStringContainsString("  shop.contact: real values may stay here, because it is on our website\nNone of the 1 real values that were replaced is anywhere else in the copy.", $out);
        self::assertStringNotContainsString('unused', $out);
    }

    public function test_a_marked_copy_can_be_made_anew(): void
    {
        $from = $this->create("CREATE TABLE people (id INT PRIMARY KEY, email VARCHAR(90)); CREATE TABLE orders (id INT PRIMARY KEY, person INT, FOREIGN KEY (person) REFERENCES people (id));
            CREATE VIEW mails AS SELECT email FROM people; CREATE FUNCTION one() RETURNS INT DETERMINISTIC RETURN 1; INSERT INTO people VALUES (1, 'marlene@firma.de'); INSERT INTO orders VALUES (1, 1)");
        $to = $this->create();
        $mails = [];
        foreach ([1, 2] as $i) {
            self::assertSame([0, ''], [$this->cli('copy', '--replace', self::url($from), self::url($to))[0], $this->cli('copy', self::url($from), self::url($to))[1]]);
            $mails[] = Database::target($to)->rows('SELECT email FROM mails')[0]['email'];
            Database::target($to)->run('CREATE TABLE of_mine (id INT)');
        }

        self::assertNotSame($mails[0], $mails[1]);
        self::assertSame(['1'], array_column(Database::target($to)->rows('SELECT COUNT(*) AS n FROM orders'), 'n'));
        self::assertStringNotContainsString(Mark::TABLE, $this->cli('scan', self::url($to))[1], 'The mark is no table of the application.');
        self::assertSame([2, '', "Both addresses lead to the same database.\n"], $this->cli('copy', '--replace', self::url($to), self::url($to)));
        self::assertCount(5, Database::target($to)->rows('SHOW TABLES'));
    }

    public function test_only_a_marked_copy_is_ever_emptied(): void
    {
        $from = $this->create("CREATE TABLE people (id INT PRIMARY KEY, zz VARCHAR(90)); INSERT INTO people VALUES (1, 'Qovundri')");
        $live = $this->create('CREATE TABLE precious (id INT)');
        self::assertStringContainsString("isn't empty", $this->cli('copy', '--replace', self::url($from), self::url($live))[2]);
        self::assertCount(1, Database::target($live)->rows('SHOW TABLES'));

        // An open question leaves the old copy as it is.
        $old = $this->create('CREATE TABLE '.Mark::TABLE.' (token CHAR(32)); CREATE TABLE people (id INT)');
        self::assertSame(2, $this->cli('copy', '--replace', self::url($from), self::url($old))[0]);
        self::assertCount(2, Database::target($old)->rows('SHOW TABLES'));
    }

    public function test_it_needs_both_addresses(): void
    {
        $from = self::url($this->create());

        self::assertStringContainsString('set DBSNAG_TO', $this->cli('copy', $from)[2]);
        self::assertStringContainsString('two addresses', $this->cli('copy', $from, $from, $from)[2]);
    }
}
