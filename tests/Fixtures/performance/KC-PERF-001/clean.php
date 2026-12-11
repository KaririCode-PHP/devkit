<?php

declare(strict_types=1);

/*
 * Proof workload of KC-PERF-001 in the form the rule recommends: a keyed set the loop tests with isset().
 * Usage: php clean.php <passes> <n> <variant>. Each pass runs the variant once on n items.
 */

final class SeenOnProperty
{
    /** @var array<int, true> */
    private array $seen = [];

    public function collect(int $n): void
    {
        $this->seen = [];
        for ($i = 0; $i < $n; ++$i) {
            if (! isset($this->seen[$i])) {
                $this->seen[$i] = true;
            }
        }
    }
}

$variants = [
    'in_array' => static function (int $n): void {
        $seen = [];
        for ($i = 0; $i < $n; ++$i) {
            if (! isset($seen[$i])) {
                $seen[$i] = true;
            }
        }
    },
    'array_search' => static function (int $n): void {
        $positions = [];
        foreach (range(1, $n) as $position => $item) {
            if (! isset($positions[$item])) {
                $positions[$item] = $position;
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
