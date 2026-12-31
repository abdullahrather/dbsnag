<?php

declare(strict_types=1);

namespace Dbsnag\Tests\Replace;

use Dbsnag\Find\Kind;
use Dbsnag\Find\Patterns;
use Dbsnag\Replace\Fake;
use Dbsnag\Replace\Key;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FakeTest extends TestCase
{
    #[DataProvider('forms')]
    public function test_a_made_up_value_keeps_the_form(Kind $kind, string $value, string $form): void
    {
        $fake = self::fake()->value($kind, $value);

        self::assertMatchesRegularExpression($form, $fake);
        self::assertNotSame($value, $fake);
        self::assertSame($fake, self::fake()->value($kind, $value));
    }

    /** @return iterable<string, array{Kind, string, string}> */
    public static function forms(): iterable
    {
        yield 'email' => [Kind::Email, 'Anna.Berg@firma.de', '/^[a-z]+\.[a-z]+\.[a-z2-9]{10}@example\.(com|net|org)$/'];
        yield 'phone with a country code' => [Kind::Phone, '+49 151 23456789', '/^\+49 0\d{3} \d{8}$/'];
        yield 'phone with three digits of country' => [Kind::Phone, '+353 86 1234567', '/^\+353 0\d\d \d{7}$/'];
        yield 'phone in brackets' => [Kind::Phone, '(212) 555-1234', '/^\(00\d{3}\) \d{3}-\d{4}$/'];
        yield 'first name' => [Kind::FirstName, 'Anna', '/^[A-Z][a-z]+$/'];
        yield 'two first names' => [Kind::FirstName, 'Anna-Lena', '/^[A-Z][a-z]+-[A-Z][a-z]+$/'];
        yield 'capitals' => [Kind::LastName, 'BERG', '/^\p{Lu}+$/u'];
        yield 'small letters' => [Kind::LastName, 'berg', '/^\p{Ll}+$/u'];
        yield 'full name' => [Kind::FullName, 'Dr. Anna van der Berg', '/^Dr\. [A-Z]\p{Ll}+ van der [A-Z]\p{Ll}+$/u'];
        yield 'user name' => [Kind::Username, 'anna85', '/^[a-z]+[a-z2-9]{10}$/'];
        yield 'birthday' => [Kind::Birthday, '1980-05-17', '/^19(79|80)-\d\d-\d\d$/'];
        yield 'birthday with a time' => [Kind::Birthday, '1980-05-17 00:00:00', '/^19(79|80)-\d\d-\d\d 00:00:00$/'];
        yield 'German birthday' => [Kind::Birthday, '17.05.1980', '/^\d\d\.\d\d\.19(79|80)$/'];
        yield 'American birthday' => [Kind::Birthday, '05/17/1980', '#^\d\d/\d\d/19(79|80)$#'];
        yield 'impossible birthday' => [Kind::Birthday, '1980-02-30', '/^\d{4}-\d\d-\d\d$/'];
        yield 'short first name in small letters' => [Kind::FirstName, 'tom', '/^\p{Ll}{4,}$/u'];
        yield 'a town in a column for birthdays' => [Kind::Birthday, 'Qovstad', '/^(?!Qovstad)[A-Z][a-z]{6}$/'];
        yield 'year of birth' => [Kind::Birthday, '1980', '/^19(78|79|81|82)$/'];
        yield 'street' => [Kind::Street, 'Lindenweg 12', '/^\p{L}+weg \d+$/u'];
        yield 'street with the number in front' => [Kind::Street, '12 Mill Lane', '/^\d+ \p{L}+ Street$/u'];
        yield 'postcode' => [Kind::Postcode, 'SW1A 1AA', '/^[A-Z]{2}\d[A-Z] \d[A-Z]{2}$/'];
        yield 'city' => [Kind::City, 'Tübingen', '/^[A-Z]\p{Ll}+$/u'];
        yield 'IPv4' => [Kind::Ip, '203.0.113.7', '/^10\.\d+\.\d+\.\d+$/'];
        yield 'IPv6' => [Kind::Ip, '2a00:1450::200e', '/^2001:db8:/'];
        yield 'IPv4 with the size of its network' => [Kind::Ip, '203.0.113.7/24', '~^10\.\d+\.\d+\.\d+/24$~'];
        yield 'IP as four bytes' => [Kind::Ip, "\xcb\0\x71\7", '/^\x0a[\x00-\xff]{3}$/'];
        yield 'password' => [Kind::Secret, '$2y$10$abcdefghijABCDEFGHIJ12', '/^\$2y\$10\$[a-z]{10}[A-Z]{10}\d\d$/'];
        yield 'Argon password' => [Kind::Secret, '$argon2id$v=19$m=65536,t=4,p=1$abcd$efgh', '/^\$argon2id\$v=19\$m=65536,t=4,p=1\$[a-z]{4}\$[a-z]{4}$/'];
        yield 'ID number' => [Kind::IdNumber, 'C01X00T47', '/^[A-Z]\d\d[A-Z]\d\d[A-Z]\d\d$/'];
    }

    public function test_the_same_person_stays_the_same_everywhere(): void
    {
        $fake = self::fake();
        $first = $fake->value(Kind::FirstName, 'Anna');
        $last = $fake->value(Kind::LastName, 'Berg');

        self::assertSame("$first $last", $fake->value(Kind::FullName, 'Anna Berg'));
        self::assertSame("$last, $first", $fake->value(Kind::FullName, 'Berg, Anna'));
        self::assertSame(mb_strtoupper("$first $last"), $fake->value(Kind::FullName, 'ANNA BERG'));
        self::assertSame($fake->value(Kind::Email, 'a@firma.de'), $fake->value(Kind::Email, ' A@Firma.de'));
    }

    public function test_check_digits_are_right(): void
    {
        $iban = self::fake()->value(Kind::Iban, 'DE89 3704 0044 0532 0130 00');
        $card = self::fake()->value(Kind::Card, '4111-1111-1111-1111');

        self::assertMatchesRegularExpression('/^DE\d\d \d{4} \d{4} \d{4} \d{4} \d\d$/', $iban);
        self::assertTrue(Patterns::iban($iban));
        self::assertMatchesRegularExpression('/^4000-00\d\d-\d{4}-\d{4}$/', $card);
        self::assertTrue(Patterns::card($card));
        self::assertTrue(Patterns::iban(self::fake()->value(Kind::Iban, 'GB82WEST12345698765432')));
    }

    public function test_values_that_must_be_unique_are(): void
    {
        foreach (Kind::cases() as $kind) {
            // Cards keep too few digits, and birthdays are never unique.
            if ($kind === Kind::Card || $kind === Kind::Birthday) {
                continue;
            }
            $made = [];
            for ($i = 10000; $i < 12000; $i++) {
                $made[self::fake()->value($kind, match ($kind) {
                    Kind::Email => "u$i@firma.de",
                    Kind::Phone => "+49 151 $i",
                    Kind::Ip => '203.0.'.intdiv($i, 100).'.'.$i % 100,
                    default => "Name$i",
                }, 30, true)] = true;
            }
            self::assertCount(2000, $made, $kind->value);
        }
    }

    public function test_it_fits_into_short_columns(): void
    {
        foreach (Kind::cases() as $kind) {
            foreach ([12, 16, 20] as $length) {
                self::assertLessThanOrEqual($length, mb_strlen(self::fake()->value($kind, 'Ab 12345678', $length, true)), $kind->value);
            }
        }
        self::assertSame(16, strlen(self::fake()->value(Kind::Phone, '+49 151 23456789', 16)));
    }

    public function test_an_address_in_a_narrow_column_still_reaches_nobody(): void
    {
        for ($length = 1; $length <= 40; $length++) {
            $fake = self::fake()->value(Kind::Email, 'anna@firma.de', $length, true);

            self::assertLessThanOrEqual($length, strlen($fake));
            self::assertMatchesRegularExpression('/^(?:[a-z2-9]+|[^@]+@(?:a\.test|example\.(?:com|net|org)))$/', $fake);
        }
    }

    public function test_numbers_stay_in_the_range_of_their_type(): void
    {
        $fake = self::fake();
        foreach ([[100, 127], [128, 199], [30000, 32767], [32768, 39999]] as [$from, $to]) {
            $made = array_map(static fn (int $i): string => $fake->number(Kind::Postcode, (string) $i), range($from, $to));

            self::assertGreaterThanOrEqual($from, min($made));
            self::assertLessThanOrEqual($to, max($made));
            self::assertCount($to - $from + 1, array_unique($made));
        }
        $below = array_map(static fn (int $i): int => (int) $fake->number(Kind::Postcode, (string) $i), range(-128, -100));
        self::assertGreaterThanOrEqual(-128, min($below));
        self::assertCount(29, array_unique($below));
        self::assertLessThanOrEqual('9223372036854775807', $fake->number(Kind::Phone, '9000000000000000000'));
        self::assertMatchesRegularExpression('/^-4\d{5}\.50$/', $fake->number(Kind::Phone, '-412345.50'));
    }

    public function test_no_postcode_stays_the_same_by_chance(): void
    {
        $fake = new Fake(new Key('test'));

        self::assertSame([], array_filter(range(1000, 9999), static fn (int $code): bool => $fake->value(Kind::Postcode, (string) $code) === (string) $code));
    }

    public function test_filler_keeps_only_the_form_of_a_text(): void
    {
        $fake = new Fake(new Key('test'));
        $text = '<p class="x">Anna Bérg, Lindenweg 71: <anna@firma.de></p>';

        self::assertMatchesRegularExpression('~^<p [a-z]+="[a-z]+">[A-Z][a-z]+ [A-Z][a-z]+, [A-Z][a-z]+ \d\d: <[a-z]+ [a-z]+\.[a-z]+></p>$~', $fake->filler($text));
        self::assertDoesNotMatchRegularExpression('/anna|b.rg|linden|firma/iu', $fake->filler($text));
        self::assertSame($fake->filler($text), $fake->filler($text));
        self::assertSame(9, mb_strlen($fake->filler('Aé Bé Cé Dé', 9)));
    }

    public function test_nothing_stays_nothing(): void
    {
        foreach (Kind::cases() as $kind) {
            self::assertSame('', self::fake()->value($kind, '', 10, true));
        }
        self::assertSame('0000-00-00', self::fake()->value(Kind::Birthday, '0000-00-00'));
    }

    private static function fake(): Fake
    {
        return new Fake(new Key('test'));
    }
}
