<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use KaririCode\Devkit\Exception\InvalidSecurityFindingException;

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
        public ?string $cve = null,
        public ?string $cwe = null,
        public ?CvssRating $cvss = null,
    ) {
        if ((null !== $cwe && 1 !== preg_match('/\ACWE-[1-9][0-9]{0,8}\z/', $cwe))
            || (null !== $cve && 1 !== preg_match('/\ACVE-[0-9]{4}-[0-9]{4,16}\z/', $cve))) {
            throw InvalidSecurityFindingException::invalidVulnerabilityIdentifier();
        }
    }
}
