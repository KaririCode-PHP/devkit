<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * The least share of the API of a project that has to be documented, in whole percent, as the option `--min` asks it.
 *
 * @internal
 */
final readonly class CoverageMinimum
{
    private const string OPTION = '/\A--min=(100|[1-9]?[0-9])\z/';

    /** The whole, in the unit of the option. */
    private const int WHOLE = 100;

    private function __construct(public int $percent) {}

    /** The minimum an argument of a command asks for; null when the argument is not `--min` with 0 to 100. */
    public static function ofOption(string $argument): ?self
    {
        return 1 === preg_match(self::OPTION, $argument, $match) ? new self((int) $match[1]) : null;
    }

    /** Whether so few of the candidates are documented that the minimum is missed. */
    public function isMissedBy(int $documented, int $candidates): bool
    {
        return self::WHOLE * $documented < $this->percent * $candidates;
    }
}
