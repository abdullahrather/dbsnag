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
            $alphabet = self::alphabet($character);
            $layout .= $alphabet === null ? $character : $alphabet[0];
            if ($alphabet !== null) {
                $halves[count($halves[0]) > count($halves[1]) ? 1 : 0][$i] = $alphabet;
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
            foreach ($half as $i => $alphabet) {
                $move = 256 * ord($moves[$n++]) + ord($moves[$n++]);
                $characters[$i] = $alphabet[((int) strpos($alphabet, $characters[$i]) + $move) % strlen($alphabet)];
            }
        }

        return implode('', $characters);
    }

    /** @return non-empty-string|null all characters of the same kind */
    private static function alphabet(string $character): ?string
    {
        foreach (['0123456789', 'abcdefghijklmnopqrstuvwxyz', 'ABCDEFGHIJKLMNOPQRSTUVWXYZ'] as $alphabet) {
            if ($character !== '' && str_contains($alphabet, $character)) {
                return $alphabet;
            }
        }

        return null;
    }
}
