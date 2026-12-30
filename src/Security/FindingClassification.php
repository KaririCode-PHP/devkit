<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * How a provider classifies a finding: its severity and confidence and, when it names them, the CVE, the CWE
 * and the CVSS score in tenths and vector. SecurityFinding checks them when the finding is built.
 *
 * @internal
 */
final readonly class FindingClassification
{
    public function __construct(
        public string $severity,
        public string $confidence = 'unknown',
        public ?string $cve = null,
        public ?string $cwe = null,
        public ?int $cvssTenths = null,
        public ?string $cvssVector = null,
    ) {}
}
