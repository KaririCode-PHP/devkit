<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * The packages of one scope in numbers: by license state, and those with findings.
 *
 * @internal
 */
final readonly class ScopeSummary
{
    /**
     * @param int|null $withFindings Null when the audit of the lock did not complete: no finding is known
     * @param ScanStatus|null $audit How the audit of the lock ended; null when the evidence holds none
     */
    public function __construct(
        public DependencyScope $scope,
        public int $packages,
        public int $licenseIdentified,
        public int $licenseUnidentified,
        public int $licenseMissing,
        public ?int $withFindings,
        public ?ScanStatus $audit,
    ) {}

    /** How the audit of the lock ended, as reports state it. */
    public function auditState(): string
    {
        return $this->audit instanceof ScanStatus ? $this->audit->value : 'not_assessed';
    }
}
