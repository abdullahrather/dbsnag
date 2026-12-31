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

    /** Logins that are also words of applications. Replacing them would change rights and settings. */
    private const array ROLES = ['admin', 'administrator', 'author', 'client', 'contributor', 'customer', 'default', 'demo', 'editor', 'employee', 'guest', 'manager', 'member', 'moderator', 'operator', 'owner', 'public', 'root', 'staff', 'student', 'subscriber', 'supervisor', 'support', 'system', 'teacher', 'test', 'user', 'webmaster'];

    /** So many logins are kept, which takes about 20 MB. */
    private const int LOGINS = 500_000;

    /** @var array<string, Kind> names in small letters */
    private array $known = [];

    /** @var array<int, true> logins, as numbers made from them */
    private array $logins = [];

    public function __construct(private readonly Fake $fake) {}

    /** Learns a name or login that a column holds, so it is found in texts even when it is an unusual one. */
    public function learn(Kind $kind, string $name): void
    {
        if ($kind === Kind::Username) {
            if (mb_strlen($name) >= self::NAME_LENGTH && count($this->logins) < self::LOGINS && ! in_array(strtolower($name), self::ROLES, true)) {
                $this->logins[self::number($name)] = true;
            }

            return;
        }
        preg_match_all('/\p{Lu}[\p{L}\p{M}]+/u', $name, $words);
        foreach ($words[0] as $i => $word) {
            if (mb_strlen($word) < self::NAME_LENGTH) {
                continue;
            }
            $isLast = $kind === Kind::LastName || ($kind === Kind::FullName && ($i > 0 xor str_contains($name, ',')));
            $this->known[Names::plain($word)] ??= $isLast ? Kind::LastName : Kind::FirstName;
        }
    }

    /** @param list<Kind> $kinds what is known to stand in this column, so that unusual spellings of it count too */
    public function replace(string $text, array $kinds = []): string
    {
        // Many applications keep a login a second time, such as WordPress as the nickname.
        if ($this->logins !== [] && isset($this->logins[self::number($text)])) {
            return $this->fake->value(Kind::Username, $text);
        }
        $new = '';
        $done = 0;
        foreach ($this->hits($text, $kinds) as $hit) {
            if ($hit->offset < $done) {
                continue;
            }
            $new .= substr($text, $done, $hit->offset - $done).$this->fake->value($hit->kind, $hit->text, isGuess: true);
            $done = $hit->offset + strlen($hit->text);
        }

        return $new.substr($text, $done);
    }

    private static function number(string $login): int
    {
        /** @var array{1: int} $parts */
        $parts = unpack('J', hash('xxh3', $login, true));

        return $parts[1];
    }

    /**
     * @param  list<Kind>  $kinds
     * @return list<Hit> from left to right; of two that begin together, the longer one first
     */
    private function hits(string $text, array $kinds): array
    {
        $hits = [...Patterns::in($text), ...Streets::in($text), ...People::in($text), ...$this->names($text)];
        foreach ($this->loose($text, $kinds) as $loose) {
            foreach ($hits as $hit) {
                if ($loose->offset < $hit->offset + strlen($hit->text) && $hit->offset < $loose->offset + strlen($loose->text)) {
                    continue 2;
                }
            }
            $hits[] = $loose;
        }
        usort($hits, static fn (Hit $a, Hit $b): int => [$a->offset, -strlen($a->text)] <=> [$b->offset, -strlen($b->text)]);

        return $hits;
    }

    /**
     * @param  list<Kind>  $kinds
     * @return iterable<Hit>
     */
    private function loose(string $text, array $kinds): iterable
    {
        $text = mb_check_encoding($text, 'UTF-8') ? Patterns::withoutIds($text) : '';
        $word = "\p{Lu}[\p{L}\p{M}'’.-]*[\p{L}\p{M}.]";
        foreach ($kinds as $kind) {
            $pattern = match ($kind) {
                // Any seven digits or more, but no date
                Kind::Phone => '(?!(?:19|20)\d\d-\d\d-\d\d|\d\d?[.\/]\d\d?[.\/](?:19|20)\d\d)[+(]{0,2}\d(?:[ .\/()x-]{0,3}\d){6,16}',
                Kind::Street => "$word(?: $word){0,3},? \d{1,4}(?:[ ]?[a-zA-Z](?![\p{L}\p{N}]))?(?: ?[-\/] ?\d{1,4})?|\d{1,5}[a-zA-Z]?,? $word(?: $word){0,3}",
                Kind::FullName => "$word(?: $word){1,2}",
                default => null,
            };
            if ($pattern === null) {
                continue;
            }
            preg_match_all('/(?<![\p{L}\p{N}@_.\/-])(?:'.$pattern.')(?![\p{L}\p{N}@_])/u', $text, $matches, PREG_OFFSET_CAPTURE);
            foreach ($matches[0] as [$found, $offset]) {
                yield new Hit($kind, $offset, $found);
            }
        }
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
