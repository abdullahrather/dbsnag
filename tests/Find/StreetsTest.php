<?php

declare(strict_types=1);

namespace Dbsnag\Tests\Find;

use Dbsnag\Find\Hit;
use Dbsnag\Find\Streets;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class StreetsTest extends TestCase
{
    #[TestWith(['Lindenweg 12'])]
    #[TestWith(['Lange Straße 5a'])]
    #[TestWith(['Karl-Marx-Allee 7-9'])]
    #[TestWith(['Birkenstr. 3'])]
    #[TestWith(['Mill Lane 44'])]
    #[TestWith(["12 St. Mary's Road"])]
    #[TestWith(['1200 Old Oak Blvd.'])]
    #[TestWith(['3 Orchard Drive'])]
    #[TestWith(['Theodor-Heuss-Ring 5'])]
    #[TestWith(['Via Garibaldi 7'])]
    #[TestWith(['Calle de Alcalá, 20'])]
    #[TestWith(['12 bis, rue de la Paix'])]
    #[TestWith(['Keizersgracht 100'])]
    #[TestWith(['ul. Długa 5'])]
    #[TestWith(['LINDENWEG 12'])]
    #[TestWith(['Lindenweg 12, Tübingen'])]
    public function test_streets(string $value): void
    {
        self::assertTrue(Streets::is($value));
    }

    #[TestWith([''])]
    #[TestWith(['Desk lamp model 12'])]
    #[TestWith(['Lindenweg'])]
    #[TestWith(['sent via order 5'])]
    #[TestWith(['Order 12 is on its way'])]
    #[TestWith(['Boxring'])]
    #[TestWith(['Python Drive 3'])]
    #[TestWith(['Chapter Court 2'])]
    #[TestWith(['Gold Ring 12'])]
    #[TestWith(["\xff Lindenweg 12"])]
    public function test_other_values(string $value): void
    {
        self::assertFalse(Streets::is($value));
        self::assertSame([], Streets::in($value));
    }

    public function test_inside_a_text(): void
    {
        $text = 'Bitte an den Lindenweg 12 liefern, or to 4 Mill Lane please';

        self::assertSame([['Lindenweg 12', 13], ['4 Mill Lane', 41]], array_map(static fn (Hit $hit): array => [$hit->text, $hit->offset], Streets::in($text)));
    }
}
