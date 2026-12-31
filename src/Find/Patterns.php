<?php

declare(strict_types=1);

namespace Dbsnag\Find;

use Dbsnag\Problem;

/** Recognises personal data by how it is written, wherever it stands. Names and addresses have no such form. */
final class Patterns
{
    private const string EMAIL = "[\p{L}\p{N}](?:[\p{L}\p{N}!#$%&'*+\/=?^_`{|}~.-]{0,62}[\p{L}\p{N}_+-])?@(?:[\p{L}\p{N}](?:[\p{L}\p{N}-]{0,61}[\p{L}\p{N}])?\.)+\p{L}{2,24}";

    /** Lengths by country. Everything else that looks like an IBAN is none. */
    private const array IBAN_LENGTHS = [
        'AD' => 24, 'AE' => 23, 'AL' => 28, 'AT' => 20, 'AZ' => 28, 'BA' => 20, 'BE' => 16, 'BG' => 22, 'BH' => 22, 'BR' => 29, 'BY' => 28, 'CH' => 21, 'CR' => 22, 'CY' => 28, 'CZ' => 24,
        'DE' => 22, 'DK' => 18, 'DO' => 28, 'EE' => 20, 'EG' => 29, 'ES' => 24, 'FI' => 18, 'FO' => 18, 'FR' => 27, 'GB' => 22, 'GE' => 22, 'GI' => 23, 'GL' => 18, 'GR' => 27, 'GT' => 28,
        'HR' => 21, 'HU' => 28, 'IE' => 22, 'IL' => 23, 'IQ' => 23, 'IS' => 26, 'IT' => 27, 'JO' => 30, 'KW' => 30, 'KZ' => 20, 'LB' => 28, 'LC' => 32, 'LI' => 21, 'LT' => 20, 'LU' => 20,
        'LV' => 21, 'MC' => 27, 'MD' => 24, 'ME' => 22, 'MK' => 19, 'MR' => 27, 'MT' => 31, 'MU' => 30, 'NL' => 18, 'NO' => 15, 'PK' => 24, 'PL' => 28, 'PS' => 29, 'PT' => 25, 'QA' => 29,
        'RO' => 24, 'RS' => 22, 'SA' => 24, 'SC' => 31, 'SE' => 24, 'SI' => 19, 'SK' => 24, 'SM' => 27, 'TN' => 24, 'TR' => 26, 'UA' => 29, 'VA' => 22, 'VG' => 24, 'XK' => 20,
    ];

    /** What the whole value is, or null. */
    public static function whole(string $value): ?Kind
    {
        $value = trim($value);
        $hits = self::in($value);

        return count($hits) === 1 && $hits[0]->offset === 0 && strlen($hits[0]->text) === strlen($value) ? $hits[0]->kind : null;
    }

    /** @return list<Hit> everything found in the text, from left to right and without overlaps */
    public static function in(string $text): array
    {
        if ($text === '' || ! mb_check_encoding($text, 'UTF-8')) {
            return [];
        }
        $hits = [];
        foreach (self::candidates(self::withoutIds($text)) as $hit) {
            foreach ($hits as $other) {
                if ($hit->offset < $other->offset + strlen($other->text) && $other->offset < $hit->offset + strlen($hit->text)) {
                    continue 2;
                }
            }
            $hits[] = $hit;
        }
        usort($hits, static fn (Hit $a, Hit $b): int => $a->offset <=> $b->offset);

        return $hits;
    }

    /**
     * IDs made by a computer, such as 00684512-7563-b4ef-a826-0bda018fb8df, are random, and one in several thousand
     * looks like a phone number or a bank account. Letters take their place, so everything else stays where it is.
     */
    public static function withoutIds(string $text): string
    {
        return (string) preg_replace('/(?<![\p{L}\p{N}])[\da-f]{8}-(?:[\da-f]{4}-){3}[\da-f]{12}(?![\p{L}\p{N}]|[\w.+-]*@)/ui', str_repeat('x', 36), $text);
    }

    /** @return iterable<Hit> the most certain kinds first, because the first one wins where two overlap */
    private static function candidates(string $text): iterable
    {
        if (str_contains($text, '@')) {
            yield from self::matches(Kind::Email, '/(?<![\p{L}\p{N}._%+-])'.self::EMAIL.'(?![\p{L}\p{N}@-])/u', $text);
        }
        if (preg_match('/\d/', $text) !== 1) {
            return;
        }
        yield from self::ibans($text);
        yield from self::matches(Kind::Card, '/(?<![\p{L}\p{N}.,-])[2-6]\d{3}(?:[ -]?\d){9,15}(?![\p{L}\p{N}-]|[.,]\d)/u', $text, self::card(...));
        yield from self::matches(Kind::Ip, '/(?<![\p{L}\p{N}.:\/-])(?:\d{1,3}\.){3}\d{1,3}(?![\p{L}\p{N}]|\.\d)/u', $text, self::ip(...));
        yield from self::matches(Kind::Ip, '/(?<![\p{L}\p{N}:.])(?:[0-9a-f]{0,4}:){2,7}[0-9a-f]{0,4}(?![\p{L}\p{N}:])/ui', $text, self::ip(...));
        // With the country's code, or with a leading zero and written in groups. Bare digits could be anything.
        yield from self::matches(Kind::Phone, '/(?<![\p{L}\p{N}+.,\/-])(?:\+|00)[1-9]\d{0,2}[ .\/-]?(?:\(0?\)[ .-]?)?(?:\(\d{1,5}\)[ .-]?)?\d(?:[ .\/-]{0,3}\d){5,13}(?![\p{L}\p{N}])/u', $text, self::phone(...));
        yield from self::matches(Kind::Phone, '/(?<![\p{L}\p{N}+.,\/-])(?:\(0\d{1,5}\)[ .-]?|0\d{1,5}[ \/-]{1,3})\d(?:[ .\/-]?\d){4,10}(?![\p{L}\p{N}])/u', $text, self::phone(...));
        yield from self::matches(Kind::Phone, '/(?<![\p{L}\p{N}+.,\/-])(?:\([2-9]\d{2}\) ?|[2-9]\d{2}[.-])[2-9]\d{2}[.-]\d{4}(?![\p{L}\p{N}]|[.-]\d)/u', $text);
    }

    /** @return iterable<Hit> */
    private static function ibans(string $text): iterable
    {
        // The country says where it ends. The words behind it could belong to it as well: DE89 … 00 may be.
        foreach (self::matches(Kind::Iban, '/(?<![\p{L}\p{N}])[A-Z]{2}\d{2}(?=[ -]?[A-Z0-9]{2})/ui', $text) as $start) {
            $rest = (self::IBAN_LENGTHS[strtoupper(substr($start->text, 0, 2))] ?? 4) - 4;
            if ($rest > 0 && preg_match('/\G.{4}(?:[ -]?[A-Z0-9]){'.$rest.'}(?![\p{L}\p{N}])/ui', $text, $match, 0, $start->offset) === 1 && self::iban($match[0])) {
                yield new Hit(Kind::Iban, $start->offset, $match[0]);
            }
        }
    }

    /**
     * @param  (callable(string): bool)|null  $check
     * @return iterable<Hit>
     */
    private static function matches(Kind $kind, string $pattern, string $text, ?callable $check = null): iterable
    {
        if (preg_match_all($pattern, $text, $matches, PREG_OFFSET_CAPTURE) === false) {
            // Finding nothing would look like good news.
            throw new Problem("A text is too complicated to search for $kind->value: ".preg_last_error_msg());
        }
        foreach ($matches[0] as [$found, $offset]) {
            if ($check === null || $check($found)) {
                yield new Hit($kind, $offset, $found);
            }
        }
    }

    public static function iban(string $value): bool
    {
        $value = strtoupper((string) preg_replace('/[ -]/', '', $value));
        if ((self::IBAN_LENGTHS[substr($value, 0, 2)] ?? 0) !== strlen($value)) {
            return false;
        }
        $rest = 0;
        foreach (str_split(substr($value, 4).substr($value, 0, 4)) as $character) {
            $number = ctype_digit($character) ? (int) $character : ord($character) - 55;
            $rest = ($rest * ($number > 9 ? 100 : 10) + $number) % 97;
        }

        return $rest === 1;
    }

    /** The networks' beginnings and lengths, and the check digit. One in ten random numbers passes the check digit alone. */
    public static function card(string $value): bool
    {
        $digits = (string) preg_replace('/\D/', '', $value);
        if (preg_match('/^(?:4(?:\d{12}|\d{15}|\d{18})|5[1-5]\d{14}|2(?:22[1-9]|2[3-9]\d|[3-6]\d\d|7[01]\d|720)\d{12}|3[47]\d{13}|3(?:0[0-5]|[689]\d)\d{11}|35\d{14}|6(?:011|5\d\d|4[4-9]\d)\d{12}|(?:50|5[6-9]|6\d)\d{10,17})$/', $digits) !== 1) {
            return false;
        }
        $sum = 0;
        foreach (array_reverse(str_split($digits)) as $i => $digit) {
            $sum += $i % 2 === 1 ? array_sum(str_split((string) (2 * (int) $digit))) : (int) $digit;
        }

        return $sum % 10 === 0;
    }

    /** Without addresses that lead to no person: this computer, no address, and masks such as 255.255.255.0. */
    public static function ip(string $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_IP) !== false && preg_match('/^(?:0\.|127\.|255\.|::1?$)/', $value) !== 1;
    }

    private static function phone(string $value): bool
    {
        $digits = (string) preg_replace('/\D/', '', $value);

        // Not a date such as 01-02-2024 or 01/02/2024 10
        return strlen($digits) >= 7 && strlen($digits) <= 16 && preg_match('#^0?\d[./ -]\d{1,2}[./ -](?:19|20)\d{2}#', $value) !== 1;
    }
}
