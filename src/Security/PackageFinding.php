<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * What a dependency audit recorded for a package.
 *
 * @internal
 */
final readonly class PackageFinding
{
    /** @param string $audit Id of the provider that made the audit */
    public function __construct(
        public string $audit,
        public string $rule,
        public ?string $cve,
        public Severity $severity,
    ) {}
}
