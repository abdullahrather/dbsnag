<?php

declare(strict_types=1);

namespace Dbsnag\Tests\Replace;

use Dbsnag\Replace\Key;
use Dbsnag\Replace\Scrambler;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ScramblerTest extends TestCase
{
    public function test_every_character_stays_of_its_kind(): void
    {
        $scrambler = new Scrambler(new Key('test'));

        self::assertMatchesRegularExpression('#^[A-Z]{2}-\d{4}/[a-z]{3} é$#', $scrambler->scramble('id', 'AB-1234/xyz é'));
        self::assertNotSame('AB-1234/xyz é', $scrambler->scramble('id', 'AB-1234/xyz é'));
        self::assertSame('', $scrambler->scramble('id', ''));
        self::assertSame('-/ é', $scrambler->scramble('id', '-/ é'));
    }

    public function test_the_same_value_and_key_give_the_same_result(): void
    {
        self::assertSame((new Scrambler(new Key('test')))->scramble('id', '1234567'), (new Scrambler(new Key('test')))->scramble('id', '1234567'));
        self::assertNotSame((new Scrambler(new Key('test')))->scramble('id', '1234567'), (new Scrambler(new Key('other')))->scramble('id', '1234567'));
        self::assertNotSame((new Scrambler(new Key('test')))->scramble('id', '1234567'), (new Scrambler(new Key('test')))->scramble('phone', '1234567'));
    }

    /** All values of a form go in, so a single double would show. */
    #[TestWith([0, 9, '%d'])]
    #[TestWith([0, 99, '%02d'])]
    #[TestWith([0, 9999, '%04d'])]
    #[TestWith([0, 9999, 'A%02d-b%02d'])]
    public function test_different_values_stay_different(int $from, int $to, string $form): void
    {
        $scrambler = new Scrambler(new Key('test'));
        $results = [];
        foreach (range($from, $to) as $i) {
            $results[$scrambler->scramble('id', str_contains($form, '-') ? sprintf($form, intdiv($i, 100), $i % 100) : sprintf($form, $i))] = true;
        }

        self::assertCount($to - $from + 1, $results);
    }

    public function test_the_key_does_not_show_up_in_error_reports(): void
    {
        self::assertStringNotContainsString('geheim', print_r(new Key('geheim'), true));
    }
}
