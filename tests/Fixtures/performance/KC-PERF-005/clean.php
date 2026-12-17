<?php

declare(strict_types=1);

/*
 * Proof workload of KC-PERF-005 in the form the rule recommends: isset() on the map, or array_key_exists() when a value may be null.
 * Usage: php clean.php <passes> <n> <variant>. Each pass runs the variant once on n items.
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
            if (array_key_exists('k' . ($i * 2), $this->map)) {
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
            if (isset($map['k' . ($i * 2)])) {
                ++$hits;
            }
        }
    },
    'loose' => static function (int $n): void {
        $map = array_fill_keys(range(1, $n), true);
        $hits = 0;
        foreach (range(1, $n) as $item) {
            if (isset($map[$item * 2])) {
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
