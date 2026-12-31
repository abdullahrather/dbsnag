<?php

declare(strict_types=1);

namespace Dbsnag\Replace;

use Dbsnag\Find\Hit;
use Dbsnag\Find\Kind;
use Dbsnag\Find\Names;
use Dbsnag\Find\Patterns;
use Dbsnag\Find\People;
use Dbsnag\Find\Streets;

/** Replaces the personal data inside longer texts, and knows the names of the people in this database. */
final class Texts
{
    /** Shorter ones, such as "Al" or "Max", are too often other words. */
    private const int NAME_LENGTH = 4;

    /** @var array<string, Kind> names in small letters */
    private array $known = [];

    public function __construct(private readonly Fake $fake) {}

    /** Learns a name that a column holds, so it is found in texts even when it is an unusual one. */
    public function learn(Kind $kind, string $name): void
    {
        preg_match_all('/\p{Lu}[\p{L}\p{M}]+/u', $name, $words);
        foreach ($words[0] as $i => $word) {
            if (mb_strlen($word) < self::NAME_LENGTH) {
                continue;
            }
            $isLast = $kind === Kind::LastName || ($kind === Kind::FullName && ($i > 0 xor str_contains($name, ',')));
            $this->known[Names::plain($word)] ??= $isLast ? Kind::LastName : Kind::FirstName;
        }
    }

    public function replace(string $text): string
    {
        $new = '';
        $done = 0;
        foreach ($this->hits($text) as $hit) {
            if ($hit->offset < $done) {
                continue;
            }
            $new .= substr($text, $done, $hit->offset - $done).$this->fake->value($hit->kind, $hit->text);
            $done = $hit->offset + strlen($hit->text);
        }

        return $new.substr($text, $done);
    }

    /** @return list<Hit> from left to right; of two that begin together, the longer one first */
    private function hits(string $text): array
    {
        $hits = [...Patterns::in($text), ...Streets::in($text), ...People::in($text), ...$this->names($text)];
        usort($hits, static fn (Hit $a, Hit $b): int => [$a->offset, -strlen($a->text)] <=> [$b->offset, -strlen($b->text)]);

        return $hits;
    }

    /** @return iterable<Hit> */
    private function names(string $text): iterable
    {
        if ($this->known === [] || ! mb_check_encoding($text, 'UTF-8')) {
            return;
        }
        preg_match_all('/(?<![\p{L}\p{N}@._\/-])\p{Lu}[\p{L}\p{M}]{3,}(?![\p{L}\p{N}@_])/u', $text, $words, PREG_OFFSET_CAPTURE);
        foreach ($words[0] as [$word, $offset]) {
            $kind = $this->known[Names::plain($word)] ?? null;
            if ($kind !== null) {
                yield new Hit($kind, $offset, $word);
            }
        }
    }
}
