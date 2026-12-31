<?php

declare(strict_types=1);

namespace Dbsnag\Prove;

/** What the look at the finished copy showed. */
final readonly class Proof
{
    /**
     * @param  array<string, int>  $left  real values that stand in the copy, by table and column
     * @param  array<string, array{all: int, same: int}>  $counts  by kind: how many values were replaced, and how many of them came out as they were
     * @param  int  $cells  how many values of the copy were looked at
     * @param  array<string, string>  $allowed  why real values may stay in a column
     */
    public function __construct(private array $left, public array $counts, public int $cells, private array $allowed = []) {}

    /** @param array<string, string> $allowed */
    public function allow(array $allowed): self
    {
        return new self($this->left, $this->counts, $this->cells, $allowed);
    }

    /** @return array<string, int> by table and column */
    public function left(): array
    {
        return array_diff_key($this->left, $this->allowed);
    }

    /** @return array<string, string> why they may stay, where there are any */
    public function allowed(): array
    {
        return array_intersect_key($this->allowed, $this->left);
    }

    public function isClean(): bool
    {
        return $this->left() === [] && $this->unchanged() === [];
    }

    /** @return array<string, int> by kind. A few short ones can come out the same by chance, many of them can't. */
    public function unchanged(): array
    {
        $unchanged = array_filter($this->counts, static fn (array $count): bool => $count['same'] > max(3, 0.01 * $count['all']));

        return array_map(static fn (array $count): int => $count['same'], $unchanged);
    }
}
