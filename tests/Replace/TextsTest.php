<?php

declare(strict_types=1);

namespace Dbsnag\Tests\Replace;

use Dbsnag\Find\Kind;
use Dbsnag\Replace\Fake;
use Dbsnag\Replace\Key;
use Dbsnag\Replace\Texts;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class TextsTest extends TestCase
{
    #[TestWith([Kind::Phone, 'please ring 0289018597 on 2026-05-01 or 1.5.2026', '/^please ring \d{12} on 2026-05-01 or 1\.5\.2026$/'])]
    #[TestWith([Kind::Street, 'bring it to Contrada Pasolini, 9 today', '/^bring it to \p{L}+weg \d+ today$/u'])]
    #[TestWith([Kind::FullName, 'then Erdmute Rohleder rang', '/^then \p{L}+ \p{L}+ rang$/u'])]
    public function test_unusual_spellings_count_where_such_data_is_known_to_stand(Kind $kind, string $text, string $form): void
    {
        $texts = new Texts(new Fake(new Key('test')));

        self::assertSame($text, $texts->replace($text));
        self::assertNotSame($text, $texts->replace($text, [$kind]));
        self::assertMatchesRegularExpression($form, $texts->replace($text, [$kind]));
    }

    public function test_names_from_the_database_are_found_in_texts(): void
    {
        $texts = new Texts(new Fake(new Key('test')));
        $texts->learn(Kind::FullName, 'Rohleder, Erdmute');
        $texts->learn(Kind::LastName, 'Al');

        self::assertStringNotContainsString('Rohleder', $texts->replace('Frau Rohleder rang'));
        self::assertSame('Al rang', $texts->replace('Al rang'));
    }

    public function test_a_known_login_is_found_when_it_is_the_whole_text(): void
    {
        $texts = new Texts($fake = new Fake(new Key('test')));
        foreach (['mvoss', 'editor', 'Editor', 'abc'] as $login) {
            $texts->learn(Kind::Username, $login);
        }

        self::assertSame($fake->value(Kind::Username, 'mvoss'), $texts->replace('mvoss'));
        // In the middle of a text it could be any word, and "editor" is also a role.
        foreach (['ask mvoss', 'editor', 'Editor', 'abc', 'other'] as $text) {
            self::assertSame($text, $texts->replace($text));
        }
    }

    public function test_an_id_made_by_a_computer_stays_as_it_is(): void
    {
        $text = 'ticket 00684512-7563-b4ef-a826-0bda018fb8df is done';

        self::assertSame($text, (new Texts(new Fake(new Key('test'))))->replace($text, [Kind::Phone, Kind::Street, Kind::FullName]));
    }
}
