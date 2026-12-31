<?php

declare(strict_types=1);

namespace Dbsnag\Tests;

use Dbsnag\Address;
use Dbsnag\Cli;

final class ScanTest extends DatabaseTestCase
{
    protected function tearDown(): void
    {
        putenv('DBSNAG_FROM');
        parent::tearDown();
    }

    public function test_it_says_where_personal_data_is_and_shows_none(): void
    {
        $address = $this->create("CREATE TABLE people (id INT PRIMARY KEY, email VARCHAR(90), note TEXT); CREATE TABLE things (id INT, size INT);
            INSERT INTO people VALUES (1, 'marlene@example.org', 'call +49 151 23456789'), (2, 'b@example.org', NULL); INSERT INTO things VALUES (1, 1)");

        [$code, $out, $err] = $this->scan(self::url($address));

        self::assertSame([0, ''], [$code, $err]);
        self::assertSame(<<<'TEXT'
            people
              email  email           sure    100 % of the values look like it
              note   phone in texts  likely  1 of 1 values contain it

            Personal data in 2 places of 2 tables, 0 more to look at.

            TEXT, $out);
    }

    public function test_the_address_can_come_from_the_environment(): void
    {
        putenv('DBSNAG_FROM='.self::url($this->create('CREATE TABLE things (id INT)')));

        self::assertSame([0, "No personal data found in 1 table.\n", ''], $this->scan());
    }

    public function test_it_says_when_only_a_part_was_read(): void
    {
        $address = $this->create("CREATE TABLE t (a VARCHAR(9)); INSERT INTO t VALUES ('a'), ('b'), ('c')");

        self::assertStringContainsString('Of t, 2 of 3 rows were looked at.', $this->scan('--rows=2', self::url($address))[1]);
        self::assertStringNotContainsString('rows were looked at', $this->scan('--rows=0', self::url($address))[1]);
    }

    public function test_names_in_the_database_can_not_steer_the_terminal(): void
    {
        $address = $this->create("CREATE TABLE `a\x1b[2J` (email VARCHAR(9))");

        self::assertStringNotContainsString("\x1b", $this->scan(self::url($address))[1]);
    }

    public function test_mistakes_are_explained_without_repeating_a_password(): void
    {
        foreach ([[], ['--what'], ['mysql://root:geheim@localhost/a', 'mysql://root:geheim@localhost/b'], ['geheim']] as $arguments) {
            [$code, $out, $err] = $this->scan(...$arguments);

            self::assertSame([2, ''], [$code, $out]);
            self::assertStringNotContainsString('geheim', $err);
        }
    }

    private static function url(Address $address): string
    {
        return 'mysql://'.rawurlencode($address->user).':'.rawurlencode($address->password)."@$address->host:$address->port/$address->database";
    }

    /** @return array{int, string, string} exit code, output, errors */
    private function scan(string ...$arguments): array
    {
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        self::assertIsResource($out);
        self::assertIsResource($err);
        $code = (new Cli($out, $err))->run(['scan', ...array_values($arguments)]);

        return [$code, (string) stream_get_contents($out, offset: 0), (string) stream_get_contents($err, offset: 0)];
    }
}
