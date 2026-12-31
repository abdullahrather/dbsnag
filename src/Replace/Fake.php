<?php

declare(strict_types=1);

namespace Dbsnag\Replace;

use Dbsnag\Find\Kind;
use Dbsnag\Find\Names;
use Dbsnag\Find\Patterns;
use Dbsnag\Prove\Witness;

/**
 * Makes up a value for a real one. The same person stays the same everywhere: the first name in the user table, in an
 * order and in "Berg, Anna" always becomes the same made-up one.
 *
 * Names are invented and no real ones, so nobody is hit by accident and a real name left in the copy stands out.
 */
final readonly class Fake
{
    private const array FIRST = [['Al', 'Bel', 'Cor', 'Dal', 'El', 'Fen', 'Gal', 'Hal', 'Il', 'Jor', 'Kel', 'Lor', 'Mal', 'Nel', 'Or', 'Pel', 'Quil', 'Ral', 'Sel', 'Tal', 'Ul', 'Vel', 'Wil', 'Yor', 'Zel'],
        ['a', 'e', 'i', 'o', 'u', 'an', 'en', 'in', 'on', 'ar'], ['dra', 'dric', 'fina', 'gor', 'lia', 'mira', 'mund', 'nor', 'phia', 'ric', 'ssa', 'thea', 'tris', 'vian', 'wyn', 'zar']];

    private const array LAST = [['Ambel', 'Brund', 'Carvel', 'Dorn', 'Elder', 'Fald', 'Grenn', 'Harl', 'Isen', 'Jarn', 'Kesten', 'Lind', 'Morv', 'Norr', 'Ostel', 'Pend', 'Quarn', 'Rosk', 'Silven', 'Thorn', 'Ulm', 'Varn', 'Weld', 'Yarn', 'Zorn'],
        ['a', 'e', 'er', 'en', 'in', 'o', 'ing', 'el'], ['bach', 'berg', 'by', 'dahl', 'feld', 'ford', 'gard', 'holm', 'ley', 'mark', 'mere', 'rick', 'stad', 'ström', 'thal', 'ton', 'wald', 'well', 'wick', 'worth']];

    private const array CITY = [['Alten', 'Birken', 'Clair', 'Dunkel', 'Eber', 'Fern', 'Glen', 'Hoch', 'Kings', 'Lang', 'Mittel', 'Nieder', 'Ober', 'Port', 'River', 'Stein', 'Tannen', 'Val', 'Winter', 'Zell'],
        ['a', 'e', 'o', 'er', 'en', 'in'], ['bourne', 'brück', 'burgh', 'dorf', 'hafen', 'ham', 'haven', 'mouth', 'münde', 'stedt', 'ville', 'wick']];

    private const array WORDS = ['lorem', 'ipsum', 'dolor', 'sit', 'amet', 'elit', 'sed', 'tempor', 'labore', 'magna', 'aliqua', 'enim', 'minim', 'veniam', 'quis', 'nisi', 'commodo', 'aute', 'irure', 'velit', 'esse', 'fugiat', 'nulla', 'sint', 'culpa', 'mollit', 'anim'];

    /** Said of a person in front of the name, and kept */
    private const string TITLES = '/^(?:(?:Mr|Mrs|Ms|Miss|Herr|Frau|Dr|Prof|Mme|M|Sr|Sra|Dott|Ing)\b\.? ?)+/ui';

    /** Country codes with one or two digits. All others have three. */
    private const string COUNTRY = '/^(?:1|7|2[07]|3[0-469]|4[013-9]|5[1-8]|6[0-6]|8[1246]|9[0-58])/';

    /** Where the ranges of whole numbers in MySQL end */
    private const array LIMITS = ['127', '255', '32767', '65535', '8388607', '16777215', '2147483647', '4294967295', '9223372036854775807'];

    /** Below zero they end one further, and only those with a sign count */
    private const array LIMITS_BELOW = ['128', '32768', '8388608', '2147483648', '9223372036854775808'];

    private Scrambler $scrambler;

    public function __construct(private Key $key, private ?Witness $witness = null)
    {
        $this->scrambler = new Scrambler($key);
    }

    /**
     * @param  int|null  $length  most characters the column takes
     * @param  bool  $unique  whether two people may not get the same one
     * @param  bool  $isGuess  whether it was only found in the middle of a text
     */
    public function value(Kind $kind, string $value, ?int $length = null, bool $unique = false, bool $isGuess = false): string
    {
        $fake = $this->make($kind, $value, $length, $unique);
        $this->witness?->saw($kind, $value, $fake, $isGuess);

        return $fake;
    }

    private function make(Kind $kind, string $value, ?int $length, bool $unique): string
    {
        if (trim($value) === '') {
            return $value;
        }
        $fake = match ($kind) {
            Kind::Email => $this->email($value, $length),
            Kind::Phone => $this->phone($value, $length),
            Kind::FirstName => $this->each($value, self::FIRST),
            Kind::LastName => $this->each($value, self::LAST),
            Kind::FullName => $this->fullName($value),
            Kind::Username => self::cut(strtolower($this->name(self::FIRST, $value)).$this->tag($value), $length, 10),
            Kind::Birthday => $this->birthday($value),
            Kind::Street => $this->street($value),
            Kind::City => $this->name(self::CITY, $value),
            Kind::Iban => $this->iban($value),
            Kind::Card => $this->card($value),
            Kind::Ip => $this->ip($value),
            Kind::Secret => $this->secret($value),
            Kind::Postcode, Kind::IdNumber => $this->scrambler->scramble($kind->value, $value),
        };
        // By chance, a short value can turn into itself. Unique ones may not be changed on their own, or two could become the same.
        for ($i = 0; $fake === $value && ! $unique && $i < 9 && preg_match('/[1-9\p{L}]/u', $value) === 1; $i++) {
            $fake = $this->scrambler->scramble("$kind->value again $i", $value);
        }
        if ($unique && in_array($kind, [Kind::FirstName, Kind::LastName, Kind::FullName, Kind::Street, Kind::City], true)) {
            return self::cut($fake.' '.$this->tag($value), $length, 10);
        }

        return self::cut($fake, $length, 0);
    }

    /** Exchanges every word and digit, and keeps only the form of the text and the tags of HTML. */
    public function filler(string $text, ?int $length = null): string
    {
        $n = 0;
        $new = (string) preg_replace_callback('~(</?(?:a|b|i|u|p|br|em|h[1-6]|hr|li|ol|ul|td|th|tr|div|img|pre|span|table|tbody|strong|blockquote)(?=[\s/>]))|\d|[\p{L}\p{M}]+|@~ui', function (array $match) use ($text, &$n): string {
            if (isset($match[1])) {
                return $match[0];
            }
            $n++;
            if (ctype_digit($match[0])) {
                return (string) $this->key->number('filler', "$n $text", 10);
            }
            $word = self::WORDS[$this->key->number('filler', "$n $text", count(self::WORDS))];

            // Without the @, nothing in it can be an address.
            return $match[0] === '@' ? ' ' : (preg_match('/^\p{Lu}/u', $match[0]) === 1 ? ucfirst($word) : $word);
        }, mb_scrub($text));

        return self::cut($new, $length, 0);
    }

    /** For columns that hold numbers. The number stays as long as it was, and in the range of every type that could hold it. */
    public function number(Kind $kind, string $value): string
    {
        $fake = $this->makeNumber($kind, $value);
        $this->witness?->saw($kind, $value, $fake);

        return $fake;
    }

    private function makeNumber(Kind $kind, string $value): string
    {
        if ($kind === Kind::Birthday && preg_match('/^(?:19|20)\d\d(?:\d{4})?$/', $value) === 1) {
            return $this->birthday($value);
        }
        if ($kind === Kind::Ip) {
            return (string) (10 * 2 ** 24 + $this->key->number('ip', $value, 2 ** 24));
        }

        if (preg_match('/^(-?)(\d)(\d+)(\.\d+)?$/', $value, $match) !== 1) {
            return $value;
        }
        // Scrambling a result once more until it fits still never makes two the same.
        $rest = $match[3];
        do {
            $rest = $this->scrambler->scramble("$kind->value $match[2]", $rest);
        } while (self::range($match[2].$rest, $match[1] === '-') !== self::range($match[2].$match[3], $match[1] === '-'));

        return "$match[1]$match[2]$rest".($match[4] ?? '');
    }

    /** Between which two limits a number lies. As text, because the largest ones don't fit into a PHP number. */
    private static function range(string $number, bool $isBelow): int
    {
        return count(array_filter($isBelow ? self::LIMITS_BELOW : self::LIMITS, static fn (string $limit): bool => [strlen($number), $number] > [strlen($limit), $limit]));
    }

    /** Shortens from the front of what may go, so the last characters, which make the value unique, stay. */
    private static function cut(string $value, ?int $length, int $keep): string
    {
        if ($length === null || mb_strlen($value) <= $length) {
            return $value;
        }

        return $length <= $keep ? mb_substr($value, -$length) : mb_substr($value, 0, $length - $keep).($keep === 0 ? '' : mb_substr($value, -$keep));
    }

    /** Ten characters that belong to this value alone: 50 bits, so even among a million values doubles are very unlikely. */
    private function tag(string $value): string
    {
        $tag = '';
        foreach (str_split($this->key->bytes('tag', $value, 10)) as $byte) {
            $tag .= 'abcdefghijkmnpqrstuvwxyz23456789'[ord($byte) % 32];
        }

        return $tag;
    }

    /** @param array{list<string>, list<string>, list<string>} $parts */
    private function name(array $parts, string $value): string
    {
        // JÜRGEN, Jürgen and Juergen are the same person.
        $value = Names::plain(trim($value));
        $name = '';
        foreach ($parts as $i => $choices) {
            $name .= $choices[$this->key->number($parts[0][0].$i, $value, max(1, count($choices)))];
        }

        return $name;
    }

    /**
     * Anna-Lena becomes two names as well.
     *
     * @param  array{list<string>, list<string>, list<string>}  $parts
     */
    private function each(string $value, array $parts): string
    {
        return self::likeCase($value, (string) preg_replace_callback('/[\p{L}\p{M}\p{N}\'’.]+/u', function (array $word) use ($parts): string {
            // They say nothing about a person.
            return preg_match('/^(?:von|vom|van|zu|zur|de|del|della|der|den|di|da|dos|du|la|le|ter|ten|af|bin|al|el)$/', $word[0]) === 1 ? $word[0] : $this->name($parts, $word[0]);
        }, mb_scrub($value)));
    }

    private function fullName(string $value): string
    {
        $value = mb_scrub(trim($value));
        $title = preg_match(self::TITLES, $value, $match) === 1 && strlen($match[0]) < strlen($value) ? $match[0] : '';
        $name = substr($value, strlen($title));
        if (preg_match('/^([^,]+),( ?)([^,]+)$/u', $name, $match) === 1) {
            return $title.$this->each($match[1], self::LAST).",$match[2]".$this->each($match[3], self::FIRST);
        }
        if (preg_match('/^(.+?) ((?:(?:von|vom|van|zu|zur|de|del|della|der|den|di|da|dos|du|la|le|ter|ten|af|bin|al|el) )*\S+)$/ui', $name, $match) === 1) {
            return $title.self::likeCase($name, $this->each($match[1], self::FIRST).' '.$this->each($match[2], self::LAST));
        }

        return $title.$this->each($name, self::LAST);
    }

    private static function likeCase(string $like, string $value): string
    {
        return match (true) {
            mb_strtoupper($like) === $like => mb_strtoupper($value),
            mb_strtolower($like) === $like => mb_strtolower($value),
            default => $value,
        };
    }

    /**
     * At example.com, .net or .org, which are reserved, so no message can reach anybody. A narrow column gets the ending
     * .test, which is reserved too: cut off, example.com would become example.co, and that one is real.
     */
    private function email(string $value, ?int $length): string
    {
        $value = mb_strtolower(trim($value));
        $domain = '@example.'.['com', 'net', 'org'][$this->key->number('domain', $value, 3)];
        if ($length !== null && $length < strlen($domain) + 10) {
            return $length < 9 ? self::cut($this->tag($value), $length, 10) : self::cut($this->tag($value), $length - 7, 10).'@a.test';
        }
        $local = Names::plain($this->name(self::FIRST, $value).'.'.$this->name(self::LAST, $value)).'.'.$this->tag($value);

        return self::cut($local, $length === null ? null : $length - strlen($domain), 10).$domain;
    }

    /** With a zero behind the country's code, or two in front: numbers nobody can have, so no call or message arrives. */
    private function phone(string $value, ?int $length): string
    {
        if (preg_match('/^(\s*(?:\+|00)[ (]*)(\d.*)$/s', $value, $match) === 1) {
            $code = substr($match[2], 0, preg_match(self::COUNTRY, $match[2], $known) === 1 ? strlen($known[0]) : 3);
            $start = $match[1].$code;
            $zeros = '0';
        } else {
            $start = '';
            $zeros = '00';
        }
        $rest = $this->scrambler->scramble('phone', substr($value, strlen($start)));
        $at = strcspn($rest, '0123456789');
        // Without room for more, the zeros take the place of digits.
        $over = $length === null ? 0 : max(0, mb_strlen($value) + strlen($zeros) - $length);

        return $start.substr($rest, 0, $at).$zeros.substr($rest, $at + $over);
    }

    /** Up to half a year earlier or later, so ages stay about right. */
    private function birthday(string $value): string
    {
        if (preg_match('/^\P{L}*$/u', $value) === 1 && preg_match('/[1-9]/', $value) !== 1) {
            return $value; // 0000-00-00 is no birthday
        }
        foreach (['Y-m-d' => '/^\d{4}-\d\d-\d\d/', 'd.m.Y' => '/^\d\d\.\d\d\.\d{4}/', 'd/m/Y' => '#^\d\d/\d\d/\d{4}#', 'm/d/Y' => '#^\d\d/\d\d/\d{4}#', 'Ymd' => '/^(?:19|20)\d{6}$/'] as $form => $pattern) {
            if (preg_match($pattern, $value, $match) !== 1) {
                continue;
            }
            $date = \DateTimeImmutable::createFromFormat("!$form", $match[0]);
            if ($date === false || $date->format($form) !== $match[0]) {
                continue;
            }
            $days = 1 + $this->key->number('birthday', $date->format('Y-m-d'), 182);
            $sign = $this->key->number('earlier', $date->format('Y-m-d'), 2) === 0 ? '-' : '+';

            return $date->modify("$sign$days days")->format($form).substr($value, strlen($match[0]));
        }
        if (preg_match('/^(?:19|20)\d\d$/', $value) === 1) {
            return (string) ((int) $value + [-2, -1, 1, 2][$this->key->number('year', $value, 4)]);
        }

        return $this->scrambler->scramble('birthday', $value);
    }

    private function street(string $value): string
    {
        $value = Names::plain(trim($value));
        $name = $this->name(self::LAST, $value);
        $number = 1 + $this->key->number('house', $value, 180);

        return match (true) {
            preg_match('/^\d/', $value) === 1 => "$number $name Street",
            preg_match('/\d/', $value) === 1 => "{$name}weg $number",
            preg_match('/\p{L}/u', $value) === 1 => "{$name}weg",
            default => $this->scrambler->scramble('house', $value),
        };
    }

    private function iban(string $value): string
    {
        $plain = (string) preg_replace('/[^a-zA-Z0-9]/', '', $value);
        if (! Patterns::iban($plain)) {
            return $this->scrambler->scramble('iban', $value);
        }
        $country = strtoupper(substr($plain, 0, 2));
        $account = $this->scrambler->scramble("iban $country", strtoupper(substr($plain, 4)));
        for ($check = 2; $check < 99 && ! Patterns::iban(sprintf('%s%02d%s', $country, $check, $account)); $check++);

        return self::fill($value, sprintf('%s%02d%s', $country, $check, $account));
    }

    /** Begins with 400000, which belongs to no bank and is known for test cards. */
    private function card(string $value): string
    {
        $digits = (string) preg_replace('/\D/', '', $value);
        if (strlen($digits) < 13) {
            return $this->scrambler->scramble('card', $value);
        }
        $made = '400000'.str_pad((string) $this->key->number('card', $digits, 10 ** min(12, strlen($digits) - 7)), strlen($digits) - 7, '0', STR_PAD_LEFT);
        $sum = 0;
        foreach (array_reverse(str_split($made)) as $i => $digit) {
            $sum += $i % 2 === 0 ? array_sum(str_split((string) (2 * (int) $digit))) : (int) $digit;
        }

        return self::fill($value, $made.(10 - $sum % 10) % 10);
    }

    /** In ranges that lead to no computer outside: 10.0.0.0/8 and 2001:db8::/32. */
    private function ip(string $value): string
    {
        $address = trim($value);
        // The size of a network, as in 192.168.1.7/24
        if (preg_match('~^([\da-f.:]+)(/\d{1,3})$~i', $address, $parts) === 1 && filter_var($parts[1], FILTER_VALIDATE_IP) !== false) {
            return $this->ip($parts[1]).$parts[2];
        }
        $bytes = $this->key->bytes('ip', $address, 12);

        return match (true) {
            filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false => (string) inet_ntop("\x0a".substr($bytes, 0, 3)),
            filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false => (string) inet_ntop("\x20\x01\x0d\xb8".$bytes),
            strlen($value) === 4 => "\x0a".substr($bytes, 0, 3),
            strlen($value) === 16 => "\x20\x01\x0d\xb8".$bytes,
            default => $this->scrambler->scramble('ip', $value),
        };
    }

    /** A password's method, such as $2y$10$, stays, so an application can still read the field. No password fits it. */
    private function secret(string $value): string
    {
        if (! mb_check_encoding($value, 'UTF-8')) {
            return $this->key->bytes('secret', $value, max(1, strlen($value)));
        }
        $method = self::method($value);

        return $method.$this->scrambler->scramble('secret', substr($value, strlen($method)));
    }

    /** What stays of a password: how it was made, such as $argon2id$v=19$m=65536,t=3,p=4$ */
    public static function method(string $value): string
    {
        return preg_match('/^\$[a-z0-9-]+\$(?:[a-z0-9=,]+\$)*/', $value, $match) === 1 ? $match[0] : '';
    }

    /** Puts characters where the letters and digits were, so gaps stay: DE89 3704 … */
    private static function fill(string $form, string $characters): string
    {
        $i = 0;

        return (string) preg_replace_callback('/[a-zA-Z0-9]/', static function () use ($characters, &$i): string {
            return $characters[$i++] ?? '';
        }, $form);
    }
}
