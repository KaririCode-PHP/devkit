<?php

declare(strict_types=1);

/*
 * Proof workload of KC-PERF-004 in the form the rule recommends: an append in the loop and one array_reverse() after it.
 * Usage: php clean.php <passes> <n> <variant>. Each pass runs the variant once on n items.
 */

final class UnshiftedOnProperty
{
    /** @var list<int> */
    private array $items = [];

    public function collect(int $n): void
    {
        $this->items = [];
        for ($i = 0; $i < $n; ++$i) {
            $this->items[] = $i;
        }
        $this->items = array_reverse($this->items);
    }
}

$variants = [
    'one-value' => static function (int $n): void {
        $items = [];
        for ($i = 0; $i < $n; ++$i) {
            $items[] = $i;
        }
        $items = array_reverse($items);
    },
    'two-values' => static function (int $n): void {
        $items = [];
        foreach (range(1, $n) as $item) {
            $items[] = -$item;
            $items[] = $item;
        }
        $items = array_reverse($items);
    },
    'property' => static function (int $n): void {
        new UnshiftedOnProperty()->collect($n);
    },
];

[, $passes, $n, $variant] = $argv;
for ($pass = 0; $pass < (int) $passes; ++$pass) {
    $variants[$variant]((int) $n);
}
