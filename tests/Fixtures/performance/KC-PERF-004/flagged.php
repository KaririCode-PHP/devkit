<?php

declare(strict_types=1);

/*
 * Proof workload of KC-PERF-004 in the form the rule flags: array_unshift() on an array the loop keeps, which moves every element it already holds.
 * Usage: php flagged.php <passes> <n> <variant>. Each pass runs the variant once on n items.
 */

final class UnshiftedOnProperty
{
    /** @var list<int> */
    private array $items = [];

    public function collect(int $n): void
    {
        $this->items = [];
        for ($i = 0; $i < $n; ++$i) {
            array_unshift($this->items, $i);
        }
    }
}

$variants = [
    'one-value' => static function (int $n): void {
        $items = [];
        for ($i = 0; $i < $n; ++$i) {
            array_unshift($items, $i);
        }
    },
    'two-values' => static function (int $n): void {
        $items = [];
        foreach (range(1, $n) as $item) {
            array_unshift($items, $item, -$item);
        }
    },
    'property' => static function (int $n): void {
        new UnshiftedOnProperty()->collect($n);
    },
];

[, $passes, $n, $variant] = $argv;
for ($pass = 0; $pass < (int) $passes; ++$pass) {
    $variants[$variant]((int) $n);
}
