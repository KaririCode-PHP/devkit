<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use InvalidArgumentException;

/**
 * Release admission of one artifact: its bytes against the checksum, its attestation against the expected
 * source, and the scan evidence and dependency inventory of that source. It composes results it is handed
 * and runs nothing. A control that could not be evaluated is incomplete, never passed.
 *
 * @phpstan-import-type Expected from ReleaseProvenance
 * @phpstan-import-type Attested from ReleaseProvenance
 * @phpstan-type Artifact array{name: string, sha256: string|null, bytes: int|null}
 * @phpstan-type Control array{id: string, status: string, reason: string, remediation: string|null}
 */
final readonly class ReleaseAdmission
{
    private const string OTHER_ATTESTATION = 'The verified attestation is not SLSA build provenance of these bytes, issued by GitHub Actions for the expected repository on a GitHub-hosted runner. Do not publish the artifact.';

    /** What to do about each reason a control did not pass. Fixed text: nothing a tool or a file said is repeated. */
    private const array REMEDIATION = [
        'artifact-unreadable' => 'The artifact could not be read. Pass the path of the regular file that is to be released.',
        'checksum-not-admitted' => 'The checksum file was not usable. It must be sha256sum output of at most 64 KiB with exactly one entry named as the artifact file, for example the output of "sha256sum kcode.phar" run in the directory of the artifact.',
        'sha256-mismatch' => 'The artifact is not the file the checksum was written for. Do not publish it: take the artifact and its checksum from the same build, or build again.',
        'bundle-missing' => 'No attestation was read. Pass the Sigstore bundle the build workflow wrote for this artifact (the bundle-path output of actions/attest, or a file of "gh attestation download"), of at most 4 MiB.',
        'unsupported-platform' => 'Provenance is verified on Linux only. Run the gate on a Linux host or runner.',
        'tool-not-admitted' => 'The GitHub CLI was not admitted. --gh must be the canonical absolute path of a regular executable file that only its owner can write, and --gh-sha256 its SHA-256.',
        'tool-timeout' => 'The GitHub CLI exceeded its time limit of two minutes. Run the gate again; if it repeats, check the connection to tuf-repo-cdn.sigstore.dev and tuf-repo.github.com.',
        'tool-error' => 'The GitHub CLI could not be run or ended unexpectedly. Check that --gh is a GitHub CLI release with "gh attestation trusted-root" and that the temporary directory is writable.',
        'trust-roots-unavailable' => 'The Sigstore trust roots could not be fetched. The gate needs HTTPS access to tuf-repo-cdn.sigstore.dev and tuf-repo.github.com; run it again when they can be reached.',
        'unsupported-output' => 'The GitHub CLI reported the verification in a form this DevKit release does not read. Use a GitHub CLI release this command is validated with.',
        'not-verified' => 'The attestation does not verify for this artifact and repository: the artifact was changed after it was attested, the bundle belongs to another artifact or repository, it was signed on a self-hosted runner, or it is not a valid Sigstore bundle. Do not publish the artifact; build and attest it again in the release workflow.',
        'predicate-mismatch' => self::OTHER_ATTESTATION,
        'subject-mismatch' => self::OTHER_ATTESTATION,
        'issuer-mismatch' => self::OTHER_ATTESTATION,
        'repository-mismatch' => self::OTHER_ATTESTATION,
        'runner-mismatch' => self::OTHER_ATTESTATION,
        'revision-mismatch' => 'The attestation was issued for another source revision than --revision. Do not publish the artifact as a build of that revision: attest a build of the expected revision, or correct --revision.',
        'ref-mismatch' => 'The attestation was issued for another ref than --ref. Attest a build of the expected ref, or correct --ref.',
        'workflow-mismatch' => 'The attestation was not signed by the workflow file --workflow names, at the expected ref and revision. Attest the artifact in that workflow, or correct --workflow.',
        'evidence-missing' => 'No scan evidence was read. Run "kcode security:scan" on the candidate revision with --json and pass that file, of at most 8 MiB.',
        'owner-documents-not-admitted' => 'The configuration or the policy was not admitted: each file must exist, hold at most 64 KiB, match its SHA-256 and follow its schema.',
        'evidence-digest-mismatch' => 'The evidence file is not the one --evidence-sha256 names. Pass the evidence the scan wrote together with the SHA-256 its summary printed, carried apart from the file.',
        'evidence-revision-mismatch' => 'The evidence was produced for another revision than --revision. Run "kcode security:scan" on the candidate revision.',
        'evidence-uncommitted-changes' => 'The evidence was produced for a checkout with uncommitted changes. Run "kcode security:scan --state=clean" on a clean checkout of the candidate revision.',
        'evidence-not-verified' => 'The evidence does not verify under this configuration and policy: it was produced with other owner documents, or it is not the unmodified output of "kcode security:scan".',
        'security-floor-incomplete' => 'For an official KaririCode release, require both dependency audits, Psalm taint, Gitleaks, a code rule provider and a configuration rule provider, an inventoried toolchain, and a medium-or-stricter policy.',
        'scan-incomplete' => 'A required provider of the scan is missing or did not complete. Read the summary of that "kcode security:scan" run, fix what it names and scan again.',
        'audit-not-performed' => 'The evidence holds no completed dependency audit for every lock of the inventory. Configure composer-audit, and composer-audit-toolchain when the project has a toolchain lock, and scan again.',
        'blocking-findings' => 'The scan holds findings that block under the policy. "kcode security:scan" lists them and "kcode security:dependencies" names the affected packages; fix them and scan again.',
        'sbom-not-admitted' => 'The SBOM was not admitted. Pass the CycloneDX 1.5 file "kcode sbom" of this DevKit release wrote for the candidate revision, of at most 16 MiB.',
        'unresolved-requirements' => 'The inventory holds requirements no locked package satisfies, so it does not describe everything the project needs. Bring the locks in line with their manifests and write the SBOM again.',
        'evidence-mismatch' => 'The evidence holds findings for packages the SBOM does not list: the two were not produced from the same locks. Produce both from the candidate revision.',
    ];

    private const array RESULT = [
        'admitted' => 'Result: admitted. Every control passed for this artifact and the expected source.',
        'rejected' => 'Result: rejected. Every control was evaluated and at least one failed. Do not publish this artifact.',
        'incomplete' => 'Result: incomplete. At least one control could not be evaluated. That is not an admission.',
    ];

    /**
     * @param 'admitted'|'rejected'|'incomplete' $result
     * @param Artifact $artifact
     * @param Expected $expected
     * @param list<Control> $controls
     * @param array{tool_sha256: string, bundle_sha256: string|null, attested: Attested|null} $provenance
     * @param array{sha256: string, findings: int, blocking: int}|null $evidence Null unless the evidence verified
     * @param DependencyReview|null $review Null unless the SBOM was admitted
     */
    private function __construct(
        public string $result,
        public array $artifact,
        public array $expected,
        public array $controls,
        public array $provenance,
        public ?array $evidence,
        public ?DependencyReview $review,
    ) {}

    /**
     * @param Artifact $artifact `sha256` and `bytes` are null when the artifact could not be read
     * @param Expected $expected
     */
    public static function evaluate(array $artifact, array $expected, ReleaseRecords $records): self
    {
        $inventory = self::inventory($records->sbom);
        $verification = $records->provenance['result'] ?? [
            'status' => 'incomplete', 'reason' => null === $artifact['sha256'] ? 'artifact-unreadable' : 'bundle-missing', 'attested' => null,
        ];
        $scan = self::scan($records->evidence, $expected, $inventory);
        // Only evidence that verified says anything about the packages of the inventory.
        $review = $inventory instanceof DependencyInventory ? DependencyReview::create($inventory, hash('sha256', (string) $records->sbom), null === $scan['evidence'] ? null : $records->evidence['bytes']) : null;
        $controls = [
            self::control('artifact-integrity', ...self::integrity($artifact, $records->checksum)),
            self::control('provenance', $verification['status'], $verification['reason']),
            self::control('security-scan', $scan['status'], $scan['reason']),
            self::control('dependency-inventory', ...self::inventoried($review)),
            self::control('license-review', ...self::licensing($review)),
        ];

        return new self(
            self::verdict($controls),
            $artifact,
            $expected,
            $controls,
            ['tool_sha256' => $records->provenance['tool_sha256'], 'bundle_sha256' => $records->provenance['bundle_sha256'], 'attested' => $verification['attested']],
            $scan['evidence'],
            $review,
        );
    }

    /** 0 admitted, 1 rejected, 2 incomplete. */
    public function exitCode(): int
    {
        return match ($this->result) {
            'admitted' => 0,
            'rejected' => 1,
            default => 2,
        };
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'schema_version' => '1.0',
            'result' => $this->result,
            'artifact' => $this->artifact,
            'expected' => $this->expected,
            'controls' => $this->controls,
            'provenance' => $this->provenance,
            'evidence' => $this->evidence,
            'inventory' => $this->review instanceof DependencyReview ? [
                'sbom_sha256' => $this->review->sbomDigest,
                'subject' => $this->review->subject,
                'toolchain' => $this->review->toolchain,
                'scopes' => $this->review->scopes,
                'unresolved_requirements' => \count($this->review->unresolved),
                'unmatched_findings' => $this->review->unmatched,
            ] : null,
        ];
    }

    public function summary(): string
    {
        $lines = [...$this->header(), '', ...$this->table()];
        if ($this->review instanceof DependencyReview) {
            array_push($lines, '', ...$this->review->scopeTable());
        }
        $lines[] = '';
        $lines[] = self::RESULT[$this->result];
        $advice = $this->advice();
        if ([] !== $advice) {
            array_push($lines, '', 'What to do:', ...$advice);
        }
        $lines[] = '';
        $lines[] = 'An admission says the artifact is the attested build of the expected source and that its evidence is';
        $lines[] = 'complete under the owner policy. It is not proof of security, the license review is not a statement';
        $lines[] = 'of compliance, and no SLSA level is claimed.';

        return implode("\n", $lines) . "\n";
    }

    /** @return list<string> The artifact and the expected source, and what the attestation, the evidence and the inventory say */
    private function header(): array
    {
        return [
            'Release admission of ' . $this->artifact['name'],
            null === $this->artifact['sha256'] ? 'Artifact: not readable.' : \sprintf('Artifact: SHA-256 %s, %d bytes.', $this->artifact['sha256'], $this->artifact['bytes'] ?? 0),
            \sprintf('Expected: %s at revision %s on %s, built by %s.', $this->expected['repository'], $this->expected['revision'], $this->expected['ref'], $this->expected['workflow']),
            $this->attestation(),
            null === $this->evidence ? 'Evidence: not verified.' : \sprintf('Evidence: SHA-256 %s, %d finding(s), %d blocking.', $this->evidence['sha256'], $this->evidence['findings'], $this->evidence['blocking']),
            $this->review instanceof DependencyReview ? \sprintf(
                'Inventory: %s %s, %d package(s), toolchain %s; SBOM SHA-256 %s.',
                $this->review->subject['name'],
                $this->review->subject['version'],
                \count($this->review->packages),
                str_replace('-', ' ', $this->review->toolchain),
                $this->review->sbomDigest,
            ) : 'Inventory: not admitted.',
        ];
    }

    /** What the verified certificate says; `(not shown)` stands for a field it left out. */
    private function attestation(): string
    {
        $attested = $this->provenance['attested'];

        return null === $attested ? 'Attested: no verified attestation.' : \sprintf(
            'Attested: revision %s on %s, signed by %s, run %s.',
            $attested['revision'] ?? '(not shown)',
            $attested['ref'] ?? '(not shown)',
            $attested['signer'] ?? '(not shown)',
            $attested['run'] ?? '(not shown)',
        );
    }

    /** @return list<string> A header and one line for each control: its result and its reason */
    private function table(): array
    {
        $lines = [\sprintf('  %-22s %-12s %s', 'CONTROL', 'RESULT', 'REASON')];
        foreach ($this->controls as $control) {
            $lines[] = \sprintf('  %-22s %-12s %s', $control['id'], $control['status'], $control['reason']);
        }

        return $lines;
    }

    /** @return list<string> What to do about each control that did not pass */
    private function advice(): array
    {
        $advice = [];
        foreach ($this->controls as $control) {
            if (null !== $control['remediation']) {
                // Two controls can fail for one reason, such as an unreadable artifact; the advice is given once.
                $advice[$control['remediation']] ??= \sprintf('  %s: %s', $control['id'], $control['remediation']);
            }
        }

        return array_values($advice);
    }

    /** The inventory of the SBOM; null when there is none or it is not admitted. */
    private static function inventory(?string $sbom): ?DependencyInventory
    {
        try {
            return null === $sbom ? null : DependencyInventory::fromCycloneDx($sbom);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    /**
     * @param Artifact $artifact
     * @return array{string, string} Status and reason
     */
    private static function integrity(array $artifact, ?string $checksum): array
    {
        if (null === $artifact['sha256']) {
            return ['incomplete', 'artifact-unreadable'];
        }
        // The digest a sha256sum file records for the artifact's file name: exactly one entry may carry it.
        $recorded = [];
        foreach (null === $checksum ? [] : explode("\n", $checksum) as $line) {
            $line = rtrim($line, "\r");
            if ('' === $line) {
                continue;
            }
            if (1 !== preg_match('/\A([0-9a-f]{64}) [ *]([^\x00-\x1F]{1,4096})\z/', $line, $entry)) {
                return ['incomplete', 'checksum-not-admitted'];
            }
            if ($entry[2] === $artifact['name']) {
                $recorded[] = $entry[1];
            }
        }
        if (1 !== \count($recorded)) {
            return ['incomplete', 'checksum-not-admitted'];
        }

        return hash_equals($recorded[0], $artifact['sha256']) ? ['passed', 'sha256-match'] : ['failed', 'sha256-mismatch'];
    }

    /**
     * The scan evidence of the expected revision: verified under the owner documents, decided by the
     * policy, and holding a completed dependency audit for each lock the inventory covers.
     * @param array{bytes: string|null, sha256: string, configuration: SecurityConfiguration|null, policy: SecurityPolicy|null} $evidence
     * @param Expected $expected
     * @return array{status: string, reason: string, evidence: array{sha256: string, findings: int, blocking: int}|null}
     */
    private static function scan(array $evidence, array $expected, ?DependencyInventory $inventory): array
    {
        $refused = static fn(string $reason): array => ['status' => 'incomplete', 'reason' => $reason, 'evidence' => null];
        $revision = $expected['revision'];
        $bytes = $evidence['bytes'];
        if (null === $bytes) {
            return $refused('evidence-missing');
        }
        if (null === $evidence['configuration'] || null === $evidence['policy']) {
            return $refused('owner-documents-not-admitted');
        }
        if (! hash_equals($evidence['sha256'], hash('sha256', $bytes))) {
            return $refused('evidence-digest-mismatch');
        }

        try {
            $declared = SecurityEvidence::declaredContext($bytes);
            if ($declared['revision'] !== $revision || $declared['dirty']) {
                return $refused($declared['revision'] !== $revision ? 'evidence-revision-mismatch' : 'evidence-uncommitted-changes');
            }
            $context = new EvidenceContext($evidence['configuration'], $evidence['policy'], new ScannedSource($revision, $declared['source_sha256'], false), $declared['run_id']);
            $decision = SecurityEvidence::verify($bytes, $evidence['sha256'], $context);
            $reports = SecurityEvidence::reports($bytes);
        } catch (InvalidArgumentException) {
            return $refused('evidence-not-verified');
        }
        [$status, $reason] = self::checkedFloor(self::judged($decision, $reports, $inventory), $expected['repository'], $context, $inventory);

        return ['status' => $status, 'reason' => $reason, 'evidence' => [
            'sha256' => $evidence['sha256'],
            'findings' => array_sum(array_map(static fn(ProviderScanReport $report): int => \count($report->findings), $reports)),
            'blocking' => \count(array_filter($decision['reasons'], static fn(string $entry): bool => str_starts_with($entry, 'blocking_finding:'))),
        ]];
    }

    /**
     * Whether verified evidence admits the release: the scan is complete under the policy, the dependency audit
     * of each lock the inventory covers completed, and no finding blocks.
     * @param array{passed: bool, reasons: list<string>} $decision
     * @param list<ProviderScanReport> $reports
     * @return array{string, string} Status and reason
     */
    private static function judged(array $decision, array $reports, ?DependencyInventory $inventory): array
    {
        $audited = [];
        foreach ($reports as $report) {
            if (ScanStatus::Complete === $report->status) {
                $audited[] = $report->provider;
            }
        }
        $required = ! $inventory instanceof DependencyInventory || 'not-inventoried' === $inventory->toolchain
            ? [ComposerAuditAdapter::PROJECT]
            : [ComposerAuditAdapter::PROJECT, ComposerAuditAdapter::TOOLCHAIN];
        $outcome = SecurityReport::outcome($decision);

        return match (true) {
            'incomplete' === $outcome => ['incomplete', 'scan-incomplete'],
            [] !== array_diff($required, $audited) => ['incomplete', 'audit-not-performed'],
            'failed' === $outcome => ['failed', 'blocking-findings'],
            default => ['passed', 'no-blocking-findings'],
        };
    }

    /**
     * Preserve earlier incomplete reasons; never treat the official component floor as optional.
     * @param array{string, string} $judgment
     * @return array{string, string}
     */
    private static function checkedFloor(array $judgment, string $repository, EvidenceContext $context, ?DependencyInventory $inventory): array
    {
        if ('scan-incomplete' === $judgment[1] || 'audit-not-performed' === $judgment[1]
            || ! str_starts_with(strtolower($repository), 'kariricode-php/')
            || self::hasKaririCodeFloor($context->configuration, $context->policy, $inventory)) {
            return $judgment;
        }

        return ['incomplete', 'security-floor-incomplete'];
    }

    /** The official component security floor (Specification section 24.2–24.3). Diagnostic scans remain configurable. */
    private static function hasKaririCodeFloor(SecurityConfiguration $configuration, SecurityPolicy $policy, ?DependencyInventory $inventory): bool
    {
        $required = $configuration->required;
        $mandatory = [ComposerAuditAdapter::PROJECT, ComposerAuditAdapter::TOOLCHAIN, PsalmTaintAdapter::ID, GitleaksAdapter::ID];

        return $policy->blocks('medium')
            && $inventory instanceof DependencyInventory
            && 'inventoried' === $inventory->toolchain
            && [] === array_diff($mandatory, $required)
            && [] !== array_intersect(['semgrep', 'opengrep'], $required)
            && [] !== array_intersect(['semgrep-config', 'opengrep-config'], $required);
    }

    /** @return array{string, string} Status and reason of the dependency inventory */
    private static function inventoried(?DependencyReview $review): array
    {
        return match (true) {
            ! $review instanceof DependencyReview => ['incomplete', 'sbom-not-admitted'],
            [] !== $review->unresolved => ['incomplete', 'unresolved-requirements'],
            $review->unmatched > 0 => ['incomplete', 'evidence-mismatch'],
            default => ['passed', 'complete'],
        };
    }

    /**
     * The licenses are reported, never judged: whether one is acceptable is not decided here.
     * @return array{string, string} Status and reason of the license review
     */
    private static function licensing(?DependencyReview $review): array
    {
        if (! $review instanceof DependencyReview) {
            return ['incomplete', 'sbom-not-admitted'];
        }
        $licensed = \count(array_filter($review->packages, static fn(array $package): bool => 'identified' === $package['license']));

        return ['reported', \count($review->packages) === $licensed ? 'all-identified' : 'not-all-identified'];
    }

    /**
     * @param list<Control> $controls
     * @return 'admitted'|'rejected'|'incomplete' `incomplete` when a control could not be evaluated, else `rejected` when one failed, else `admitted`
     */
    private static function verdict(array $controls): string
    {
        $statuses = array_column($controls, 'status');

        return \in_array('incomplete', $statuses, true) ? 'incomplete' : (\in_array('failed', $statuses, true) ? 'rejected' : 'admitted');
    }

    /** @return Control */
    private static function control(string $id, string $status, string $reason): array
    {
        return ['id' => $id, 'status' => $status, 'reason' => $reason, 'remediation' => self::REMEDIATION[$reason] ?? null];
    }
}
