<?php

declare(strict_types=1);

/*
 * Proof workload of KC-PERF-007 in the form the rule recommends: an append, or the parts collected and spread once.
 * Each local variant returns the size of the array it builds: OPcache drops an operator whose result is never read.
 * Usage: php clean.php <passes> <n> <variant>. Each pass runs the variant once on n items.
 */

final class SpreadOnProperty
{
    /** @var list<int> */
    private array $items = [];

    public function collect(int $n): void
    {
        $this->items = [];
        for ($i = 0; $i < $n; ++$i) {
            $this->items[] = $i;
        }
    }
}

$variants = [
    'append' => static function (int $n): int {
        $parts = [];
        for ($i = 0; $i < $n; ++$i) {
            $parts[] = [$i, $i];
        }
        $all = [...array_merge(...$parts)];

        return count($all);
    },
    'prepend' => static function (int $n): int {
        $all = [];
        foreach (range(1, $n) as $item) {
            $all[] = $item;
        }
        $all = array_reverse($all);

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
