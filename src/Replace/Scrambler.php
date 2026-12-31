<?php

declare(strict_types=1);

namespace Dbsnag\Replace;

/**
 * Exchanges every digit for a digit and every letter for a letter, and leaves the rest: AB-1234 may become QK-8071.
 *
 * Two different values never become the same one, so a unique column stays unique. That is what the rounds are for: each
 * moves one half by an amount that depends only on the other half, so every round could be undone (a Feistel network).
 */
final readonly class Scrambler
{
    private const int ROUNDS = 8;

    public function __construct(private Key $key) {}

    public function scramble(string $purpose, string $value): string
    {
        $characters = str_split($value);
        $halves = [[], []];
        $layout = '';
        foreach ($characters as $i => $character) {
            [$first, $size] = self::alphabet($character);
            $layout .= $first === null ? $character : $first;
            if ($first !== null) {
                $halves[count($halves[0]) > count($halves[1]) ? 1 : 0][$i] = [ord($first), $size];
            }
        }
        for ($round = 0; $round < self::ROUNDS; $round++) {
            $other = implode('', array_map(static fn (int $i): string => $characters[$i], array_keys($halves[1 - $round % 2])));
            $half = $halves[$round % 2];
            if ($half === []) {
                continue;
            }
            // Two bytes for each character, so that no letter is much more likely than the others.
            $moves = $this->key->bytes("scramble $purpose $round", "$layout\0$other", 2 * count($half));
            $n = 0;
            foreach ($half as $i => [$first, $size]) {
                $move = 256 * ord($moves[$n++]) + ord($moves[$n++]);
                $characters[$i] = chr($first + (ord($characters[$i]) - $first + $move) % $size);
            }
        }

        return implode('', $characters);
    }

    /** @return array{string|null, int} the first character of its kind, and how many there are */
    private static function alphabet(string $character): array
    {
        return match (true) {
            $character >= '0' && $character <= '9' => ['0', 10],
            $character >= 'a' && $character <= 'z' => ['a', 26],
            $character >= 'A' && $character <= 'Z' => ['A', 26],
            default => [null, 0],
        };
    }
}
