<?php

declare(strict_types=1);

namespace Dbsnag\Tests;

use Dbsnag\Address;
use Dbsnag\Problem;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AddressTest extends TestCase
{
    public function test_a_full_address(): void
    {
        $address = Address::parse('mysql://shop_user:p%40ss%2Fw%23rd@db.example.org:3307/my%20shop');

        self::assertSame(['db.example.org', 3307, 'my shop', 'shop_user', 'p@ss/w#rd'], [$address->host, $address->port, $address->database, $address->user, $address->password]);
    }

    public function test_port_user_and_password_can_be_left_out(): void
    {
        $address = Address::parse('mariadb://localhost/shop');

        self::assertSame([3306, 'root', ''], [$address->port, $address->user, $address->password]);
    }

    public function test_an_ipv6_host(): void
    {
        self::assertSame('::1', Address::parse('mysql://root@[::1]:3306/shop')->host);
    }

    #[DataProvider('wrong')]
    public function test_a_wrong_address_is_refused_without_repeating_it(string $address): void
    {
        try {
            Address::parse($address);
            self::fail('It was accepted.');
        } catch (Problem $e) {
            self::assertStringNotContainsString('secret', $e->getMessage());
        }
    }

    /** @return iterable<string, array{string}> */
    public static function wrong(): iterable
    {
        yield 'no name' => ['mysql://root:secret@localhost'];
        yield 'another database system' => ['sqlserver://root:secret@localhost/shop'];
        yield 'no scheme' => ['root:secret@localhost/shop'];
        yield 'port out of range' => ['mysql://root:secret@localhost:99999/shop'];
        yield 'empty' => [''];
    }

    public function test_the_password_never_shows_up_by_accident(): void
    {
        $address = Address::parse('mysql://root:secret@localhost/shop');

        self::assertSame('shop on localhost:3306', (string) $address);
        self::assertStringNotContainsString('secret', print_r($address, true));
    }

    public function test_postgresql_has_its_own_defaults(): void
    {
        foreach (['postgres', 'postgresql', 'pgsql'] as $scheme) {
            $address = Address::parse("$scheme://localhost/shop");

            self::assertSame([true, 5432, 'postgres'], [$address->isPostgres, $address->port, $address->user]);
        }
        self::assertFalse(Address::parse('mariadb://localhost/shop')->isPostgres);
    }
}
