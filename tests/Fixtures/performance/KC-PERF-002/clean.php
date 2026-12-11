<?php

declare(strict_types=1);

/*
 * Proof workload of KC-PERF-002 in the form the rule recommends: the parts are collected and merged once.
 * Usage: php clean.php <passes> <n> <variant>. Each pass runs the variant once on n items.
 */

final class MergedOnProperty
{
    /** @var list<int> */
    private array $items = [];

    public function collect(int $n): void
    {
        $parts = [];
        for ($i = 0; $i < $n; ++$i) {
            $parts[] = [$i];
        }
        $this->items = array_merge(...$parts);
    }
}

$variants = [
    'append' => static function (int $n): void {
        $parts = [];
        for ($i = 0; $i < $n; ++$i) {
            $parts[] = [$i, $i];
        }
        $all = array_merge(...$parts);
    },
    'prepend' => static function (int $n): void {
        $all = [];
        foreach (range(1, $n) as $item) {
            $all[] = $item;
        }
        $all = array_reverse($all);
    },
    'property' => static function (int $n): void {
        new MergedOnProperty()->collect($n);
    },
];

[, $passes, $n, $variant] = $argv;
for ($pass = 0; $pass < (int) $passes; ++$pass) {
    $variants[$variant]((int) $n);
}
