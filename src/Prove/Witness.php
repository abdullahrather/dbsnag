<?php

declare(strict_types=1);

namespace Dbsnag\Prove;

use Dbsnag\Find\Kind;
use Dbsnag\Replace\Fake;

/** Sees every value that gets replaced, and recognises it when it stands somewhere in the finished copy. */
final class Witness
{
    /** Values are compared as words in small letters, so "0151-234 56" and "0151 23456" stay different, but not "Anna Berg" and "anna  BERG". */
    private const int WORDS = 8;

    private Memory $values;

    /** The first words, so that most texts need only one look for each word */
    private Memory $starts;

    /** @var array<int, true> how many words the values have */
    private array $lengths = [];

    /** @var array<string, array{all: int, same: int}> by kind: how many values came out as they went in */
    private array $counts = [];

    /** @var array<string, bool>|null what to confirm, and whether it was */
    private ?array $wanted = null;

    public function __construct()
    {
        $this->expect(0);
    }

    /** Makes room for about so many values. Has to be said before the first one. */
    public function expect(int $values): void
    {
        $this->values = new Memory($values);
        $this->starts = new Memory($values);
    }

    /** @param bool $isGuess whether it was only found in the middle of a text, where two words can look like a name without being one */
    public function saw(Kind $kind, string $before, string $after, bool $isGuess = false): void
    {
        // How a password was made stays, so it tells nothing.
        $words = self::words($kind === Kind::Secret ? substr($before, strlen(Fake::method($before))) : $before);
        $value = implode(' ', array_slice($words, 0, self::WORDS));
        $isTelling = self::isTelling($kind, $words) && ! ($isGuess && in_array($kind, [Kind::FullName, Kind::Street], true));
        if ($this->wanted !== null) {
            if (isset($this->wanted[$value]) && $isTelling) {
                $this->wanted[$value] = true;
            }

            return;
        }
        $this->counts[$kind->value] ??= ['all' => 0, 'same' => 0];
        $this->counts[$kind->value]['all']++;
        // Zeros stand for no value, and a single digit can come out the same by chance.
        $this->counts[$kind->value]['same'] += (int) ($before === $after && mb_strlen($before) > 2 && preg_match('/[1-9\p{L}]/u', $before) === 1);
        if ($isTelling) {
            $this->values->add($value);
            $this->starts->add($words[0]);
            $this->lengths[min(count($words), self::WORDS)] = true;
        }
    }

    /** @return array<string, array{all: int, same: int}> by kind */
    public function counts(): array
    {
        return $this->counts;
    }

    /** @return list<string> values in this text that were seen before. They still have to be confirmed. */
    public function recognise(string $text): array
    {
        $words = self::words($text);
        $found = [];
        foreach ($words as $i => $word) {
            if (! $this->starts->has($word)) {
                continue;
            }
            foreach (array_keys($this->lengths) as $length) {
                $value = implode(' ', array_slice($words, $i, $length));
                if ($i + $length <= count($words) && $this->values->has($value)) {
                    $found[] = $value;
                }
            }
        }

        return $found;
    }

    /**
     * From now on it only checks whether these values really come by again.
     *
     * @param  list<string>  $values
     */
    public function lookFor(array $values): void
    {
        $this->wanted = array_fill_keys($values, false);
    }

    public function isConfirmed(string $value): bool
    {
        return $this->wanted[$value] ?? false;
    }

    /**
     * Whether a value says enough on its own. "Winter" in a text about jackets is nobody's name, and a postcode or a
     * birthday stands for many people.
     *
     * @param  list<string>  $words
     */
    private static function isTelling(Kind $kind, array $words): bool
    {
        $text = implode('', $words);
        $digits = (int) preg_match_all('/\d/', $text);

        return $words !== [] && match ($kind) {
            Kind::Email => count($words) > 1,
            Kind::Phone, Kind::Iban, Kind::Card => $digits >= 7,
            Kind::FullName => count($words) > 1 && mb_strlen($text) >= 8,
            Kind::Street => count($words) > 1 && $digits > 0 && mb_strlen($text) >= 8,
            Kind::Username => mb_strlen($text) >= ($digits > 0 ? 6 : 10),
            Kind::Secret, Kind::IdNumber => $digits > 0 && mb_strlen($text) >= 10,
            default => false,
        };
    }

    /** @return list<string> */
    private static function words(string $text): array
    {
        preg_match_all('/[\p{L}\p{M}\p{N}]+/u', mb_strtolower(mb_scrub($text)), $words);

        return $words[0];
    }
}
