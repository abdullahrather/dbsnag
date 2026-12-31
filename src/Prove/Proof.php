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
     */
    public function __construct(public array $left, public array $counts, public int $cells) {}

    public function isClean(): bool
    {
        return $this->left === [] && $this->unchanged() === [];
    }

    /** @return array<string, int> by kind. A few short ones can come out the same by chance, many of them can't. */
    public function unchanged(): array
    {
        $unchanged = array_filter($this->counts, static fn (array $count): bool => $count['same'] > max(3, 0.01 * $count['all']));

        return array_map(static fn (array $count): int => $count['same'], $unchanged);
    }
}
