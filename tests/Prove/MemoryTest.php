<?php

declare(strict_types=1);

namespace Dbsnag\Tests\Prove;

use Dbsnag\Prove\Memory;
use PHPUnit\Framework\TestCase;

final class MemoryTest extends TestCase
{
    public function test_it_knows_what_was_added_and_hardly_anything_else(): void
    {
        $memory = new Memory(400_000);
        $wrong = $forgotten = 0;
        for ($i = 0; $i < 400_000; $i++) {
            $memory->add("person $i");
        }
        for ($i = 0; $i < 400_000; $i++) {
            $forgotten += $memory->has("person $i") ? 0 : 1;
            $wrong += $memory->has("nobody $i") ? 1 : 0;
        }

        self::assertSame(0, $forgotten);
        self::assertLessThan(400, $wrong);
    }

    public function test_it_takes_little_space_for_a_small_database(): void
    {
        $before = memory_get_usage();
        $memory = new Memory(1000);

        self::assertFalse($memory->has('anna'));
        self::assertLessThan(1_000_000, memory_get_usage() - $before);
    }
}
