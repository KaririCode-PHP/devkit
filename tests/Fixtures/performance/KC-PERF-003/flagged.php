<?php

declare(strict_types=1);

/*
 * Proof workload of KC-PERF-003 in the form the rule flags: a queue drained by array_shift() in the loop that tests it.
 * Usage: php flagged.php <passes> <n> <variant>. Each pass runs the variant once on n items.
 */

final class QueueOnProperty
{
    /** @var list<int> */
    private array $queue = [];

    public function drain(int $n): int
    {
        $this->queue = range(1, $n);
        $sum = 0;
        while ([] !== $this->queue) {
            $sum += (int) array_shift($this->queue);
        }

        return $sum;
    }
}

$variants = [
    'empty-test' => static function (int $n): void {
        $queue = range(1, $n);
        $sum = 0;
        while ([] !== $queue) {
            $sum += (int) array_shift($queue);
        }
    },
    'shift-in-condition' => static function (int $n): void {
        $queue = range(1, $n);
        $sum = 0;
        while (null !== ($item = array_shift($queue))) {
            $sum += $item;
        }
    },
    'count-test' => static function (int $n): void {
        $queue = range(1, $n);
        $sum = 0;
        do {
            $sum += (int) array_shift($queue);
        } while (count($queue) > 0);
    },
    'property' => static function (int $n): void {
        new QueueOnProperty()->drain($n);
    },
];

[, $passes, $n, $variant] = $argv;
for ($pass = 0; $pass < (int) $passes; ++$pass) {
    $variants[$variant]((int) $n);
}
