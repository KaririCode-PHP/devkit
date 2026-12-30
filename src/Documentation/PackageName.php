<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * Names the Composer package that a component of the documentation is published as, by its vendor and its project. A
 * value always holds a name of the form below, so whoever receives one does not check it again.
 *
 * The form is the one that `docs:discover` and the exports have always had. It is wider than the rule of Composer,
 * which `Core\PackageName` holds: it also takes separators that Composer refuses, as in `vendor/name-`.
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
