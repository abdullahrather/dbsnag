<?php

declare(strict_types=1);

namespace Dbsnag\Tests;

use Dbsnag\Json;
use PHPUnit\Framework\TestCase;

final class JsonTest extends TestCase
{
    public function test_everything_but_the_exchanged_value_stays_as_it_was_written(): void
    {
        $json = '{ "price" : 1.0, "id": 12345678901234567890, "none": {}, "mail" : "a\u0040b.org" , "url": "a\/b", "list": [1, true, null, -2.5e3] }';

        self::assertSame($json, Json::map($json, 'data', static fn (): null => null));
        self::assertSame(
            str_replace('"a\u0040b.org"', '"neu \"ö\""', $json),
            Json::map($json, 'data', static fn (string $path, string $name, string $of, string $value): ?string => $value === 'a@b.org' ? 'neu "ö"' : null),
        );
    }

    public function test_each_value_comes_with_its_place(): void
    {
        $seen = [];
        Json::map('{"client": {"name": "Anna", "phones": ["1", {"nr": 2}]}, "seen": {"a@example.org": "x"}, "7": {"b": "y"}, "n": 5, "f": 1.5}', 'data', static function (string $path, string $name, string $of, string $value) use (&$seen): null {
            $seen[] = "$path|$name|$of|$value";

            return null;
        });

        self::assertSame([
            'client.name|name|client|Anna', 'client.phones.*|phones|client|1', 'client.phones.*.nr|nr|phones|2', 'seen.{key}|key|seen|a@example.org', 'seen.*|seen|data|x', '*.b|b|data|y', 'n|n|data|5',
        ], $seen);
    }

    public function test_keys_and_numbers_can_be_exchanged(): void
    {
        self::assertSame('{"new":true,"n":42,"m":"+1"}', Json::map('{"a@example.org":true,"n":7,"m":8}', 'data', static fn (string $path, string $name): string => ['{key}' => 'new', 'n' => '0042', 'm' => '+1'][$path]));
        self::assertSame('["b", "b"]', Json::map('["a", "a"]', 'data', static fn (): string => 'b'));
    }

    public function test_a_very_long_text_is_no_problem(): void
    {
        $json = '["'.str_repeat('ab\\"', 500_000).'"]';

        self::assertSame($json, Json::map($json, 'data', static fn (): null => null));
    }

    public function test_what_counts_as_json(): void
    {
        self::assertTrue(Json::is(' {"a": 1}'));
        self::assertTrue(Json::is('[]'));
        self::assertFalse(Json::is('12'));
        self::assertFalse(Json::is('{a}'));
        self::assertFalse(Json::is(''));
    }
}
