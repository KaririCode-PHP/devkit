<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * Names a Composer package by its vendor and its project. A value always holds a name in the form that Composer
 * requires, so whoever receives one does not check it again.
 *
 * @internal
 */
final readonly class PackageName
{
    private const string PATTERN = '~\A(?<vendor>[a-z0-9][a-z0-9_.-]*)/(?<project>[a-z0-9][a-z0-9_.-]*)\z~';

    private function __construct(
        public string $name,
        public string $vendor,
        public string $project,
    ) {}

    /** The package a text names; null when the text is not a package name. */
    public static function tryFrom(string $name): ?self
    {
        return 1 === preg_match(self::PATTERN, $name, $match) ? new self($name, $match['vendor'], $match['project']) : null;
    }

    public function equals(self $other): bool
    {
        return $this->name === $other->name;
    }
}
