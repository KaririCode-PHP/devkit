<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * How a provider classifies a finding: its severity and confidence and, when it names them, the CVE, the CWE
 * and the CVSS rating.
 *
 * @internal
 */
final readonly class FindingClassification
{
    public function __construct(
        public Severity $severity,
        public Confidence $confidence = Confidence::Unknown,
        public ?CveId $cve = null,
        public ?CweId $cwe = null,
        public ?CvssRating $cvss = null,
    ) {}
}
