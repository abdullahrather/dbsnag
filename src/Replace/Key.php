<?php

declare(strict_types=1);

namespace Dbsnag\Replace;

use SensitiveParameter;

/**
 * Turns a value into numbers that look random, but are the same for the same value. Without the key nobody can work out
 * which value a made-up one stands for, so a new key is made for every copy and thrown away.
 */
final readonly class Key
{
    public function __construct(#[SensitiveParameter] private string $secret) {}

    public static function random(): self
    {
        return new self(random_bytes(32));
    }

    /** @param int<1, max> $length */
    public function bytes(string $purpose, string $value, int $length): string
    {
        $bytes = '';
        for ($i = 0; strlen($bytes) < $length; $i++) {
            $bytes .= hash_hmac('sha256', strlen($purpose).":$purpose$i:$value", $this->secret, true);
        }

        return substr($bytes, 0, $length);
    }

    /**
     * @param  positive-int  $below
     * @return non-negative-int
     */
    public function number(string $purpose, string $value, int $below): int
    {
        /** @var array{1: int} $parts */
        $parts = unpack('J', "\0".$this->bytes($purpose, $value, 7));

        return max(0, $parts[1] % $below);
    }

    /** @return array<string, string> what var_dump and error reports show */
    public function __debugInfo(): array
    {
        return ['secret' => '(hidden)'];
    }
}
