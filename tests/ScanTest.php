<?php

declare(strict_types=1);

namespace Dbsnag\Tests;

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

            Only you can say whether these hold personal data:
              people.note: phone in some of the values, the others are unclear, such as "xxxx +99 999 99999999"


            TEXT, $out);
    }

    public function test_it_lists_what_a_person_has_to_judge(): void
    {
        $address = $this->create("CREATE TABLE t (a VARCHAR(20)); INSERT INTO t VALUES ('Qov 71')");

        [, $out] = $this->scan(self::url($address));

        self::assertStringContainsString("Only you can say whether these hold personal data:\n  t.a: nothing recognised, such as \"Xxx 99\"\n", $out);
        self::assertStringNotContainsString('Qov', $out);
    }

    public function test_questions_are_saved_answered_and_not_asked_again(): void
    {
        $address = self::url($this->create("CREATE TABLE t (a VARCHAR(20), b VARCHAR(20)); INSERT INTO t VALUES ('Qov 71', 'Ülk 5')"));
        $file = (string) tempnam(sys_get_temp_dir(), 'dbsnag');
        unlink($file);
        try {
            self::assertSame([2, '', "There is no file $file.\n"], $this->scan("--settings=$file", $address));
            self::assertSame([2, '', "There is no file dbsnag.json.\n"], $this->scan('--settings=dbsnag.json', $address));

            self::assertStringContainsString("The questions are in $file.", $this->scan("--settings=$file", '--save', $address)[1]);
            self::assertStringNotContainsString('Qov', (string) file_get_contents($file));

            file_put_contents($file, '{"tables": {"t": {"a": "city", "b": "keep"}}}');
            $out = $this->scan("--settings=$file", '--save', $address)[1];
            self::assertStringContainsString('a  city  sure  the settings say so', $out);
            self::assertStringNotContainsString('Only you can say', $out);
            self::assertSame('{"tables": {"t": {"a": "city", "b": "keep"}}}', file_get_contents($file));
        } finally {
            @unlink($file);
        }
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

    /** @return array{int, string, string} exit code, output, errors */
    private function scan(string ...$arguments): array
    {
        return $this->cli('scan', ...$arguments);
    }
}
