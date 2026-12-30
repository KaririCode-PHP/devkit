<?php

declare(strict_types=1);

namespace KaririCode\Devkit\ValueObject;

/**
 * Names a Composer package, such as `kariricode/devkit`, by its vendor and its project. A value always holds a name of
 * the form below, so whoever receives one does not check it again.
 *
 * The form is the one that locks, audits and the documentation exports are read with. It is wider than the rule of
 * Composer: it also takes separators that Composer refuses, as in `vendor/name-`. isCanonical() tells the two apart.
 *
 * @internal
 */
final readonly class PackageName
{
    private const string PATTERN = '~\A([a-z0-9][a-z0-9_.-]*)/([a-z0-9][a-z0-9_.-]*)\z~';

    /** The names that Composer accepts in a manifest. */
    private const string CANONICAL = '~\A[a-z0-9]+(?:[_.-][a-z0-9]+)*/[a-z0-9]+(?:(?:[_.]|-{1,2})[a-z0-9]+)*\z~';

    private function __construct(
        public string $name,
        public string $vendor,
        public string $project,
    ) {}

    /** The package a text names; null when the text is not a package name. */
    public static function tryFrom(string $name): ?self
    {
        return 1 === preg_match(self::PATTERN, $name, $parts) ? new self($name, $parts[1], $parts[2]) : null;
    }

    /** Whether Composer accepts the name in a manifest. */
    public function isCanonical(): bool
    {
        return 1 === preg_match(self::CANONICAL, $this->name);
    }

    public function equals(self $other): bool
    {
        return $this->name === $other->name;
    }
}
