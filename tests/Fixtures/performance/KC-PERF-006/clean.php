<?php

declare(strict_types=1);

/*
 * Proof workload of KC-PERF-006 in the form the rule recommends: an index that moves forward over the queue, or SplQueue.
 * Usage: php clean.php <passes> <n> <variant>. Each pass runs the variant once on n items.
 */

final class SplicedOnProperty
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
    'returned-item' => static function (int $n): void {
        $queue = new SplQueue();
        foreach (range(1, $n) as $item) {
            $queue->enqueue($item);
        }
        $sum = 0;
        for ($i = 0; $i < $n; ++$i) {
            $sum += $queue->dequeue();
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
