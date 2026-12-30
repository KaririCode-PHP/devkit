<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use KaririCode\Devkit\Core\Decoded;
use KaririCode\Devkit\Core\Pattern;
use KaririCode\Devkit\Exception\GitleaksIncompleteScanException;
use KaririCode\Devkit\Exception\GitleaksInvalidReportException;
use KaririCode\Devkit\Exception\GitleaksUnauditableProjectException;
use KaririCode\Devkit\Exception\GitleaksUnsupportedVersionException;
use KaririCode\Devkit\ValueObject\Sha256;
use stdClass;

/**
 * Runs Gitleaks over the files in the project directory and reads its report into findings: not over the Git history,
 * archives or symbolic links. Only rule and location are kept: never the secret, the matched text or the rule
 * description.
 *
 * @internal
 */
final readonly class GitleaksAdapter implements ScanProvider
{
    public const string ID = 'gitleaks';

    /** Exit status asked of Gitleaks for "secrets found"; it uses 1 for its own failures. */
    private const int LEAKS = 3;

    /** The deepest nesting that is decoded. */
    private const int MAX_DEPTH = 16;

    /** Default rules of the pinned release; paths are relative to the project root, where Gitleaks is started. */
    private const string CONFIGURATION = <<<'TOML'
        title = "KaririCode DevKit secret scan"

        [extend]
        useDefault = true

        [[allowlists]]
        description = "Installed dependencies and DevKit working files"
        paths = ['''^vendor(?:/|$)''', '''^\.kcode(?:/|$)''']

        [[allowlists]]
        description = "Recipe digests: members of kariricode.lock that map a relative path to its SHA-256 (ADR-032)"
        targetRules = ["generic-api-key"]
        condition = "AND"
        paths = ['''(?:^|/)kariricode\.lock$''']
        regexTarget = "line"
        regexes = ['''^\s*"[\w.-]+(?:/[\w.-]+)+": "[0-9a-f]{64}",?\s*$''']

        TOML;

    /** @param string $workspace Private directory of this run; the Gitleaks configuration is written there */
    public function __construct(private string $version, private Sha256 $sha256, private string $root, private string $workspace)
    {
        if (! self::supports($version)) {
            throw GitleaksUnsupportedVersionException::unsupported();
        }
    }

    /** Stable 8.x releases from 8.25.0, the first to read several allowlists from a configuration. */
    public static function supports(string $version): bool
    {
        return 1 === preg_match('/\A8\.[0-9]{1,4}\.[0-9]{1,4}\z/', $version) && version_compare($version, '8.25.0', '>=');
    }

    #[\Override]
    public function id(): string
    {
        return self::ID;
    }

    /** Gitleaks always applies a `.gitleaksignore` found in the scanned directory; no option turns that off. */
    #[\Override]
    public function refusal(): ?string
    {
        $ignore = $this->root . '/.gitleaksignore';

        return file_exists($ignore) || is_link($ignore)
            ? 'The project has a .gitleaksignore, which Gitleaks cannot be told to disregard; ignored findings cannot be reported.'
            : null;
    }

    #[\Override]
    public function arguments(): array
    {
        $configuration = $this->workspace . '/gitleaks.toml';
        if (null !== $this->refusal() || false === @file_put_contents($configuration, self::CONFIGURATION)) {
            throw GitleaksUnauditableProjectException::targetRefused();
        }

        return [
            'dir', '--no-banner', '--no-color', '--redact=100', '--report-format=json', '--report-path=-',
            '--exit-code=' . self::LEAKS, '--log-level=warn', '--ignore-gitleaks-allow', '--config=' . $configuration, '.',
        ];
    }

    #[\Override]
    public function normalize(BoundedResult $result): array
    {
        $findings = array_map($this->finding(...), $this->leaks($result));

        $public = PublicValkeyProvenance::shipped();

        return FindingSet::normalize(array_map(fn(SecurityFinding $finding): SecurityFinding => $this->classify($finding, $public), $findings));
    }

    /** Keep the finding's original provider, rule, pin, location and count. */
    private function classify(SecurityFinding $finding, PublicValkeyProvenance $public): SecurityFinding
    {
        return $public->contains($this->root, $finding)
            ? $finding->withClassification(FindingCategory::Other, new FindingClassification(Severity::Info, Confidence::High))
            : $finding;
    }

    /**
     * The leaks of a completed scan, once its exit status and its log agree with the report.
     * @return list<mixed>
     */
    private function leaks(BoundedResult $result): array
    {
        if (ExecutionOutcome::Completed !== $result->outcome || ! \in_array($result->exitCode, [0, self::LEAKS], true)) {
            throw GitleaksIncompleteScanException::processDidNotComplete();
        }
        $leaks = json_decode($result->stdout, false, self::MAX_DEPTH, JSON_THROW_ON_ERROR);
        if (! \is_array($leaks) || ! array_is_list($leaks)) {
            throw GitleaksInvalidReportException::reportIsNotAList();
        }
        // A skipped file or directory is only a warning to Gitleaks: anything but its own count makes the scan partial.
        $expected = [] === $leaks ? '' : \sprintf('WRN leaks found: %d', \count($leaks));
        $stderr = Pattern::replace('/\A[0-9]{1,2}:[0-9]{2}[AP]M /', '', trim($result->stderr));
        if ($stderr !== $expected || (0 === $result->exitCode) !== ([] === $leaks)) {
            throw GitleaksInvalidReportException::exitCodeOrLogMismatch();
        }

        return $leaks;
    }

    private function finding(mixed $leak): SecurityFinding
    {
        $leak = Decoded::object($leak);
        $rule = Decoded::string($leak->RuleID ?? null);
        $file = Decoded::string($leak->File ?? null);
        // Gitleaks writes SymlinkFile on every finding, empty unless it reached the file through a link.
        if (! $leak instanceof stdClass || null === $rule || null === $file
            || 'REDACTED' !== ($leak->Secret ?? null) || '' !== ($leak->SymlinkFile ?? null)) {
            throw GitleaksInvalidReportException::unsupportedOrUnredactedFinding();
        }
        $span = $this->span($leak);

        return new SecurityFinding(
            provider: self::ID,
            providerVersion: $this->version,
            providerSha256: $this->sha256,
            category: FindingCategory::Secret,
            subjectKind: SubjectKind::Source,
            subject: $file,
            line: $span->startLine,
            rule: $rule,
            occurrence: $span->text(),
            // Gitleaks grades no severity; unknown always blocks.
            classification: new FindingClassification(Severity::Unknown),
        );
    }

    private function span(stdClass $leak): SourceSpan
    {
        return new SourceSpan(
            startLine: $this->coordinate($leak->StartLine ?? null),
            startColumn: $this->coordinate($leak->StartColumn ?? null),
            endLine: $this->coordinate($leak->EndLine ?? null),
            endColumn: $this->coordinate($leak->EndColumn ?? null),
        );
    }

    /** A line or a column. Zero is read as well, and the finding then refuses it as a line. */
    private function coordinate(mixed $value): int
    {
        return \is_int($value) && $value >= 0 ? $value : throw GitleaksInvalidReportException::invalidFindingLocation();
    }
}
