<?php

declare(strict_types=1);

namespace Dbsnag\Tests\Replace;

use Dbsnag\Copier;
use Dbsnag\Database;
use Dbsnag\Find\Finder;
use Dbsnag\Replace\Fake;
use Dbsnag\Replace\Key;
use Dbsnag\Replace\Replacer;
use Dbsnag\Schema;
use Dbsnag\Tests\DatabaseTestCase;

final class ReplacerTest extends DatabaseTestCase
{
    public function test_a_copy_holds_no_real_person_and_still_fits_together(): void
    {
        $copy = $this->copy("CREATE TABLE customers (id INT PRIMARY KEY, first_name VARCHAR(60), last_name VARCHAR(60), email VARCHAR(120) UNIQUE, birthday DATE NULL, phone BIGINT, tier VARCHAR(9));
            CREATE TABLE orders (id INT PRIMARY KEY, buyer VARCHAR(120), note TEXT, payload JSON, FOREIGN KEY (buyer) REFERENCES customers(email));
            INSERT INTO customers VALUES (1, 'Zoltana', 'Falkenrath', 'z@firma.de', '1980-05-17', 4915123456789, 'gold'), (2, 'Anna', 'Okonjo', 'a@firma.de', NULL, NULL, '');
            INSERT INTO orders VALUES (1, 'z@firma.de', 'Zoltana Falkenrath rang, wants gold', '{\"client\": {\"contact\": \"z@firma.de\"}, \"price\": 1.50}'), (2, NULL, 'write to Falkenrath or a@firma.de', NULL)");
        [$zoltana, $anna] = $copy->rows('SELECT * FROM customers ORDER BY id');
        [$one, $two] = $copy->rows('SELECT * FROM orders ORDER BY id');

        $all = json_encode([$zoltana, $anna, $one, $two], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        foreach (['Zoltana', 'Falkenrath', 'Okonjo', 'firma.de', '1980-05-17', '4915123456789'] as $real) {
            self::assertStringNotContainsString($real, $all);
        }
        self::assertSame($zoltana['email'], $one['buyer']);
        self::assertStringContainsString((string) $zoltana['email'], (string) $one['payload']);
        self::assertSame("$zoltana[first_name] $zoltana[last_name] rang, wants gold", $one['note']);
        self::assertSame("write to $zoltana[last_name] or $anna[email]", $two['note']);
        self::assertSame(['gold', '', null, null, null], [$zoltana['tier'], $anna['tier'], $anna['birthday'], $anna['phone'], $two['payload']]);
        self::assertMatchesRegularExpression('/^4\d{12}$/', (string) $zoltana['phone']);
    }

    public function test_linked_columns_are_treated_alike_even_when_only_one_is_recognised(): void
    {
        $copy = $this->copy("CREATE TABLE users (username VARCHAR(40) PRIMARY KEY); CREATE TABLE visits (id INT PRIMARY KEY, who VARCHAR(20), FOREIGN KEY (who) REFERENCES users(username));
            INSERT INTO users VALUES ('tschmidt85'); INSERT INTO visits VALUES (1, 'tschmidt85')");
        $user = $copy->rows('SELECT username FROM users')[0]['username'];

        self::assertNotSame('tschmidt85', $user);
        self::assertSame($user, $copy->rows('SELECT who FROM visits')[0]['who']);
    }

    public function test_addresses_are_replaced_even_in_doubtful_columns(): void
    {
        $row = $this->copy("CREATE TABLE shops (email VARCHAR(90), app_version VARCHAR(20)); INSERT INTO shops VALUES ('info@firma.de', '10.2.3.4')")->rows('SELECT * FROM shops')[0];

        self::assertStringContainsString('@example.', (string) $row['email']);
        self::assertSame('10.2.3.4', $row['app_version']);
    }

    public function test_rows_the_scan_did_not_see_are_replaced_as_well(): void
    {
        $rows = implode(', ', array_map(static fn (int $i): string => "($i, 'nothing', '{}')", range(1, 50)));
        $copy = $this->copy("CREATE TABLE t (id INT, note TEXT, data JSON); INSERT INTO t VALUES $rows, (51, 'call +49 151 23456789', '{\"phone\": \"0151 23456789\"}')", 10);

        $row = $copy->rows('SELECT * FROM t WHERE id = 51')[0];
        self::assertStringNotContainsString('23456789', $row['note'].$row['data']);
    }

    private function copy(string $sql, int $rows = 10_000): Database
    {
        $source = Database::source($this->create($sql));
        $target = Database::target($this->create());
        $schema = Schema::of($source);
        $replacer = new Replacer($schema, (new Finder($source, $rows))->scan($schema), new Fake(new Key('test')));
        $replacer->learn($source);
        (new Copier($source, $target, $replacer->row(...)))->copy($schema);

        return $target;
    }
}
