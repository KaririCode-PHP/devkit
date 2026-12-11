<?php

declare(strict_types=1);

/*
 * Proof workload of KC-PERF-001 in the form the rule flags: a linear search of an array the same loop appends to.
 * Usage: php flagged.php <passes> <n> <variant>. Each pass runs the variant once on n items.
 */

final class SeenOnProperty
{
    /** @var list<int> */
    private array $seen = [];

    public function collect(int $n): void
    {
        $this->seen = [];
        for ($i = 0; $i < $n; ++$i) {
            if (! in_array($i, $this->seen, true)) {
                $this->seen[] = $i;
            }
        }
    }
}

$variants = [
    'in_array' => static function (int $n): void {
        $seen = [];
        for ($i = 0; $i < $n; ++$i) {
            if (! in_array($i, $seen, true)) {
                $seen[] = $i;
            }
        }
    },
    'array_search' => static function (int $n): void {
        $seen = [];
        foreach (range(1, $n) as $item) {
            if (false === array_search($item, $seen, true)) {
                array_push($seen, $item);
            }
        }
    },
    'property' => static function (int $n): void {
        new SeenOnProperty()->collect($n);
    },
];

[, $passes, $n, $variant] = $argv;
for ($pass = 0; $pass < (int) $passes; ++$pass) {
    $variants[$variant]((int) $n);
}
