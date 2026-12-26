<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use KaririCode\Devkit\Core\Decoded;
use KaririCode\Devkit\Exception\PsalmIncompleteScanException;
use KaririCode\Devkit\Exception\PsalmInvalidReportException;
use KaririCode\Devkit\Exception\PsalmUnauditableSourceException;
use KaririCode\Devkit\Exception\PsalmUnsupportedVersionException;
use ParseError;
use stdClass;

/**
 * Psalm taint analysis over the declared source directories, with a configuration written for this run.
 * Only issue type and location are kept: never the message, the code snippet or the taint trace.
 */
final readonly class PsalmTaintAdapter implements ScanProvider
{
    public const string ID = 'psalm-taint';

    /** Psalm loads these extension stubs, which declare the SQL, XML and XPath sinks, only when asked to. */
    private const array EXTENSIONS = ['dom', 'mysqli', 'pdo', 'simplexml'];

    /** @param string $workspace Private directory of this run; the generated Psalm configuration is written there */
    public function __construct(private string $version, private string $sha256, private SourceScope $scope, private string $workspace)
    {
        if (! self::supports($version)) {
            throw PsalmUnsupportedVersionException::unsupported();
        }
    }

    /** Stable Psalm 6 releases: the major line of the DevKit toolchain. */
    public static function supports(string $version): bool
    {
        return 1 === preg_match('/\A6\.[0-9]{1,4}\.[0-9]{1,4}\z/', $version);
    }

    #[\Override]
    public function id(): string
    {
        return self::ID;
    }

    /**
     * In taint mode Psalm reports nothing but taint issues: a file it cannot parse and a suppressed
     * issue both look like clean code, so both are refused here.
     */
    #[\Override]
    public function refusal(): ?string
    {
        $refusal = $this->scope->refusal();
        if (null !== $refusal) {
            return $refusal;
        }
        if (! is_file($this->scope->root . '/vendor/autoload.php')) {
            return 'Psalm needs the installed project dependencies: vendor/autoload.php is missing; run composer install first.';
        }
        foreach ($this->scope->files() as $file) {
            $source = @file_get_contents($this->scope->root . '/' . $file);
            if (false === $source) {
                return 'A PHP file in the source directories cannot be read.';
            }

            try {
                $tokens = @token_get_all($source, TOKEN_PARSE);
            } catch (ParseError) {
                return 'A PHP file in the source directories has a syntax error; Psalm would skip it without notice.';
            }
            foreach ($tokens as $token) {
                if (\is_array($token) && \in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)
                    && 1 === preg_match('/@psalm-suppress\b[^\n]*\b(?:Tainted[A-Za-z]*|all)\b/', $token[1])) {
                    return 'The source suppresses Psalm taint issues with @psalm-suppress; suppressed findings cannot be reported.';
                }
            }
        }

        return null;
    }

    #[\Override]
    public function arguments(): array
    {
        $configuration = $this->workspace . '/psalm-taint.xml';
        if (null !== $this->refusal() || false === @file_put_contents($configuration, $this->configuration())) {
            throw PsalmUnauditableSourceException::targetRefused();
        }

        // Keep complete scanning and analysis independent of host worker-pool IPC and CPU discovery.
        return ['--taint-analysis', '--config=' . $configuration, '--output-format=json', '--no-progress', '--no-cache', '--threads=1'];
    }

    #[\Override]
    public function normalize(BoundedResult $result): array
    {
        $issues = $this->issues($result);
        $scope = array_flip($this->scope->files());

        return FindingSet::normalize(array_map(fn(mixed $issue): SecurityFinding => $this->finding($issue, $scope), $issues));
    }

    /**
     * The issues of a completed analysis, once its exit status agrees with the report.
     * @return list<mixed>
     */
    private function issues(BoundedResult $result): array
    {
        // Psalm exits 0 without issues, 2 with issues and 1 when it could not analyse.
        if (ExecutionOutcome::Completed !== $result->outcome || ! \in_array($result->exitCode, [0, 2], true) || '' !== trim($result->stderr)) {
            throw PsalmIncompleteScanException::processDidNotComplete();
        }
        $issues = Decoded::array(json_decode($result->stdout, false, 64, JSON_THROW_ON_ERROR));
        if (null === $issues || ! array_is_list($issues) || (0 === $result->exitCode) !== ([] === $issues)) {
            throw PsalmInvalidReportException::exitCodeMismatch();
        }

        return $issues;
    }

    /** The path of a taint issue within the analysed source; the issue is refused unless it is one. */
    private function file(?string $type, ?string $path, string $prefix): string
    {
        // Two conditions: Psalm loses the null check of $path across str_starts_with in one.
        if (null === $type || null === $path || 1 !== preg_match('/\ATainted[A-Za-z]{1,60}\z/', $type)) {
            throw PsalmInvalidReportException::unsupportedIssue();
        }
        if (! str_starts_with($path, $prefix)) {
            throw PsalmInvalidReportException::unsupportedIssue();
        }

        return substr($path, \strlen($prefix));
    }

    /** @param array<string, int> $scope The files of the analysed source, as keys */
    private function finding(mixed $issue, array $scope): SecurityFinding
    {
        $prefix = $this->scope->root . '/';
        if (! $issue instanceof stdClass) {
            throw PsalmInvalidReportException::unsupportedIssue();
        }
        $file = $this->file(Decoded::string($issue->type ?? null), Decoded::string($issue->file_path ?? null), $prefix);
        $position = $this->position($issue);
        if (! isset($scope[$file])) {
            throw PsalmInvalidReportException::issueOutsideSource();
        }

        return SecurityFinding::fromArray([
            'schema_version' => '1.0', 'provider' => self::ID, 'provider_version' => $this->version,
            'provider_sha256' => $this->sha256, 'category' => 'sast', 'subject_kind' => 'source',
            'subject' => $file, 'line' => $position[0], 'rule' => $issue->type,
            'occurrence' => \sprintf('%d:%d-%d:%d', ...$position),
            // Psalm grades no security severity; unknown always blocks.
            'severity' => 'unknown', 'confidence' => 'unknown', 'cve' => null, 'cwe' => null,
            'cvss_tenths' => null, 'cvss_vector' => null,
        ]);
    }

    /** @return non-empty-list<int> First line, first column, last line and last column of an issue */
    private function position(stdClass $issue): array
    {
        $position = [];
        foreach (['line_from', 'column_from', 'line_to', 'column_to'] as $field) {
            $value = $issue->{$field} ?? null;
            if (! \is_int($value) || $value < 1) {
                throw PsalmInvalidReportException::invalidIssueLocation();
            }
            $position[] = $value;
        }

        return $position;
    }

    /** Paths are relative to the project root, where the orchestrator starts Psalm. */
    private function configuration(): string
    {
        $directories = '';
        foreach ($this->scope->directories as $directory) {
            $directories .= \sprintf("        <directory name=\"%s\" />\n", $directory);
        }
        $extensions = '';
        foreach (self::EXTENSIONS as $extension) {
            $extensions .= \sprintf("        <extension name=\"%s\" />\n", $extension);
        }
        $cache = htmlspecialchars($this->workspace . '/psalm-cache', ENT_XML1 | ENT_QUOTES);

        return <<<XML
            <?xml version="1.0"?>
            <psalm
                xmlns="https://getpsalm.org/schema/config"
                resolveFromConfigFile="false"
                cacheDirectory="{$cache}"
                findUnusedCode="false"
                findUnusedBaselineEntry="false"
            >
                <projectFiles>
            {$directories}    </projectFiles>
                <enableExtensions>
            {$extensions}    </enableExtensions>
            </psalm>

            XML;
    }
}
