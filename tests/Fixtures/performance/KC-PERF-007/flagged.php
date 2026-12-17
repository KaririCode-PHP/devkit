<?php

declare(strict_types=1);

/*
 * Proof workload of KC-PERF-007 in the form the rule flags: an array rebuilt with the spread operator on each iteration, the accumulation of KC-PERF-002 without array_merge().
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
    'append' => static function (int $n): void {
        $all = [];
        for ($i = 0; $i < $n; ++$i) {
            $all = [...$all, $i, $i];
        }
    },
    'prepend' => static function (int $n): void {
        $all = [];
        foreach (range(1, $n) as $item) {
            $all = [$item, ...$all];
        }
    },
    'property' => static function (int $n): void {
        new SpreadOnProperty()->collect($n);
    },
];

[, $passes, $n, $variant] = $argv;
for ($pass = 0; $pass < (int) $passes; ++$pass) {
    $variants[$variant]((int) $n);
}
