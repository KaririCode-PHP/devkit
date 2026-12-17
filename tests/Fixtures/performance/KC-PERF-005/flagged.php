<?php

declare(strict_types=1);

/*
 * Proof workload of KC-PERF-005 in the form the rule flags: in_array() over array_keys() of a map, which copies and scans every key on each test.
 * Usage: php flagged.php <passes> <n> <variant>. Each pass runs the variant once on n items.
 */

final class KeysOnProperty
{
    /** @var array<string, int|null> */
    private array $map = [];

    public function hits(int $n): int
    {
        $this->map = [];
        for ($i = 0; $i < $n; ++$i) {
            $this->map['k' . $i] = 0 === $i % 3 ? null : $i;
        }
        $hits = 0;
        for ($i = 0; $i < $n; ++$i) {
            if (in_array('k' . ($i * 2), array_keys($this->map), true)) {
                ++$hits;
            }
        }

        return $hits;
    }
}

$variants = [
    'strict' => static function (int $n): void {
        $map = [];
        for ($i = 0; $i < $n; ++$i) {
            $map['k' . $i] = $i;
        }
        $hits = 0;
        for ($i = 0; $i < $n; ++$i) {
            if (in_array('k' . ($i * 2), array_keys($map), true)) {
                ++$hits;
            }
        }
    },
    'loose' => static function (int $n): void {
        $map = array_fill_keys(range(1, $n), true);
        $hits = 0;
        foreach (range(1, $n) as $item) {
            if (in_array($item * 2, array_keys($map))) {
                ++$hits;
            }
        }
    },
    'property' => static function (int $n): void {
        new KeysOnProperty()->hits($n);
    },
];

[, $passes, $n, $variant] = $argv;
for ($pass = 0; $pass < (int) $passes; ++$pass) {
    $variants[$variant]((int) $n);
}
