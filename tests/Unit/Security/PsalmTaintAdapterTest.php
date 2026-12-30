<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Security;

use InvalidArgumentException;
use JsonException;
use KaririCode\Contract\Exception\Configuration;
use KaririCode\Contract\Exception\Runtime;
use KaririCode\Devkit\Exception\PsalmIncompleteScanException;
use KaririCode\Devkit\Exception\PsalmInvalidReportException;
use KaririCode\Devkit\Exception\PsalmUnauditableSourceException;
use KaririCode\Devkit\Exception\PsalmUnsupportedVersionException;
use KaririCode\Devkit\Security\BoundedResult;
use KaririCode\Devkit\Security\ExecutionOutcome;
use KaririCode\Devkit\Security\PsalmTaintAdapter;
use KaririCode\Devkit\Security\SecurityFindingRecord;
use KaririCode\Devkit\Security\SourceScope;
use KaririCode\Devkit\ValueObject\Sha256;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Issue shapes are the ones real Psalm 6.21.4 printed with `--taint-analysis --output-format=json`. */
#[CoversClass(PsalmIncompleteScanException::class)]
#[CoversClass(PsalmInvalidReportException::class)]
#[CoversClass(PsalmUnauditableSourceException::class)]
#[CoversClass(PsalmUnsupportedVersionException::class)]
#[CoversClass(PsalmTaintAdapter::class)]
final class PsalmTaintAdapterTest extends TestCase
{
    private string $root = '';
    private string $workspace = '';

    #[Override]
    protected function setUp(): void
    {
        $base = sys_get_temp_dir() . '/kcode-psalm-adapter-' . bin2hex(random_bytes(6));
        $this->root = $base . '/project';
        $this->workspace = $base . '/workspace';
        mkdir($this->root . '/src', 0o700, true);
        mkdir($this->root . '/vendor', 0o700);
        mkdir($this->workspace, 0o700);
        file_put_contents($this->root . '/vendor/autoload.php', '<?php');
        file_put_contents($this->root . '/src/Page.php', "<?php\n\necho 'ok';\n");
    }

    #[Override]
    protected function tearDown(): void
    {
        exec('chmod -R u+rwx ' . escapeshellarg(\dirname($this->root)) . ' && rm -rf ' . escapeshellarg(\dirname($this->root)));
    }

    #[Test]
    public function supportsStablePsalmSixReleasesOnly(): void
    {
        $this->assertTrue(PsalmTaintAdapter::supports('6.0.0'));
        $this->assertTrue(PsalmTaintAdapter::supports('6.21.4'));
        foreach (['5.26.1', '7.0.0', '6.21', '6.21.4-beta1', 'dev-master', ''] as $version) {
            $this->assertFalse(PsalmTaintAdapter::supports($version), $version);
        }
        $this->expectException(PsalmUnsupportedVersionException::class);
        new PsalmTaintAdapter('5.26.1', Sha256::from(str_repeat('a', 64)), new SourceScope($this->root, ['src']), $this->workspace);
    }

    #[Test]
    public function runsTaintAnalysisWithAConfigurationWrittenForTheRun(): void
    {
        mkdir($this->root . '/lib');
        file_put_contents($this->root . '/lib/a.php', '<?php');
        $adapter = new PsalmTaintAdapter('6.21.4', Sha256::from(str_repeat('a', 64)), new SourceScope($this->root, ['src', 'lib']), $this->workspace);

        $this->assertSame('psalm-taint', $adapter->id());
        $this->assertNull($adapter->refusal());
        $this->assertSame(
            ['--taint-analysis', '--config=' . $this->workspace . '/psalm-taint.xml', '--output-format=json', '--no-progress', '--no-cache'],
            $adapter->arguments(),
        );
        $configuration = (string) file_get_contents($this->workspace . '/psalm-taint.xml');
        $document = simplexml_load_string($configuration);
        $this->assertNotFalse($document);
        $this->assertSame('false', (string) $document['resolveFromConfigFile']);
        $this->assertSame($this->workspace . '/psalm-cache', (string) $document['cacheDirectory']);
        $this->assertStringContainsString('<directory name="src" />', $configuration);
        $this->assertStringContainsString('<directory name="lib" />', $configuration);
        foreach (['dom', 'mysqli', 'pdo', 'simplexml'] as $extension) {
            $this->assertStringContainsString('<extension name="' . $extension . '" />', $configuration);
        }
        $this->assertStringNotContainsString('ignoreFiles', $configuration);
        $this->assertStringNotContainsString('issueHandlers', $configuration);
    }

    #[Test]
    #[DataProvider('unreliableSources')]
    public function refusesASourceWhoseFindingsItWouldNotSee(string $source, string $reason): void
    {
        file_put_contents($this->root . '/src/Case.php', $source);
        $adapter = $this->adapter();

        $this->assertStringContainsString($reason, (string) $adapter->refusal());
        $this->expectException(PsalmUnauditableSourceException::class);
        $adapter->arguments();
    }

    /** @return iterable<string, array{string, string}> */
    public static function unreliableSources(): iterable
    {
        $suppressed = 'suppresses Psalm taint issues';

        yield 'syntax error' => ["<?php\n\nfunction broken( {\n", 'has a syntax error'];
        yield 'unterminated string' => ["<?php\n\necho 'open;\n", 'has a syntax error'];
        yield 'suppressed issue type' => ["<?php\n\n/** @psalm-suppress TaintedHtml */\necho \$_GET['q'];\n", $suppressed];
        yield 'suppressed among other issues' => ["<?php\n\n/**\n * @psalm-suppress MixedArgument, TaintedSql\n */\nfunction f(): void {}\n", $suppressed];
        yield 'every issue suppressed' => ["<?php\n\n/** @psalm-suppress all */\nfunction f(): void {}\n", $suppressed];
        yield 'suppression in a line comment' => ["<?php\n\n// @psalm-suppress TaintedInput\necho 1;\n", $suppressed];
    }

    #[Test]
    public function acceptsSuppressionsThatDoNotHideTaintIssues(): void
    {
        file_put_contents($this->root . '/src/Case.php', "<?php\n\n/** @psalm-suppress UnusedVariable */\n\$text = '@psalm-suppress TaintedHtml';\n");

        $this->assertNull($this->adapter()->refusal());
    }

    #[Test]
    public function refusesAProjectItCannotLoadOrRead(): void
    {
        $this->assertSame('The project declares no source directory.', new PsalmTaintAdapter('6.21.4', Sha256::from(str_repeat('a', 64)), new SourceScope($this->root, []), $this->workspace)->refusal());

        unlink($this->root . '/vendor/autoload.php');
        $this->assertStringContainsString('vendor/autoload.php is missing', (string) $this->adapter()->refusal());
        file_put_contents($this->root . '/vendor/autoload.php', '<?php');

        if (0 !== posix_getuid()) {
            chmod($this->root . '/src/Page.php', 0o000);
            $this->assertSame('A PHP file in the source directories cannot be read.', $this->adapter()->refusal());
        }
    }

    #[Test]
    public function doesNotRunWithoutAWorkspace(): void
    {
        $adapter = new PsalmTaintAdapter('6.21.4', Sha256::from(str_repeat('a', 64)), new SourceScope($this->root, ['src']), $this->workspace . '/missing');

        $this->expectException(PsalmUnauditableSourceException::class);
        $adapter->arguments();
    }

    #[Test]
    public function reportsNoFindingForACleanAnalysis(): void
    {
        $this->assertSame([], $this->adapter()->normalize(new BoundedResult(ExecutionOutcome::Completed, 0, '[]', '')));
    }

    #[Test]
    public function keepsIssueTypeAndLocationOnly(): void
    {
        $issues = [
            $this->issue('TaintedSql', 'src/Page.php', 13, 21, 13, 77),
            $this->issue('TaintedHtml', 'src/Page.php', 18, 14, 19, 5),
            $this->issue('TaintedHtml', 'src/Page.php', 18, 14, 19, 5),
        ];
        $findings = $this->adapter()->normalize(new BoundedResult(ExecutionOutcome::Completed, 2, json_encode($issues, JSON_THROW_ON_ERROR), ''));

        $this->assertCount(2, $findings);
        $this->assertSame([
            'category' => 'sast', 'confidence' => 'unknown', 'cve' => null, 'cvss_tenths' => null, 'cvss_vector' => null, 'cwe' => null,
            'line' => 13, 'occurrence' => '13:21-13:77', 'provider' => 'psalm-taint', 'provider_sha256' => str_repeat('a', 64),
            'provider_version' => '6.21.4', 'rule' => 'TaintedSql', 'schema_version' => '1.0', 'severity' => 'unknown',
            'subject' => 'src/Page.php', 'subject_kind' => 'source',
        ], SecurityFindingRecord::fields($findings[0]));
        $this->assertSame(['TaintedHtml', 18, '18:14-19:5'], [SecurityFindingRecord::fields($findings[1])['rule'], SecurityFindingRecord::fields($findings[1])['line'], SecurityFindingRecord::fields($findings[1])['occurrence']]);
        $exported = SecurityFindingRecord::canonicalJson($findings[0]) . SecurityFindingRecord::canonicalJson($findings[1]);
        $this->assertStringNotContainsString('canary', $exported);
    }

    /** @param array<string, mixed>|list<mixed>|string $report */
    #[Group('fail-closed')]
    #[Test]
    #[DataProvider('inadmissibleResults')]
    public function rejectsAResultItCannotTrust(ExecutionOutcome $outcome, ?int $exitCode, array|string $report, string $stderr, string $message, string $class = PsalmInvalidReportException::class): void
    {
        $stdout = \is_string($report) ? $report : str_replace('ROOT', $this->root, json_encode($report, JSON_THROW_ON_ERROR));

        try {
            $this->adapter()->normalize(new BoundedResult($outcome, $exitCode, $stdout, $stderr));
            $this->fail('An inadmissible result was admitted.');
        } catch (InvalidArgumentException|JsonException $exception) {
            $this->assertSame([$class, $message], [$exception::class, $exception->getMessage()]);
        }
    }

    /** @return iterable<string, array{0: ExecutionOutcome, 1: ?int, 2: array<string, mixed>|list<mixed>|string, 3: string, 4: string, 5?: string}> */
    public static function inadmissibleResults(): iterable
    {
        $issue = self::issueAt('TaintedSql', 'ROOT/src/Page.php', 13, 21, 13, 77);
        $refused = 'Psalm did not produce an admissible result.';
        $contradicts = 'Psalm exit status contradicts its report.';
        $unsupported = 'Unsupported Psalm issue.';
        $location = 'Invalid Psalm issue location.';
        $outside = 'Psalm reported an issue outside the analysed source.';

        yield 'timeout' => [ExecutionOutcome::Timeout, null, '', '', $refused, PsalmIncompleteScanException::class];
        yield 'analysis failure' => [ExecutionOutcome::Completed, 1, '', '', $refused, PsalmIncompleteScanException::class];
        yield 'unknown exit status' => [ExecutionOutcome::Completed, 255, '[]', '', $refused, PsalmIncompleteScanException::class];
        yield 'diagnostic on the error stream' => [ExecutionOutcome::Completed, 0, '[]', 'Warning: stderr-canary', $refused, PsalmIncompleteScanException::class];
        yield 'blank error stream' => [ExecutionOutcome::Completed, 2, '{', " \n", 'Syntax error', JsonException::class];
        yield 'issues with a success status' => [ExecutionOutcome::Completed, 0, [$issue], '', $contradicts];
        yield 'no issue with a failure status' => [ExecutionOutcome::Completed, 2, [], '', $contradicts];
        yield 'report cut short' => [ExecutionOutcome::Completed, 2, '[{"type":"TaintedSql"', '', 'Syntax error', JsonException::class];
        yield 'report is not a list' => [ExecutionOutcome::Completed, 2, ['issues' => [$issue]], '', $contradicts];
        yield 'report is an object with a success status' => [ExecutionOutcome::Completed, 0, '{}', '', $contradicts];
        yield 'issue is not an object' => [ExecutionOutcome::Completed, 2, ['TaintedSql'], '', $unsupported];
        yield 'issue that is not a taint issue' => [ExecutionOutcome::Completed, 2, [['type' => 'ParseError'] + $issue], '', $unsupported];
        yield 'taint issue with a long name' => [ExecutionOutcome::Completed, 2, [['type' => 'Tainted' . str_repeat('A', 61)] + $issue], '', $unsupported];
        yield 'issue without a type' => [ExecutionOutcome::Completed, 2, [array_diff_key($issue, ['type' => true])], '', $unsupported];
        yield 'file outside the project' => [ExecutionOutcome::Completed, 2, [['file_path' => '/etc/passwd'] + $issue], '', $unsupported];
        yield 'file outside the analysed source' => [ExecutionOutcome::Completed, 2, [['file_path' => 'ROOT/vendor/autoload.php'] + $issue], '', $outside];
        yield 'file path missing' => [ExecutionOutcome::Completed, 2, [array_diff_key($issue, ['file_path' => true])], '', $unsupported];
        yield 'file path that is not text' => [ExecutionOutcome::Completed, 2, [['file_path' => 7] + $issue], '', $unsupported];
        yield 'line missing' => [ExecutionOutcome::Completed, 2, [array_diff_key($issue, ['line_from' => true])], '', $location];
        yield 'line zero' => [ExecutionOutcome::Completed, 2, [['line_from' => 0] + $issue], '', $location];
        yield 'column is text' => [ExecutionOutcome::Completed, 2, [['column_to' => '77'] + $issue], '', $location];
        yield 'location before the analysed source' => [ExecutionOutcome::Completed, 2, [['file_path' => 'ROOT/vendor/autoload.php', 'column_from' => 0] + $issue], '', $location];
        yield 'type before location' => [ExecutionOutcome::Completed, 2, [['type' => 'ParseError', 'line_to' => 0] + $issue], '', $unsupported];
        yield 'first issue decides' => [ExecutionOutcome::Completed, 2, [['file_path' => 'ROOT/vendor/autoload.php'] + $issue, 'TaintedSql'], '', $outside];
        yield 'later issue is refused too' => [ExecutionOutcome::Completed, 2, [$issue, ['line_to' => -1] + $issue], '', $location];
    }

    private function adapter(): PsalmTaintAdapter
    {
        return new PsalmTaintAdapter('6.21.4', Sha256::from(str_repeat('a', 64)), new SourceScope($this->root, ['src']), $this->workspace);
    }

    /** @return array<string, mixed> */
    private function issue(string $type, string $file, int $lineFrom, int $columnFrom, int $lineTo, int $columnTo): array
    {
        return self::issueAt($type, $this->root . '/' . $file, $lineFrom, $columnFrom, $lineTo, $columnTo);
    }

    /** @return array<string, mixed> */
    private static function issueAt(string $type, string $path, int $lineFrom, int $columnFrom, int $lineTo, int $columnTo): array
    {
        return [
            'link' => 'https://psalm.dev/244', 'severity' => 'error', 'line_from' => $lineFrom, 'line_to' => $lineTo, 'type' => $type,
            'message' => 'Detected tainted message-canary', 'file_name' => 'src/Page.php', 'file_path' => $path,
            'snippet' => 'snippet-canary', 'selected_text' => 'selected-canary', 'from' => 250, 'to' => 306, 'snippet_from' => 230,
            'snippet_to' => 308, 'column_from' => $columnFrom, 'column_to' => $columnTo, 'shortcode' => 244, 'error_level' => -2,
            'taint_trace' => [['file_name' => 'src/Page.php', 'label' => 'trace-canary']], 'other_references' => null,
        ];
    }

    #[Test]
    public function usesTheOfficialFailureFamiliesAndFixedCodes(): void
    {
        foreach ([
            [PsalmUnsupportedVersionException::class, Configuration::class, 9670],
            [PsalmUnauditableSourceException::class, Configuration::class, 9671],
            [PsalmIncompleteScanException::class, Runtime::class, 9672],
            [PsalmInvalidReportException::class, Runtime::class, 9673],
        ] as [$class, $family, $code]) {
            $type = new \ReflectionClass($class);
            $this->assertTrue($type->isFinal());
            $this->assertTrue($type->getConstructor()?->isPrivate());
            $this->assertTrue($type->implementsInterface($family));
            $this->assertTrue($type->isSubclassOf(InvalidArgumentException::class));
            foreach ($type->getMethods(\ReflectionMethod::IS_STATIC) as $factory) {
                if ($factory->isPublic() && $factory->getDeclaringClass()->getName() === $class) {
                    $failure = $factory->invoke(null);
                    $this->assertInstanceOf($class, $failure);
                    $this->assertSame($code, $failure->getCode());
                }
            }
        }
    }
}
