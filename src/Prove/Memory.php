<?php

declare(strict_types=1);

namespace Dbsnag\Prove;

/**
 * Remembers many texts in little space, without keeping one of them: each text sets a few bits. What was added is
 * always known again. Rarely, something else is taken for known as well, so hits have to be confirmed.
 */
final class Memory
{
    /** So many bits for each text keep mistakes below one in a thousand. */
    private const int EACH = 20;

    /** From 512 KB to 512 MB, which is enough for 200 million texts. With more of them, there are only more hits to confirm. */
    private const int SMALLEST = 2 ** 22;

    private const int LARGEST = 2 ** 32;

    private readonly int $last;

    private string $bits;

    /** @param int $texts about how many there will be */
    public function __construct(int $texts)
    {
        for ($size = self::SMALLEST; $size < self::LARGEST && $size < self::EACH * $texts; $size *= 2);
        $this->last = $size - 1;
        $this->bits = str_repeat("\0", intdiv($size, 8));
    }

    public function add(string $text): void
    {
        foreach ($this->places($text) as $place) {
            $this->bits[$place >> 3] = chr((ord($this->bits[$place >> 3]) | 1 << ($place & 7)) & 255);
        }
    }

    public function has(string $text): bool
    {
        foreach ($this->places($text) as $place) {
            if ((ord($this->bits[$place >> 3]) & 1 << ($place & 7)) === 0) {
                return false;
            }
        }

        return true;
    }

    /** @return iterable<int> */
    private function places(string $text): iterable
    {
        $hash = hash('xxh128', $text).hash('xxh64', $text);
        // Five independent numbers with 32 bits
        for ($i = 0; $i < 5; $i++) {
            yield (int) hexdec(substr($hash, 8 * $i, 8)) & $this->last;
        }
    }
}
