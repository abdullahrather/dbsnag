<?php

declare(strict_types=1);

namespace Dbsnag\Tests\Prove;

use Dbsnag\Find\Kind;
use Dbsnag\Prove\Proof;
use Dbsnag\Prove\Witness;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class WitnessTest extends TestCase
{
    /** @return iterable<string, array{Kind, string, string, bool}> */
    public static function texts(): iterable
    {
        yield 'an address in a text' => [Kind::Email, 'Anna.Berg@firma.de', 'mail to <anna.berg@FIRMA.de>, please', true];
        yield 'another address' => [Kind::Email, 'anna.berg@firma.de', 'anna.berg@firma.com', false];
        yield 'a phone number' => [Kind::Phone, '+49 151 2345678', 'call +49-151-2345678', true];
        yield 'a full name' => [Kind::FullName, 'Marlene Falkenrath', "for marlene\nfalkenrath", true];
        yield 'a part of a name' => [Kind::FullName, 'Marlene Falkenrath', 'Marlene Falken', false];
        yield 'a word that is also a name' => [Kind::LastName, 'Winter', 'Winter jacket', false];
        yield 'a short login' => [Kind::Username, 'admin', 'admin', false];
        yield 'a long street' => [Kind::Street, '71/512, Ghosh Chowk, 2nd Floor, Behind The Old Mill', 'at 71/512 Ghosh Chowk, 2nd floor behind the old mill', true];
    }

    #[DataProvider('texts')]
    public function test_it_recognises_what_it_saw(Kind $kind, string $value, string $text, bool $isKnown): void
    {
        $witness = new Witness;
        $witness->saw($kind, $value, 'something else');

        $known = $witness->recognise($text);

        self::assertSame($isKnown, $known !== []);
        $witness->lookFor([...$known, 'never seen']);
        self::assertFalse($witness->isConfirmed('never seen'));
        $witness->saw($kind, $value, '');
        self::assertSame($isKnown, $isKnown && $witness->isConfirmed($known[0]));
    }

    public function test_two_words_in_a_text_that_look_like_a_name_prove_nothing(): void
    {
        $witness = new Witness;
        $witness->saw(Kind::FullName, 'Fünf Schnee', '', true);
        $witness->saw(Kind::Email, 'anna@firma.de', '', true);

        self::assertSame([], $witness->recognise('fünf schnee'));
        self::assertSame(['anna firma de'], $witness->recognise('anna@firma.de'));
    }

    public function test_it_counts_values_that_come_out_as_they_were(): void
    {
        $witness = new Witness;
        for ($i = 100; $i < 200; $i++) {
            $witness->saw(Kind::City, "Town $i", $i < 105 ? "Town $i" : 'Other');
            $witness->saw(Kind::Postcode, "$i", $i < 103 ? "$i" : '999');
        }
        $proof = new Proof([], $witness->counts(), 0);

        self::assertSame(['city' => 5], $proof->unchanged(), 'Three short ones can be chance.');
        self::assertFalse($proof->isClean());
    }

    public function test_the_method_of_a_password_may_stay_but_not_the_password(): void
    {
        $witness = new Witness;
        $method = '$argon2id$v=19$m=65536,t=3,p=4$';
        $witness->saw(Kind::Secret, "{$method}c29tZXNhbHQ\$RdescudvJCsgt3ub", "{$method}q41aRFUinIY\$b18p385x5q4k6h85");

        self::assertSame([], $witness->recognise("{$method}q41aRFUinIY\$b18p385x5q4k6h85"));
        self::assertNotSame([], $witness->recognise("{$method}c29tZXNhbHQ\$RdescudvJCsgt3ub"));
    }
}
