<?php

declare(strict_types=1);

namespace Dbsnag\Tests\Find;

use Dbsnag\Find\Hit;
use Dbsnag\Find\People;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class PeopleTest extends TestCase
{
    #[TestWith(['Anna'])]
    #[TestWith(['ANNA'])]
    #[TestWith(['anna'])]
    #[TestWith(['Anna-Lena'])]
    #[TestWith(['Anna Lena'])]
    #[TestWith(['Jürgen'])]
    #[TestWith(['Juergen'])]
    public function test_first_names(string $value): void
    {
        self::assertTrue(People::isFirst($value));
    }

    public function test_a_full_name_is_no_first_name(): void
    {
        self::assertFalse(People::isFirst('Anna Schmidt'));
    }

    #[TestWith(['Schmidt'])]
    #[TestWith(['Müller-Falkenrath'])]
    #[TestWith(['de Silva'])]
    #[TestWith(['WEBER'])]
    public function test_last_names(string $value): void
    {
        self::assertTrue(People::isLast($value));
    }

    #[TestWith(['Marlene Falkenrath'])]
    #[TestWith(['Nobuhle Schmidt'])]
    #[TestWith(['Dr. Anna M. van der Achterberg'])]
    #[TestWith(['Falkenrath, Marlene'])]
    #[TestWith(['Frau Greta Okonjo'])]
    #[TestWith(['MARLENE FALKENRATH'])]
    #[TestWith(["Sean O'Neill"])]
    public function test_full_names(string $value): void
    {
        self::assertTrue(People::isFull($value));
    }

    #[TestWith([''])]
    #[TestWith(['Desk lamp'])]
    #[TestWith(['Anna'])]
    #[TestWith(['Anna 12'])]
    #[TestWith(['New York'])]
    #[TestWith(['Anna went home with her two old dogs'])]
    #[TestWith(["\xff\xfe Anna"])]
    public function test_other_values_are_no_names(string $value): void
    {
        self::assertFalse(People::isFull($value));
        self::assertSame([], People::in($value));
    }

    public function test_names_inside_a_text(): void
    {
        $text = 'Übergabe an Marlene Falkenrath, danach Tobias van der Achterberg anrufen. Desk Lamp for Anna.';

        self::assertEquals([['Marlene Falkenrath', 13], ['Tobias van der Achterberg', 40]], array_map(static fn (Hit $hit): array => [$hit->text, $hit->offset], People::in($text)));
    }

    #[TestWith(['Call Anna Berg tomorrow', 'Anna Berg'])]
    #[TestWith(['Dear Marlene Falkenrath, thanks', 'Marlene Falkenrath'])]
    #[TestWith(['ask Anna Lena Falkenrath', 'Anna Lena Falkenrath'])]
    #[TestWith(['ask Anna M. Falkenrath', 'Anna M. Falkenrath'])]
    public function test_the_words_around_a_name_do_not_matter(string $text, string $name): void
    {
        self::assertSame([$name], array_map(static fn (Hit $hit): string => $hit->text, People::in($text)));
    }

    public function test_an_initial_is_no_last_name(): void
    {
        self::assertSame([], People::in('Anna M. went home'));
    }

    public function test_a_short_last_name_is_no_company(): void
    {
        self::assertFalse(People::isCompany('Pedro Sa'));
        self::assertFalse(People::isCompany('PEDRO SA'));
        self::assertTrue(People::isCompany('PEDRO GMBH & SONS'));
        self::assertTrue(People::isCompany('Pedro SA'));
        self::assertTrue(People::isCompany('Berg & sons'));
    }

    public function test_an_address_is_no_name(): void
    {
        self::assertSame([], People::in('see https://example.org/Anna Berg_1 or Anna.Berg@example.org'));
    }
}
