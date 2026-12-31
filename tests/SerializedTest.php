<?php

declare(strict_types=1);

namespace Dbsnag\Tests;

use Dbsnag\Serialized;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SerializedTest extends TestCase
{
    public function test_texts_are_exchanged_and_everything_can_still_be_read(): void
    {
        $value = ['name' => 'Jürgen "x"; }', 'list' => ['a', 5 => 'b', 'c' => -1.5], 'yes' => true, 'none' => null, 'inside' => serialize(['deep' => 'Anna']), 'a@example.org' => 7, 'big' => 1e100];
        $seen = [];

        $new = Serialized::map(serialize($value), 'option', static function (string $name, string $of, string $text) use (&$seen): string {
            $seen[] = "$name|$of|$text";

            return "ü$text";
        });

        self::assertSame(['üname' => 'üJürgen "x"; }', 'ülist' => ['üa', 5 => 'üb', 'üc' => -1.5], 'üyes' => true, 'ünone' => null, 'üinside' => serialize(['üdeep' => 'üAnna']), 'üa@example.org' => 7, 'übig' => 1e100], unserialize((string) $new));
        self::assertContains('name|option|Jürgen "x"; }', $seen);
        self::assertContains('list|option|b', $seen);
        self::assertContains('deep|inside|Anna', $seen);
    }

    public function test_objects_keep_their_class_and_the_names_of_their_fields(): void
    {
        $seen = [];
        $written = 'O:8:"stdClass":3:{s:4:"open";s:4:"Anna";s:'.strlen("\0My\\User\0mail").":\"\0My\\User\0mail\";s:1:\"m\";s:5:\"\0*\0me\";r:1;}";

        $new = Serialized::map($written, 'option', static function (string $name, string $of, string $text) use (&$seen): string {
            $seen[] = "$name|$text";

            return 'Berta';
        });

        self::assertSame(['open|Anna', 'mail|m'], $seen);
        self::assertSame(str_replace(['s:4:"Anna"', 's:1:"m"'], 's:5:"Berta"', $written), $new);
    }

    #[DataProvider('others')]
    public function test_what_is_none_or_damaged_is_left_to_others(string $value): void
    {
        self::assertNull(Serialized::map($value, '', static fn (): string => 'x'));
    }

    /** @return iterable<string, array{string}> */
    public static function others(): iterable
    {
        yield 'a text' => ['a:1 is a ratio'];
        yield 'a single text' => ['s:4:"Anna";'];
        yield 'nothing' => [''];
        yield 'a wrong length' => ['a:1:{i:0;s:5:"Anna";}'];
        yield 'cut off' => ['a:1:{i:0;s:4:"Anna";'];
        yield 'more behind it' => ['a:1:{i:0;s:4:"Anna";} and more'];
        yield 'a wrong number' => ['a:2:{i:0;s:4:"Anna";}'];
        yield 'far too deep' => [str_repeat('a:1:{i:0;', 5000).'N;'.str_repeat('}', 5000)];
        yield 'an endless length' => ['a:1:{i:0;s:99999999999999999999:"Anna";}'];
    }
}
