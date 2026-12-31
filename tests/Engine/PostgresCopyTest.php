<?php

declare(strict_types=1);

namespace Dbsnag\Tests\Engine;

use Dbsnag\Address;
use Dbsnag\Database;
use Dbsnag\Tests\PostgresTestCase;

final class PostgresCopyTest extends PostgresTestCase
{
    private const string PEOPLE = <<<'SQL'
        CREATE SCHEMA shop; CREATE TYPE state AS ENUM ('new', 'paid');
        CREATE TABLE people (id uuid PRIMARY KEY DEFAULT gen_random_uuid(), email varchar(90) NOT NULL, first_name text, birthday date, mails text[], profile jsonb, last_ip inet, is_active boolean, code char(8));
        CREATE UNIQUE INDEX one_email ON people (lower(email));
        CREATE TABLE shop.orders (id int GENERATED ALWAYS AS IDENTITY PRIMARY KEY, person uuid REFERENCES people, state state, note text);
        INSERT INTO people (email, first_name, birthday, mails, profile, last_ip, is_active, code)
            SELECT 'marlene' || i || '@firma.de', 'Marlene', '1980-05-06', ARRAY['zweite' || i || '@firma.de', NULL], jsonb_build_object('phone', '+49 151 2345' || (1000 + i), 'theme', 'dark'), ('93.184.216.' || i)::inet, i % 2 = 0, 'a' FROM generate_series(1, 40) i;
        INSERT INTO shop.orders (person, state, note) SELECT id, 'paid', 'Bitte ' || email || ' anrufen' FROM people;
        SQL;

    public function test_it_makes_a_copy_with_made_up_people(): void
    {
        $from = $this->create(self::PEOPLE);
        $to = $this->create();

        [$code, $out, $err] = $this->withSettings('{"tables": {"shop.orders": {"note": "text"}}}', $from, $to);

        self::assertSame([0, ''], [$code, $err], $out);
        self::assertStringContainsString('  shop.orders: 40 rows', $out);
        self::assertStringNotContainsString('firma.de', $out);
        $target = Database::target($to);
        foreach ($target->rows('SELECT p.*, p.mails[1] AS second, p.profile->>\'phone\' AS phone, o.note, o.state FROM public.people p JOIN shop.orders o ON o.person = p.id') as $i => $row) {
            self::assertMatchesRegularExpression('/@example\.(com|net|org)$/', (string) $row['email']);
            self::assertMatchesRegularExpression('/@example\.(com|net|org)$/', (string) $row['second']);
            self::assertStringContainsString((string) $row['email'], (string) $row['note']);
            self::assertStringStartsWith('10.', (string) $row['last_ip']);
            self::assertStringNotContainsString('+49 151', (string) $row['phone']);
            self::assertNotSame('1980-05-06', $row['birthday']);
            self::assertSame('paid', $row['state']);
        }
        self::assertSame(39, $i ?? null);
        self::assertSame('20', $target->rows('SELECT count(*) AS n FROM public.people WHERE is_active AND code = \'a\'')[0]['n']);
        $target->run("INSERT INTO shop.orders (state) VALUES ('new')");
        self::assertSame('41', $target->rows('SELECT max(id) AS id FROM shop.orders')[0]['id']);
    }

    public function test_a_smaller_copy_made_twice(): void
    {
        $from = $this->create(self::PEOPLE);
        $to = $this->create();
        $settings = '{"tables": {"shop.orders": {"note": "text"}}, "rows": {"people": "is_active AND email LIKE \'marlene1%\'"}}';

        [$code, $out, $err] = $this->withSettings($settings, $from, $to, '--replace');
        self::assertSame([0, ''], [$code, $err], $out);
        self::assertStringContainsString("  people: 5 of 40 rows\n", $out);
        self::assertStringContainsString("  shop.orders: 5 of 40 rows\n", $out);

        self::assertSame(2, $this->withSettings($settings, $from, $to)[0]);
        [$code, $out, $err] = $this->withSettings($settings, $from, $to, '--replace');
        self::assertSame([0, ''], [$code, $err], $out);
        self::assertSame('5', Database::target($to)->rows('SELECT count(*) AS n FROM shop.orders')[0]['n']);
    }

    public function test_it_never_empties_a_database_it_did_not_make(): void
    {
        $from = $this->create(self::PEOPLE);
        foreach (['CREATE TABLE precious (id int)', 'CREATE SCHEMA x; CREATE VIEW x.precious AS SELECT 1 AS id'] as $sql) {
            [$code, , $err] = $this->withSettings('{}', $from, $this->create($sql), '--replace');

            self::assertSame(2, $code);
            self::assertStringContainsString("isn't empty", $err);
        }
        self::assertStringContainsString("isn't empty", $this->withSettings('{}', $from, $from, '--replace')[2]);
    }

    public function test_the_other_kind_of_database_is_refused(): void
    {
        [$code, , $err] = $this->cli('copy', self::url($this->create()), 'mysql://root@localhost/shop');

        self::assertSame(2, $code);
        self::assertStringContainsString('The copy needs the same kind of database', $err);
    }

    public function test_types_nobody_can_judge_are_asked(): void
    {
        [, $out] = $this->cli('scan', self::url($this->create("CREATE TABLE t (id int, home point, car macaddr); INSERT INTO t VALUES (1, '(1,2)', '08:00:2b:01:02:03')")));

        self::assertStringContainsString("t.home: holds values of the type point, which dbsnag can't judge", $out);
        self::assertStringContainsString("t.car: holds values of the type macaddr, which dbsnag can't judge", $out);
    }

    /** @return array{int, string, string} */
    private function withSettings(string $settings, Address $from, Address $to, string ...$more): array
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'dbsnag');
        file_put_contents($file, $settings);
        try {
            return $this->cli('copy', "--settings=$file", ...$more, ...[self::url($from), self::url($to)]);
        } finally {
            unlink($file);
        }
    }
}
