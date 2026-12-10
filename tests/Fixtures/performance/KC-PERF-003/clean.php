<?php

declare(strict_types=1);

/*
 * Proof workload of KC-PERF-003 in the form the rule recommends: a read cursor that leaves the queue in place.
 * Usage: php clean.php <passes> <n> <variant>. Each pass runs the variant once on n items.
 */

final class QueueOnProperty
{
    /** @var list<int> */
    private array $queue = [];

    public function drain(int $n): int
    {
        $this->queue = range(1, $n);
        $sum = 0;
        for ($head = 0, $count = count($this->queue); $head < $count; ++$head) {
            $sum += $this->queue[$head];
        }
        $this->queue = [];

        return $sum;
    }
}

$variants = [
    'empty-test' => static function (int $n): void {
        $queue = range(1, $n);
        $sum = 0;
        $head = 0;
        while (isset($queue[$head])) {
            $sum += $queue[$head++];
        }
    },
    'shift-in-condition' => static function (int $n): void {
        $queue = range(1, $n);
        $sum = 0;
        foreach ($queue as $item) {
            $sum += $item;
        }
    },
    'count-test' => static function (int $n): void {
        $queue = range(1, $n);
        $sum = 0;
        $head = 0;
        do {
            $sum += $queue[$head++];
        } while ($head < count($queue));
    },
    'property' => static function (int $n): void {
        new QueueOnProperty()->drain($n);
    },
];

[, $passes, $n, $variant] = $argv;
for ($pass = 0; $pass < (int) $passes; ++$pass) {
    $variants[$variant]((int) $n);
}
