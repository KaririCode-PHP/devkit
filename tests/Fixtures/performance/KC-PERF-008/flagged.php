<?php

declare(strict_types=1);

/*
 * Proof workload of KC-PERF-008 in the form the rule flags: an array rebuilt with the union operator on each iteration, which copies every entry it holds.
 * Usage: php flagged.php <passes> <n> <variant>. Each pass runs the variant once on n items.
 */

final class UnionOnProperty
{
    /** @var array<string, int> */
    private array $map = [];

    public function collect(int $n): void
    {
        $this->map = [];
        for ($i = 0; $i < $n; ++$i) {
            $this->map = $this->map + ['k' . $i => $i];
        }
    }
}

$variants = [
    'new-key' => static function (int $n): void {
        $map = [];
        for ($i = 0; $i < $n; ++$i) {
            $map = $map + ['k' . $i => $i];
        }
    },
    'kept-value' => static function (int $n): void {
        $map = [];
        foreach (range(1, $n) as $item) {
            $map = $map + ['k' . intdiv($item, 2) => $item];
        }
    },
    'property' => static function (int $n): void {
        new UnionOnProperty()->collect($n);
    },
];

[, $passes, $n, $variant] = $argv;
for ($pass = 0; $pass < (int) $passes; ++$pass) {
    $variants[$variant]((int) $n);
}
