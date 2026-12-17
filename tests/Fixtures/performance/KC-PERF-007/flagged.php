<?php

declare(strict_types=1);

/*
 * Proof workload of KC-PERF-007 in the form the rule flags: an array rebuilt with the spread operator on each iteration, the accumulation of KC-PERF-002 without array_merge().
 * Each local variant returns the size of the array it builds: OPcache drops an operator whose result is never read.
 * Usage: php flagged.php <passes> <n> <variant>. Each pass runs the variant once on n items.
 */

final class SpreadOnProperty
{
    /** @var list<int> */
    private array $items = [];

    public function collect(int $n): void
    {
        $this->items = [];
        for ($i = 0; $i < $n; ++$i) {
            $this->items = [...$this->items, $i];
        }
    }
}

$variants = [
    'append' => static function (int $n): int {
        $all = [];
        for ($i = 0; $i < $n; ++$i) {
            $all = [...$all, $i, $i];
        }

        return count($all);
    },
    'prepend' => static function (int $n): int {
        $all = [];
        foreach (range(1, $n) as $item) {
            $all = [$item, ...$all];
        }

        return count($all);
    },
    'property' => static function (int $n): int {
        new SpreadOnProperty()->collect($n);

        return $n;
    },
];

[, $passes, $n, $variant] = $argv;
for ($pass = 0; $pass < (int) $passes; ++$pass) {
    $variants[$variant]((int) $n);
}
