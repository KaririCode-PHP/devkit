<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * Names a Composer package, such as `kariricode/devkit`, so that a rule for one component is found by the vendor and
 * the project. A value always holds a name Composer accepts, so whoever receives one does not check it again.
 *
 * @internal
 */
final readonly class PackageName
{
    /** The names Composer accepts: a vendor and a project, in lower case. */
    private const string PATTERN = '~\A([a-z0-9]+(?:[_.-][a-z0-9]+)*)/([a-z0-9]+(?:(?:[_.]|-{1,2})[a-z0-9]+)*)\z~';

    private function __construct(
        public string $name,
        public string $vendor,
        public string $project,
    ) {}

    /** The package a text names; null when the text is not a name of a package. */
    public static function tryFrom(string $text): ?self
    {
        return 1 === preg_match(self::PATTERN, $text, $parts) ? new self($text, $parts[1], $parts[2]) : null;
    }
}
