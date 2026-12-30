<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * Names the programs that can apply the shipped rules, with the versions whose report DevKit reads and the arguments
 * that differ. The owner of a project chooses one.
 *
 * @internal
 */
enum RuleEngine: string
{
    case Semgrep = 'semgrep';
    case OpenGrep = 'opengrep';

    public function supports(string $version): bool
    {
        return match ($this) {
            self::Semgrep => 1 === preg_match('/\A1\.[0-9]{1,4}\.[0-9]{1,4}\z/', $version) && version_compare($version, '1.188.0', '>='),
            self::OpenGrep => '2.2.0' === $version,
        };
    }

    /** @return list<string> */
    public function extraArguments(): array
    {
        return self::Semgrep === $this ? ['--metrics=off', '--disable-version-check'] : [];
    }
}
