<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use KaririCode\Devkit\Core\Decoded;
use KaririCode\Devkit\Exception\PsalmIncompleteScanException;
use KaririCode\Devkit\Exception\PsalmInvalidReportException;
use KaririCode\Devkit\Exception\PsalmUnauditableSourceException;
use KaririCode\Devkit\Exception\PsalmUnsupportedVersionException;
use KaririCode\Devkit\ValueObject\Sha256;
use ParseError;
use stdClass;

/**
 * Runs the taint analysis of Psalm over the declared source directories, with a configuration written for this run, and
 * reads its report into findings. Only issue type and location are kept: never the message, the code snippet or the
 * taint trace.
 *
 * @internal
 */
final readonly class PsalmTaintAdapter implements ScanProvider
{
    public const string ID = 'psalm-taint';

    /** Psalm loads these extension stubs, which declare the SQL, XML and XPath sinks, only when asked to. */
    private const array EXTENSIONS = ['dom', 'mysqli', 'pdo', 'simplexml'];

    /** The deepest nesting that is decoded. */
    private const int MAX_DEPTH = 64;

    /** @param string $workspace Private directory of this run; the generated Psalm configuration is written there */
    public function __construct(private string $version, private Sha256 $sha256, private SourceScope $scope, private string $workspace)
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

        return ['--taint-analysis', '--config=' . $configuration, '--output-format=json', '--no-progress', '--no-cache'];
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
        $issues = Decoded::array(json_decode($result->stdout, false, self::MAX_DEPTH, JSON_THROW_ON_ERROR));
        if (null === $issues || ! array_is_list($issues) || (0 === $result->exitCode) !== ([] === $issues)) {
            throw PsalmInvalidReportException::exitCodeMismatch();
        }

        return $issues;
    }

    /** The type of an issue; Psalm reports nothing but taint issues in this mode. */
    private function rule(mixed $type): string
    {
        $rule = Decoded::string($type);

        return null !== $rule && 1 === preg_match('/\ATainted[A-Za-z]{1,60}\z/', $rule) ? $rule : throw PsalmInvalidReportException::unsupportedIssue();
    }

    /** The path of an issue within the project; an issue anywhere else is refused. */
    private function file(mixed $path): string
    {
        $file = Decoded::string($path);
        $prefix = $this->scope->root . '/';

        return null !== $file && str_starts_with($file, $prefix) ? substr($file, \strlen($prefix)) : throw PsalmInvalidReportException::unsupportedIssue();
    }

    /** @param array<string, int> $scope The files of the analysed source, as keys */
    private function finding(mixed $issue, array $scope): SecurityFinding
    {
        if (! $issue instanceof stdClass) {
            throw PsalmInvalidReportException::unsupportedIssue();
        }
        $rule = $this->rule($issue->type ?? null);
        $file = $this->file($issue->file_path ?? null);
        $span = $this->span($issue);
        if (! isset($scope[$file])) {
            throw PsalmInvalidReportException::issueOutsideSource();
        }

        return new SecurityFinding(
            provider: self::ID,
            providerVersion: $this->version,
            providerSha256: $this->sha256,
            category: FindingCategory::Sast,
            subjectKind: SubjectKind::Source,
            subject: $file,
            line: $span->startLine,
            rule: $rule,
            occurrence: $span->text(),
            // Psalm grades no security severity; unknown always blocks.
            classification: new FindingClassification(Severity::Unknown),
        );
    }

    private function span(stdClass $issue): SourceSpan
    {
        return new SourceSpan(
            startLine: $this->coordinate($issue->line_from ?? null),
            startColumn: $this->coordinate($issue->column_from ?? null),
            endLine: $this->coordinate($issue->line_to ?? null),
            endColumn: $this->coordinate($issue->column_to ?? null),
        );
    }

    /** A line or a column; Psalm counts both from one. */
    private function coordinate(mixed $value): int
    {
        return \is_int($value) && $value >= 1 ? $value : throw PsalmInvalidReportException::invalidIssueLocation();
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
