<?php

declare(strict_types=1);

namespace Dbsnag\Prove;

/**
 * Remembers any number of texts in 32 MB, without keeping one of them: each text sets a few bits. What was added is
 * always known again. Very rarely, something else is taken for known as well, so hits have to be confirmed.
 */
final class Memory
{
    private const int BITS = 2 ** 28;

    private string $bits;

    public function __construct()
    {
        $this->bits = str_repeat("\0", intdiv(self::BITS, 8));
    }

    public function add(string $text): void
    {
        foreach (self::places($text) as $place) {
            $this->bits[$place >> 3] = chr((ord($this->bits[$place >> 3]) | 1 << ($place & 7)) & 255);
        }
    }

    public function has(string $text): bool
    {
        foreach (self::places($text) as $place) {
            if ((ord($this->bits[$place >> 3]) & 1 << ($place & 7)) === 0) {
                return false;
            }
        }

        return true;
    }

    /** @return iterable<int> */
    private static function places(string $text): iterable
    {
        $hash = hash('xxh128', $text);
        // Five independent numbers with 28 bits
        for ($i = 0; $i < 4; $i++) {
            yield (int) hexdec(substr($hash, 7 * $i, 7));
        }
        yield (int) hexdec(substr(hash('xxh64', $text), 0, 7));
    }
}
