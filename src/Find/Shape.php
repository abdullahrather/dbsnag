<?php

declare(strict_types=1);

namespace Dbsnag\Find;

use Dbsnag\Column;

/**
 * Decides whether a column in which nothing was found can hold no personal data, or whether a person has to say so. No
 * search knows every name of a column, so what isn't plainly harmless gets asked. Keeps no value.
 */
final class Shape
{
    /** Up to this many different values, each of them often, are a choice from a list, such as a status. */
    private const int CHOICES = 20;

    private const int OFTEN = 10;

    /** From this many values on, long texts without a single name, address or number in them count as harmless. */
    private const int MANY = 50;

    /** Numbers, times, colours, languages, types of files, codes with up to three letters, and IDs made by a computer */
    private const string MACHINE = '~^(?:[+-]?\d{1,4}|[+-]?\d+[.,]\d+|\d{4}-\d\d-\d\d[ T]\d\d:\d\d(?::\d\d)?\S*|\d\d:\d\d(?::\d\d)?|\#[\da-f]{3,8}|[a-z]{2,3}[_-][a-z]{2}|(?:application|audio|font|image|text|video)/[\w.+-]+|[a-z]{1,3}|[\da-f]{8}-(?:[\da-f]{4}-){3}[\da-f]{12})$~i';

    private const array DATES = ['date', 'datetime', 'timestamp'];

    private const array NUMBERS = ['int', 'bigint', 'mediumint', 'decimal'];

    private const array PLACES = ['geometry', 'point', 'linestring', 'polygon', 'multipoint', 'multilinestring', 'multipolygon', 'geomcollection', 'geometrycollection', 'inet4', 'inet6', 'other'];

    private int $count = 0;

    private int $words = 0;

    private int $machine = 0;

    private int $long = 0;

    private int $bytes = 0;

    private bool $isLater = false;

    private bool $hasTime = false;

    /** @var array<string, true> hashes of the first different values */
    private array $different = [];

    private string $example = '';

    /** @param bool $isKey whether it only numbers the rows or points to another table */
    public function __construct(private readonly Column $column, private readonly bool $isKey) {}

    /** Whether the values have to be read, although there is no text to search in them */
    public static function wants(Column $column): bool
    {
        return in_array($column->type, [...self::DATES, ...self::NUMBERS], true);
    }

    public function add(string $value): void
    {
        $this->count++;
        if (! mb_check_encoding($value, 'UTF-8')) {
            $this->bytes++;

            return;
        }
        $this->words += 1 + substr_count($value, ' ');
        $this->machine += (int) preg_match(self::MACHINE, $value);
        $this->long += (int) preg_match('/^-?\d{5,}$/', $value);
        $this->isLater = $this->isLater || (preg_match('/^\d{4}-/', $value) === 1 && $value > date('Y-m-d', time() + 86_400));
        $this->hasTime = $this->hasTime || (preg_match('/ (\d\d:\d\d:\d\d)/', $value, $time) === 1 && $time[1] !== '00:00:00');
        if (count($this->different) <= self::CHOICES) {
            $this->different[hash('xxh128', $value)] = true;
        }
        if ($this->example === '') {
            $this->example = self::mask($value);
        }
    }

    /**
     * @param  list<Finding>  $findings  what was found in this place
     * @param  bool  $isPart  whether only a part of the rows was looked at
     * @return string|null why it has to be asked, or null when the place is harmless or gets replaced as a whole
     */
    public function question(array $findings, bool $isPart): ?string
    {
        foreach ($findings as $finding) {
            if (! $finding->inside && $finding->certainty !== Certainty::Possible) {
                return null;
            }
        }
        // The database works these out from other columns, which are asked themselves.
        if ($this->isKey || $this->column->generated) {
            return null;
        }
        if ($findings !== [] && $this->words <= 6 * $this->count) {
            if (! $findings[0]->inside) {
                return "may be {$findings[0]->kind->value}: {$findings[0]->reason}, such as $this->example";
            }

            return "{$findings[0]->kind->value} in some of the values, the others are unclear, such as $this->example";
        }
        if (in_array($this->column->type, self::PLACES, true)) {
            return 'holds values of the type '.($this->column->native ?? $this->column->type).", which dbsnag can't judge";
        }
        if ($this->count === 0) {
            return $isPart && $this->column->isText() ? 'empty in all rows looked at' : null;
        }
        if (in_array($this->column->type, self::DATES, true)) {
            return $this->isLater || $this->hasTime || Names::isEvent($this->column) ? null : 'dates that could be birthdays';
        }
        if (in_array($this->column->type, self::NUMBERS, true)) {
            return $this->long < 0.8 * $this->count || Names::isEvent($this->column) ? null : 'long numbers';
        }
        if ($this->bytes > 0) {
            return Names::isTechnical($this->column) ? null : 'files or other data that can\'t be searched';
        }

        return match (true) {
            // No search finds every spelling of a name or a street in the middle of a text.
            $findings !== [] => 'longer texts with '.implode(', ', array_unique(array_map(static fn (Finding $finding): string => $finding->kind->value, $findings))).' in them, where an unusual spelling can go unnoticed',
            $this->machine === $this->count, Names::isTechnical($this->column) => null,
            count($this->different) <= self::CHOICES && $this->count >= self::OFTEN * count($this->different) => null,
            $this->words > 6 * $this->count && $this->count >= self::MANY => null,
            default => "nothing recognised, such as $this->example",
        };
    }

    /** Shows what a value is made of without showing it: "Anna Berg 7" becomes "Xxxx Xxxx 9". */
    private static function mask(string $value): string
    {
        $mask = (string) preg_replace(['/\p{Lu}/u', '/[^\P{L}X]/u', '/\p{N}/u', '/[\p{C}\p{Z}]+/u'], ['X', 'x', '9', ' '], mb_substr($value, 0, 40));

        return '"'.$mask.(mb_strlen($value) > 40 ? '…' : '').'"';
    }
}
