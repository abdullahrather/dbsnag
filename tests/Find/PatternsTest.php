<?php

declare(strict_types=1);

namespace Dbsnag\Tests\Find;

use Dbsnag\Find\Hit;
use Dbsnag\Find\Kind;
use Dbsnag\Find\Patterns;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** All numbers are examples from specifications or made up. */
final class PatternsTest extends TestCase
{
    #[DataProvider('personal')]
    public function test_it_recognises(Kind $kind, string $value): void
    {
        self::assertSame($kind, Patterns::whole($value));
        self::assertEquals([new Hit($kind, 7, $value)], Patterns::in("Hello, $value, bye."));
    }

    /** @return iterable<string, array{Kind, string}> */
    public static function personal(): iterable
    {
        foreach ([
            [Kind::Email, ['mia@example.org', 'Mia.O\'Neil+shop@mail.example.co.uk', 'zoë@bücher.example', 'x@example.org', 'a_b-c@example.museum']],
            [Kind::Iban, ['DE89370400440532013000', 'DE89 3704 0044 0532 0130 00', 'GB82 WEST 1234 5698 7654 32', 'NO9386011117947', 'fr1420041010050500013M02606']],
            [Kind::Card, ['4111111111111111', '5555 5555 5555 4444', '3782-822463-10005', '2223003122003222', '6011111111111117']],
            [Kind::Ip, ['203.0.113.7', '10.0.0.12', '2001:db8::8a2e:370:7334', 'fe80::1']],
            [Kind::Phone, ['+49 151 23456789', '+4915123456789', '0049 (0)711 / 123456', '+1 (555) 123-4567', '0711/1234567', '(0711) 123456', '030 1234 5678', '555-234-5678', '(555) 234-5678', '+44 20 7946 0958', '+33 1 23 45 67 89']],
        ] as [$kind, $values]) {
            foreach ($values as $value) {
                yield $value => [$kind, $value];
            }
        }
    }

    #[DataProvider('harmless')]
    public function test_it_leaves_alone(string $value): void
    {
        self::assertSame([], Patterns::in($value));
    }

    /** @return iterable<string, array{string}> */
    public static function harmless(): iterable
    {
        foreach ([
            '', 'Desk lamp, 2 pieces', 'me @ home', '@mia', 'mia@localhost', '2024-02-29', '2024-02-29 10:15:00', '29.02.2024', '01/02/2024', '01-02-2024 10', '10:15:30', '12:34',
            '4111111111111112', '1234567890', '20240229101500', '1735600000', 'DE89370400440532013001', 'DE00', 'XX89370400440532013000', '1.2.3', '1.2.3.4.5', '999.1.1.1', '127.0.0.1', '0.0.0.0', '255.255.255.0', '::1', '::',
            'v10.0.0.12', '3.14159265358979', '1,234,567.89', '0.000123456', '978-3-16-148410-0', 'ORDER-2024-000123', 'SKU 0815-4711', '550e8400-e29b-41d4-a716-446655440000', 'd41d8cd98f00b204e9800998ecf8427e', '10 x 20 x 30', "\xff\xfe", '00:1A:2B:3C:4D:5E',
        ] as $value) {
            yield $value => [$value];
        }
    }

    public function test_several_in_one_text(): void
    {
        $text = 'Zoë: mail mia@example.org, or call +49 151 23456789 (from 203.0.113.7).';

        self::assertSame(
            [['email', 'mia@example.org'], ['phone', '+49 151 23456789'], ['IP address', '203.0.113.7']],
            array_map(static fn (Hit $hit): array => [$hit->kind->value, substr($text, $hit->offset, strlen($hit->text))], Patterns::in($text)),
        );
    }

    public function test_an_id_made_by_a_computer_is_no_phone_number_or_bank_account(): void
    {
        foreach (['00684512-7563-b4ef-a826-0bda018fb8df', 'be772fd1-8413-2e7e-edbc-81773bf6b33e', 'F60D7E5C-03C7-BA92-2CD2-BC9A9742239C'] as $id) {
            self::assertSame([], Patterns::in($id));
            self::assertEquals([new Hit(Kind::Phone, 42, '0151 2345678')], Patterns::in("for $id: 0151 2345678"));
            self::assertSame(Kind::Email, Patterns::whole("$id@shop.example"));
            self::assertSame(Kind::Email, Patterns::whole("$id.reply@shop.example"));
        }
    }

    public function test_a_very_long_text_does_not_take_forever(): void
    {
        foreach (['a', '1', '1 ', 'a@', 'a.', '1.', ':', '+1', '-', 'DE12 '] as $piece) {
            $start = hrtime(true);
            Patterns::in(str_repeat($piece, 100_000));
            self::assertLessThan(2, (hrtime(true) - $start) / 1e9, "\"$piece\" took too long.");
        }
    }

    public function test_words_behind_a_bank_account_do_not_belong_to_it(): void
    {
        self::assertSame(['GB82WEST12345698765432', 'DE89 3704 0044 0532 0130 00'], array_map(static fn (Hit $hit): string => $hit->text, Patterns::in('from GB82WEST12345698765432 may be paid to DE89 3704 0044 0532 0130 00 or later')));
    }
}
