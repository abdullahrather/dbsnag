<?php

declare(strict_types=1);

namespace Dbsnag\Tests\Replace;

use Dbsnag\Copier;
use Dbsnag\Database;
use Dbsnag\Find\Finder;
use Dbsnag\Problem;
use Dbsnag\Replace\Fake;
use Dbsnag\Replace\Key;
use Dbsnag\Replace\Replacer;
use Dbsnag\Schema;
use Dbsnag\Settings;
use Dbsnag\Tests\DatabaseTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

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

    public function test_it_does_what_a_person_said(): void
    {
        $row = $this->copy("CREATE TABLE t (id INT PRIMARY KEY, home VARCHAR(40), born DATE, reach BIGINT, code VARCHAR(40), remark VARCHAR(90), photo BLOB, scan BLOB NOT NULL, email VARCHAR(60), data JSON);
            INSERT INTO t VALUES (1, 'Qovstad', '1983-03-16', 7712345678, 'Qov 7', 'ask z@firma.de', X'FFD8', X'FFD8', 'z@firma.de', '{\"home\": \"Qovstad\", \"code\": \"Qov 7\", \"remark\": \"ask z@firma.de\", \"photo\": \"Qov\", \"size\": 5}')", settings: '{"tables": {
                "t": {"home": "city", "born": "birthday", "reach": "phone", "code": "keep", "remark": "text", "photo": "empty", "email": "keep", "data": {"home": "city", "code": "keep", "remark": "text", "photo": "empty"}},
                "*": {"scan": "empty"}}}')->rows('SELECT * FROM t')[0];
        $data = (array) json_decode((string) $row['data'], true);

        self::assertStringNotContainsString('Qovstad', $row['home'].$row['data']);
        self::assertSame($row['home'], $data['home'], 'The same town stays the same everywhere.');
        self::assertNotSame('1983-03-16', $row['born']);
        self::assertNotSame('7712345678', $row['reach']);
        self::assertSame(['Qov 7', null, '', 'z@firma.de'], [$row['code'], $row['photo'], $row['scan'], $row['email']]);
        self::assertStringStartsWith('ask ', (string) $row['remark']);
        self::assertStringNotContainsString('firma.de', $row['remark'].$row['data']);
        self::assertSame(['Qov 7', '', 5], [$data['code'], $data['photo'], $data['size']]);
    }

    public function test_serialised_values_can_still_be_read(): void
    {
        $value = ['theme' => 'dark', 'billing_email' => 'z@firma.de', 'billing_first_name' => 'Zoltana', 'contacts' => ['call z@firma.de'], 'size' => 5];
        $written = str_replace("'", "''", serialize($value));
        $copy = $this->copy("CREATE TABLE options (id INT PRIMARY KEY, option_value LONGTEXT, spare LONGTEXT); INSERT INTO options VALUES (1, '$written', '$written'), (2, 'write to z@firma.de', NULL)", settings: '{"tables": {"options": {"option_value": "text", "spare": "filler"}}}');
        [$one, $two] = $copy->rows('SELECT option_value, spare FROM options ORDER BY id');

        $new = unserialize((string) $one['option_value']);
        self::assertIsArray($new);
        self::assertSame(array_keys($value), array_keys($new));
        self::assertSame(['dark', 5], [$new['theme'], $new['size']]);
        self::assertNotSame('Zoltana', $new['billing_first_name']);
        $email = $new['billing_email'];
        self::assertIsString($email);
        self::assertSame("write to $email", $two['option_value']);
        self::assertSame(["call $email"], $new['contacts']);
        $spare = unserialize((string) $one['spare']);
        self::assertIsArray($spare);
        self::assertSame([array_keys($value), 5], [array_keys($spare), $spare['size']]);
        self::assertStringNotContainsString('firma', (string) $one['spare']);
        self::assertStringNotContainsString('dark', (string) $one['spare']);
    }

    public function test_filler_leaves_nothing_of_a_text(): void
    {
        $copy = $this->copy("CREATE TABLE t (id INT PRIMARY KEY, note TEXT); INSERT INTO t VALUES (1, 'Qov lives at 71/512, Ghosh Chowk'), (2, '{\"a\": \"Ghosh Chowk\", \"b\": 7712345678}'), (3, NULL)", settings: '{"tables": {"t": {"note": "filler"}}}')->rows('SELECT note FROM t ORDER BY id');
        $all = json_encode($copy, JSON_THROW_ON_ERROR);

        self::assertDoesNotMatchRegularExpression('/Qov|lives|512|Ghosh|Chowk|7712345678/', $all);
        self::assertSame(['a', 'b'], array_keys((array) json_decode((string) $copy[1]['note'], true)));
        self::assertNull($copy[2]['note']);
    }

    #[DataProvider('contradictions')]
    public function test_settings_that_can_not_be_followed_are_explained(string $settings, string $message): void
    {
        $this->expectException(Problem::class);
        $this->expectExceptionMessage($message);
        $this->copy('CREATE TABLE a (id INT PRIMARY KEY, code VARCHAR(20) NOT NULL UNIQUE, born DATE NOT NULL); CREATE TABLE b (username VARCHAR(20), FOREIGN KEY (username) REFERENCES a(code))', settings: '{"tables": {"a": '.$settings.'}}');
    }

    /** @return iterable<string, array{string, string}> */
    public static function contradictions(): iterable
    {
        yield 'a town instead of a date' => ['{"born": "city"}', 'The settings say "city" for a.born, but it holds values of the type date. It can be: keep.'];
        yield 'no value where one is needed' => ['{"born": "empty"}', 'The settings say "empty" for a.born, but the column needs a value.'];
        yield 'the same value twice in a unique column' => ['{"code": "empty"}', 'The settings say "empty" for a.code'];
        yield 'filler in a unique column' => ['{"code": "filler"}', 'The settings say "filler" for a.code, but its values have to be different'];
        yield 'filler for a date' => ['{"born": "filler"}', 'The settings say "filler" for a.born, but it holds no texts.'];
        yield 'linked columns' => ['{"code": "keep"}', 'The settings say to keep a.code, but b.username, which is linked to it, gets replaced.'];
    }

    private function copy(string $sql, int $rows = 10_000, string $settings = '{"tables": {}}'): Database
    {
        $source = Database::source($this->create($sql));
        $target = Database::target($this->create());
        $schema = Schema::of($source);
        $said = Settings::parse($settings);
        $replacer = new Replacer($schema, $said->apply((new Finder($source, $rows))->scan($schema)), new Fake(new Key('test')), $said);
        $replacer->learn($source);
        (new Copier($source, $target, $replacer->row(...)))->copy($schema);

        return $target;
    }
}
