<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * The size and the coupling of a namespace, and what they say of its balance, rounded to four places. A
 * metric is null when the namespace has nothing to measure it by.
 *
 * @internal
 */
final readonly class NamespaceMetrics
{
    /** The decimal places of each share. */
    private const int PRECISION = 4;

    /** The share of its coupling that is a dependency on others. */
    public ?float $instability;

    /** The share of its classes and interfaces that are abstract. */
    public ?float $abstractness;

    /** How far it is from the line where instability and abstractness add up to one. */
    public ?float $distance;

    public function __construct(
        public string $name,
        public int $declarations,
        public int $classLike,
        public int $abstract,
        public int $incoming,
        public int $outgoing,
    ) {
        $total = $incoming + $outgoing;
        $instability = 0 === $total ? null : (float) $outgoing / (float) $total;
        $abstractness = 0 === $classLike ? null : (float) $abstract / (float) $classLike;
        $this->instability = null === $instability ? null : round($instability, self::PRECISION);
        $this->abstractness = null === $abstractness ? null : round($abstractness, self::PRECISION);
        $this->distance = null === $instability || null === $abstractness ? null : round(abs($instability + $abstractness - 1.0), self::PRECISION);
    }
}
