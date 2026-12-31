<?php

declare(strict_types=1);

namespace Dbsnag\Find;

/** Counts what the values of one column or JSON field look like, and draws the conclusion. Keeps no value. */
final class Place
{
    /** Addresses of a job and not of a person */
    private const string ROLE = '/^(?:info|contact|kontakt|office|support|help|service|sales|shop|admin|webmaster|postmaster|no-?reply|mail|hello|team|billing|orders?|newsletter|marketing|press|jobs)\d*@/i';

    /** Longer ones are texts and no names */
    private const int NAME_LENGTH = 100;

    private int $count = 0;

    /** @var array<string, true> hashes of the first different values */
    private array $different = [];

    /** @var array<string, int> by kind */
    private array $whole = [];

    /** @var array<string, int> by kind */
    private array $inside = [];

    private int $roles = 0;

    private int $words = 0;

    private int $numbers = 0;

    /** @param Kind|null $named what the name says */
    public function __construct(private readonly string $table, private readonly string $column, private readonly ?Kind $named, private readonly Shape $shape) {}

    public function add(string $value): void
    {
        $value = trim($value);
        if ($value === '') {
            return;
        }
        $this->count++;
        $this->shape->add($value);
        $this->words += 1 + substr_count($value, ' ');
        $this->numbers += (int) (preg_match_all('/\d/', $value) >= 4);
        if (count($this->different) < 10) {
            $this->different[hash('xxh128', $value)] = true;
        }
        $kind = Patterns::whole($value);
        if ($kind !== null) {
            $this->whole[$kind->value] = ($this->whole[$kind->value] ?? 0) + 1;
            $this->roles += $kind === Kind::Email ? (int) preg_match(self::ROLE, $value) : 0;

            return;
        }
        // Many companies carry somebody's name. In a longer text a company says nothing about the names beside it.
        $company = strlen($value) <= self::NAME_LENGTH && People::isCompany($value);
        if (strlen($value) <= self::NAME_LENGTH && ! $company) {
            foreach ([Kind::FullName->value => People::isFull(...), Kind::FirstName->value => People::isFirst(...), Kind::LastName->value => People::isLast(...), Kind::Street->value => Streets::is(...)] as $name => $is) {
                if ($is($value)) {
                    $this->whole[$name] = ($this->whole[$name] ?? 0) + 1;
                }
            }
        }
        $kinds = [];
        foreach ([...Patterns::in($value), ...$company ? [] : People::in($value), ...Streets::in($value)] as $hit) {
            $kinds[$hit->kind->value] = true;
        }
        foreach (array_keys($kinds) as $name) {
            $this->inside[$name] = ($this->inside[$name] ?? 0) + 1;
        }
    }

    /** For values that are no texts: no search in them, only a look at what they are */
    public function see(string $value): void
    {
        $this->shape->add($value);
    }

    /** @param list<Finding> $findings what was found in this place */
    public function question(?string $path, array $findings, bool $isPart): ?Question
    {
        $reason = $this->shape->question($findings, $isPart);

        return $reason === null ? null : new Question($this->table, $this->column, $path, $reason);
    }

    /** @return list<Finding> */
    public function findings(?string $path): array
    {
        $make = fn (Kind $kind, Certainty $certainty, string $reason, bool $inside = false): Finding => new Finding($this->table, $this->column, $path, $kind, $certainty, $inside, $reason);

        foreach ([Kind::Email, Kind::Iban, Kind::Card, Kind::Phone, Kind::Ip] as $kind) {
            $share = $this->share($kind);
            if ($share < ($this->isShort($kind) ? 0.1 : 0.5)) {
                continue;
            }
            $certainty = match (true) {
                $kind === Kind::Email && $this->roles === $this->whole[$kind->value] => Certainty::Possible,
                $kind === Kind::Ip && $this->named !== Kind::Ip && stripos($this->column, 'version') !== false => Certainty::Possible,
                $share >= 0.9 || $this->named === $kind => Certainty::Sure,
                default => Certainty::Likely,
            };

            return [$make($kind, $certainty, $this->percent($share).' of the values look like it')];
        }
        if ($this->named !== null) {
            return [$make($this->named, ...$this->byName($this->named))];
        }
        // One or two values that happen to be names, such as a status "Max", say nothing about a column.
        foreach (count($this->different) < 3 ? [] : [[Kind::Street, $this->isShort(Kind::Street) ? 0.1 : 0.4], [Kind::FullName, $this->isShort(Kind::FullName) ? 0.2 : 0.4], [Kind::FirstName, 0.5], [Kind::LastName, 0.4]] as [$kind, $least]) {
            if ($this->share($kind) >= $least) {
                return [$make($kind, Certainty::Likely, $this->percent($this->share($kind)).' of the values look like it')];
            }
        }

        $findings = [];
        foreach ([Kind::Email, Kind::Iban, Kind::Card, Kind::Phone, Kind::Ip, Kind::Street, Kind::FullName] as $kind) {
            // The few values that are one as a whole stand among others, so they count here too.
            $number = ($this->inside[$kind->value] ?? 0) + (in_array($kind, [Kind::FullName, Kind::Street], true) ? 0 : $this->whole[$kind->value] ?? 0);
            if ($number > 0) {
                $findings[] = $make($kind, match ($kind) {
                    Kind::Email, Kind::Iban, Kind::Card => Certainty::Sure,
                    // A few names among short values are those of companies, products or places.
                    Kind::FullName => $number > 1 && ! $this->isShort(Kind::FullName) ? Certainty::Likely : Certainty::Possible,
                    default => Certainty::Likely,
                }, "$number of $this->count values contain it", true);
            }
        }

        return $findings;
    }

    /** Beside first names, a column of single words with some last names among them holds last names, just unusual ones. */
    public function lastNames(): ?Finding
    {
        return $this->named === null && count($this->different) >= 3 && $this->words < 1.5 * $this->count && $this->share(Kind::LastName) >= 0.05
            ? new Finding($this->table, $this->column, null, Kind::LastName, Certainty::Likely, false, 'stands beside first names, and '.$this->percent($this->share(Kind::LastName)).' of the values look like it')
            : null;
    }

    /**
     * Values and no texts. When some of them are phone numbers, the others are too, only written in another way. Short
     * notes are told apart by the different things that stand in them.
     */
    private function isShort(Kind $kind): bool
    {
        foreach ([Kind::Email, Kind::Phone, Kind::Iban, Kind::Card, Kind::Ip] as $other) {
            if ($other !== $kind && isset($this->inside[$other->value])) {
                return false;
            }
        }

        return $this->words <= 6 * $this->count;
    }

    /** @return array{Certainty, string} */
    private function byName(Kind $kind): array
    {
        if ($this->count === 0) {
            return [Certainty::Likely, 'the name says so, no text to check'];
        }
        $share = $this->share($kind);

        return match (true) {
            // These have a form, so a column without a single one holds something else.
            in_array($kind, [Kind::Email, Kind::Ip], true) && $share === 0.0 && ! isset($this->inside[$kind->value]) => [Certainty::Possible, 'the name says so, but no value looks like it'],
            // birth_place is no birthday.
            in_array($kind, [Kind::Birthday, Kind::Phone, Kind::Iban, Kind::Card], true) && $this->numbers < 0.5 * $this->count => [Certainty::Possible, 'the name says so, but the values don\'t look like it'],
            $share >= 0.2 => [Certainty::Sure, 'the name says so, and '.$this->percent($share).' of the values look like it'],
            default => [Certainty::Likely, 'the name says so'],
        };
    }

    private function share(Kind $kind): float
    {
        return $this->count === 0 ? 0.0 : ($this->whole[$kind->value] ?? 0) / $this->count;
    }

    private function percent(float $share): string
    {
        return floor($share * 100).' %';
    }
}
