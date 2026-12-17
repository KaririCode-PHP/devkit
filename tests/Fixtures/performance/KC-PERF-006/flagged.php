<?php

declare(strict_types=1);

/*
 * Proof workload of KC-PERF-006 in the form the rule flags: a queue drained by array_splice($queue, 0, 1), which renumbers every element left.
 * Usage: php flagged.php <passes> <n> <variant>. Each pass runs the variant once on n items.
 */

final class SplicedOnProperty
{
    /** @var list<int> */
    private array $queue = [];

    public function drain(int $n): int
    {
        $this->queue = range(1, $n);
        $sum = 0;
        while ([] !== $this->queue) {
            $sum += $this->queue[0];
            array_splice($this->queue, 0, 1);
        }

        return $sum;
    }
}

$variants = [
    'empty-test' => static function (int $n): void {
        $queue = range(1, $n);
        $sum = 0;
        while ([] !== $queue) {
            $sum += $queue[0];
            array_splice($queue, 0, 1);
        }
    },
    'returned-item' => static function (int $n): void {
        $queue = range(1, $n);
        $sum = 0;
        for ($i = 0; $i < $n; ++$i) {
            [$item] = array_splice($queue, 0, 1);
            $sum += $item;
        }
    },
    'property' => static function (int $n): void {
        new SplicedOnProperty()->drain($n);
    },
];

[, $passes, $n, $variant] = $argv;
for ($pass = 0; $pass < (int) $passes; ++$pass) {
    $variants[$variant]((int) $n);
}
