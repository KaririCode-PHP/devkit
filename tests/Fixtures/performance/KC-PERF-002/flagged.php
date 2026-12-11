<?php

declare(strict_types=1);

/*
 * Proof workload of KC-PERF-002 in the form the rule flags: an array rebuilt by array_merge() on each iteration.
 * Usage: php flagged.php <passes> <n> <variant>. Each pass runs the variant once on n items.
 */

final class MergedOnProperty
{
    /** @var list<int> */
    private array $items = [];

    public function collect(int $n): void
    {
        $this->items = [];
        for ($i = 0; $i < $n; ++$i) {
            $this->items = array_merge($this->items, [$i]);
        }
    }
}

$variants = [
    'append' => static function (int $n): void {
        $all = [];
        for ($i = 0; $i < $n; ++$i) {
            $all = array_merge($all, [$i, $i]);
        }
    },
    'prepend' => static function (int $n): void {
        $all = [];
        foreach (range(1, $n) as $item) {
            $all = array_merge([$item], $all);
        }
    },
    'property' => static function (int $n): void {
        new MergedOnProperty()->collect($n);
    },
];

[, $passes, $n, $variant] = $argv;
for ($pass = 0; $pass < (int) $passes; ++$pass) {
    $variants[$variant]((int) $n);
}
