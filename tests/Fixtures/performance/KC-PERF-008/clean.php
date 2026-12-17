<?php

declare(strict_types=1);

/*
 * Proof workload of KC-PERF-008 in the form the rule recommends: an assignment of the new key, after array_key_exists() where an existing value must stay, as the union keeps it.
 * Each local variant returns the size of the array it builds: OPcache drops an operator whose result is never read.
 * Usage: php clean.php <passes> <n> <variant>. Each pass runs the variant once on n items.
 */

final class UnionOnProperty
{
    /** @var array<string, int> */
    private array $map = [];

    public function collect(int $n): void
    {
        $this->map = [];
        for ($i = 0; $i < $n; ++$i) {
            $this->map['k' . $i] = $i;
        }
    }
}

$variants = [
    'new-key' => static function (int $n): int {
        $map = [];
        for ($i = 0; $i < $n; ++$i) {
            $map['k' . $i] = $i;
        }

        return count($map);
    },
    'kept-value' => static function (int $n): int {
        $map = [];
        foreach (range(1, $n) as $item) {
            $key = 'k' . intdiv($item, 2);
            if (! array_key_exists($key, $map)) {
                $map[$key] = $item;
            }
        }

        return count($map);
    },
    'property' => static function (int $n): int {
        new UnionOnProperty()->collect($n);

        return $n;
    },
];

[, $passes, $n, $variant] = $argv;
for ($pass = 0; $pass < (int) $passes; ++$pass) {
    $variants[$variant]((int) $n);
}
