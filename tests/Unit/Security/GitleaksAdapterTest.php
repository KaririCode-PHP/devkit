<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Security;

use InvalidArgumentException;
use JsonException;
use KaririCode\Contract\Exception\Configuration;
use KaririCode\Contract\Exception\Runtime;
use KaririCode\Devkit\Exception\GitleaksIncompleteScanException;
use KaririCode\Devkit\Exception\GitleaksInvalidReportException;
use KaririCode\Devkit\Exception\GitleaksUnauditableProjectException;
use KaririCode\Devkit\Exception\GitleaksUnsupportedVersionException;
use KaririCode\Devkit\Exception\InvalidSecurityFindingException;
use KaririCode\Devkit\Security\BoundedResult;
use KaririCode\Devkit\Security\ExecutionOutcome;
use KaririCode\Devkit\Security\GitleaksAdapter;
use KaririCode\Devkit\Security\PublicValkeyProvenance;
use KaririCode\Devkit\Security\SecurityFindingRecord;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Report and log shapes are the ones a real Gitleaks 8.30.1 printed for `gitleaks dir` with `--redact=100`. */
#[CoversClass(GitleaksIncompleteScanException::class)]
#[CoversClass(GitleaksInvalidReportException::class)]
#[CoversClass(GitleaksUnauditableProjectException::class)]
#[CoversClass(GitleaksUnsupportedVersionException::class)]
#[CoversClass(GitleaksAdapter::class)]
#[CoversClass(PublicValkeyProvenance::class)]
final class GitleaksAdapterTest extends TestCase
{
    private string $root = '';
    private string $workspace = '';

    #[Override]
    protected function setUp(): void
    {
        $base = sys_get_temp_dir() . '/kcode-gitleaks-adapter-' . bin2hex(random_bytes(6));
        $this->root = $base . '/project';
        $this->workspace = $base . '/workspace';
        mkdir($this->root, 0o700, true);
        mkdir($this->workspace, 0o700);
    }

    #[Override]
    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg(\dirname($this->root)));
    }

    #[Test]
    public function supportsStableReleasesWithSeveralAllowlists(): void
    {
        foreach (['8.25.0', '8.30.1', '8.100.0'] as $version) {
            $this->assertTrue(GitleaksAdapter::supports($version), $version);
        }
        foreach (['8.24.3', '7.6.1', '9.0.0', '8.30', 'v8.30.1', '8.30.1-rc1', ''] as $version) {
            $this->assertFalse(GitleaksAdapter::supports($version), $version);
        }
        $this->expectException(GitleaksUnsupportedVersionException::class);
        new GitleaksAdapter('8.24.3', str_repeat('a', 64), $this->root, $this->workspace);
    }

    #[Test]
    public function scansTheProjectDirectoryWithItsOwnConfigurationAndFullRedaction(): void
    {
        $adapter = $this->adapter();

        $this->assertSame('gitleaks', $adapter->id());
        $this->assertNull($adapter->refusal());
        $this->assertSame([
            'dir', '--no-banner', '--no-color', '--redact=100', '--report-format=json', '--report-path=-', '--exit-code=3',
            '--log-level=warn', '--ignore-gitleaks-allow', '--config=' . $this->workspace . '/gitleaks.toml', '.',
        ], $adapter->arguments());
        $configuration = (string) file_get_contents($this->workspace . '/gitleaks.toml');
        $this->assertStringContainsString("[extend]\nuseDefault = true", $configuration);
        $this->assertStringContainsString("paths = ['''^vendor(?:/|$)''', '''^\\.kcode(?:/|$)''']", $configuration);
        // ADR-032: the exception is scoped to one rule, one file name and one line shape, all at once.
        $this->assertStringContainsString(
            "targetRules = [\"generic-api-key\"]\ncondition = \"AND\"\npaths = ['''(?:^|/)kariricode\\.lock$''']\nregexTarget = \"line\"",
            $configuration,
        );
    }

    #[Test]
    public function refusesAProjectWithAnIgnoreFileItCannotDisregard(): void
    {
        file_put_contents($this->root . '/.gitleaksignore', "src/A.php:aws-access-token:3\n");
        $adapter = $this->adapter();
        $this->assertStringContainsString('The project has a .gitleaksignore', (string) $adapter->refusal());

        unlink($this->root . '/.gitleaksignore');
        symlink($this->root . '/missing', $this->root . '/.gitleaksignore');
        $this->assertStringContainsString('The project has a .gitleaksignore', (string) $adapter->refusal());

        $this->expectException(GitleaksUnauditableProjectException::class);
        $adapter->arguments();
    }

    #[Test]
    public function doesNotRunWithoutAWorkspace(): void
    {
        $this->expectException(GitleaksUnauditableProjectException::class);
        new GitleaksAdapter('8.30.1', str_repeat('a', 64), $this->root, $this->workspace . '/missing')->arguments();
    }

    #[Test]
    public function reportsNoFindingForACleanScan(): void
    {
        $this->assertSame([], $this->adapter()->normalize(new BoundedResult(ExecutionOutcome::Completed, 0, "[]\n", '')));
    }

    #[Test]
    public function keepsRuleAndLocationOnly(): void
    {
        $leaks = [self::leak('github-pat', 'config/app.env', 2), self::leak('aws-access-token', 'src/Settings.php', 3), self::leak('aws-access-token', 'src/Settings.php', 3)];
        $findings = $this->adapter()->normalize(new BoundedResult(ExecutionOutcome::Completed, 3, json_encode($leaks, JSON_THROW_ON_ERROR), "9:40AM WRN leaks found: 3\n"));

        $this->assertCount(2, $findings);
        $this->assertSame([
            'category' => 'secret', 'confidence' => 'unknown', 'cve' => null, 'cvss_tenths' => null, 'cvss_vector' => null, 'cwe' => null,
            'line' => 2, 'occurrence' => '2:14-2:53', 'provider' => 'gitleaks', 'provider_sha256' => str_repeat('a', 64),
            'provider_version' => '8.30.1', 'rule' => 'github-pat', 'schema_version' => '1.0', 'severity' => 'unknown',
            'subject' => 'config/app.env', 'subject_kind' => 'source',
        ], SecurityFindingRecord::fields($findings[0]));
        $this->assertSame('src/Settings.php', SecurityFindingRecord::fields($findings[1])['subject']);
        $this->assertStringNotContainsString('canary', SecurityFindingRecord::canonicalJson($findings[0]) . SecurityFindingRecord::canonicalJson($findings[1]));
    }

    #[Test]
    #[Group('fail-closed')]
    public function refusesSyntheticIdentityEvenWhenThePublicAssignmentMatches(): void
    {
        $relative = '.github/workflows/ci.yml';
        $source = $this->root . '/' . $relative;
        mkdir(\dirname($source), 0o700, true);
        $manifest = $this->root . '/composer.json';
        $record = json_decode((string) file_get_contents(__DIR__ . '/../../../resources/security/public-valkey-provenance.json'), true, flags: JSON_THROW_ON_ERROR);
        $line = strtr($record['occurrences'][0]['assignment'], ['{revision}' => $record['revision']]);
        $finding = ['StartColumn' => 4, 'EndColumn' => 58] + self::leak('generic-api-key', $relative, 38);
        $result = new BoundedResult(ExecutionOutcome::Completed, 3, json_encode([$finding], JSON_THROW_ON_ERROR), "9:40AM WRN leaks found: 1\n");
        $adapter = $this->adapter();

        file_put_contents($manifest, '{"name":"kariricode/redis"}');
        file_put_contents($source, str_repeat("# fixture\n", 37) . $line . "\n");
        $classified = $adapter->normalize($result);
        $this->assertCount(1, $classified);
        $this->assertSame('unknown', SecurityFindingRecord::fields($classified[0])['severity']);
        $this->assertSame('secret', SecurityFindingRecord::fields($classified[0])['category']);
        $this->assertSame('generic-api-key', SecurityFindingRecord::fields($classified[0])['rule']);

        foreach ([
            ['{"name":"kariricode/other"}', "env:\n{$line}\n"],
            ['{', "env:\n{$line}\n"],
            ['{"name":"kariricode/redis"}', "env:\n{$line} # extra text\n"],
            ['{"name":"kariricode/redis"}', "env:\n" . str_replace('c9494', 'a9494', $line) . "\n"],
            ['{"name":"kariricode/redis"}', "{$line}\n"],
        ] as [$manifestBytes, $sourceBytes]) {
            file_put_contents($manifest, $manifestBytes);
            file_put_contents($source, $sourceBytes);
            $this->assertSame('unknown', SecurityFindingRecord::fields($adapter->normalize($result)[0])['severity']);
        }

        file_put_contents($source, str_repeat("# fixture\n", 37) . $line . "\n");
        foreach ([['StartColumn' => 5], ['RuleID' => 'github-pat'], ['EndLine' => 3]] as $change) {
            $modified = new BoundedResult(ExecutionOutcome::Completed, 3, json_encode([$change + $finding], JSON_THROW_ON_ERROR), "9:40AM WRN leaks found: 1\n");
            $this->assertSame('unknown', SecurityFindingRecord::fields($adapter->normalize($modified)[0])['severity']);
        }

        unlink($source);
        $this->assertSame('unknown', SecurityFindingRecord::fields($adapter->normalize($result)[0])['severity']);
        file_put_contents($this->root . '/copy', "env:\n{$line}\n");
        symlink($this->root . '/copy', $source);
        $this->assertSame('unknown', SecurityFindingRecord::fields($adapter->normalize($result)[0])['severity']);
    }

    #[Test]
    #[Group('fail-closed')]
    public function refusesAnAbsentOrChangedBundledProvenanceRecord(): void
    {
        $test = new \ReflectionMethod(PublicValkeyProvenance::class, 'verifiedRecord');
        $bytes = (string) file_get_contents(__DIR__ . '/../../../resources/security/public-valkey-provenance.json');
        $this->assertTrue($test->invoke(null, $bytes));
        foreach ([false, '', '{', $bytes . "\n", str_replace('451', '452', $bytes)] as $changed) {
            $this->assertFalse($test->invoke(null, $changed));
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function refusesMissingAndModifiedSourceDigest(): void
    {
        $test = new \ReflectionMethod(PublicValkeyProvenance::class, 'hasDigest');
        $content = "public provenance fixture\n";
        $digest = hash('sha256', $content);
        $this->assertTrue($test->invoke(null, $content, $digest));
        foreach ([null, '', $content . "\n", str_replace('public', 'private', $content)] as $changed) {
            $this->assertFalse($test->invoke(null, $changed, $digest));
        }
    }

    #[Test]
    public function acceptsTheLeakCountWithATwoDigitHour(): void
    {
        $leak = json_encode([self::leak('github-pat', 'a.env', 1)], JSON_THROW_ON_ERROR);

        $this->assertCount(1, $this->adapter()->normalize(new BoundedResult(ExecutionOutcome::Completed, 3, $leak, "12:05PM WRN leaks found: 1\n")));
    }

    /** @param list<mixed>|array<string, mixed>|string $report */
    #[Group('fail-closed')]
    #[Test]
    #[DataProvider('inadmissibleResults')]
    public function rejectsAResultItCannotTrust(ExecutionOutcome $outcome, ?int $exitCode, array|string $report, string $stderr, string $message, string $class = GitleaksInvalidReportException::class): void
    {
        try {
            $this->adapter()->normalize(new BoundedResult($outcome, $exitCode, \is_string($report) ? $report : json_encode($report, JSON_THROW_ON_ERROR), $stderr));
            $this->fail('An inadmissible result was admitted.');
        } catch (InvalidArgumentException|JsonException $exception) {
            $this->assertSame([$class, $message], [$exception::class, $exception->getMessage()]);
        }
    }

    /** @return iterable<string, array{0: ExecutionOutcome, 1: ?int, 2: list<mixed>|array<string, mixed>|string, 3: string, 4: string, 5?: string}> */
    public static function inadmissibleResults(): iterable
    {
        $leak = self::leak('github-pat', 'config/app.env', 2);
        $found = "9:40AM WRN leaks found: 1\n";
        $refused = 'Gitleaks did not produce an admissible result.';
        $contradicts = 'Gitleaks exit status or log contradicts its report.';
        $unsupported = 'Unsupported or unredacted Gitleaks finding.';
        $location = 'Invalid Gitleaks finding location.';

        yield 'timeout' => [ExecutionOutcome::Timeout, null, '', '', $refused, GitleaksIncompleteScanException::class];
        yield 'tool failure' => [ExecutionOutcome::Completed, 1, '[]', "9:40AM ERR stderr-canary\n", $refused, GitleaksIncompleteScanException::class];
        yield 'unknown option' => [ExecutionOutcome::Completed, 126, '', 'Error: unknown flag', $refused, GitleaksIncompleteScanException::class];
        yield 'tool failure before its output is read' => [ExecutionOutcome::Completed, 1, '{', '', $refused, GitleaksIncompleteScanException::class];
        yield 'leaks with a success status' => [ExecutionOutcome::Completed, 0, [$leak], $found, $contradicts];
        yield 'no leak with the leak status' => [ExecutionOutcome::Completed, 3, [], '', $contradicts];
        yield 'skipped directory' => [ExecutionOutcome::Completed, 0, [], "9:40AM WRN skipping directory error=\"permission denied\" path=locked\n", $contradicts];
        yield 'skipped file next to leaks' => [ExecutionOutcome::Completed, 3, [$leak], "9:40AM WRN skipping file: permission denied path=secret\n" . $found, $contradicts];
        yield 'log without the leak count' => [ExecutionOutcome::Completed, 3, [$leak], '', $contradicts];
        yield 'leak count that differs from the report' => [ExecutionOutcome::Completed, 3, [$leak], "9:40AM WRN leaks found: 2\n", $contradicts];
        yield 'leak count with a three-digit hour' => [ExecutionOutcome::Completed, 3, [$leak], "100:40AM WRN leaks found: 1\n", $contradicts];
        yield 'report cut short' => [ExecutionOutcome::Completed, 3, '[{"RuleID":"github-pat"', $found, 'Syntax error', JsonException::class];
        yield 'report nested too deep' => [ExecutionOutcome::Completed, 3, str_repeat('[', 17) . str_repeat(']', 17), $found, 'Maximum stack depth exceeded', JsonException::class];
        yield 'report is not a list' => [ExecutionOutcome::Completed, 3, ['leaks' => [$leak]], $found, 'Invalid Gitleaks report.'];
        yield 'report is not a list and the log is wrong' => [ExecutionOutcome::Completed, 0, '{}', 'skipped', 'Invalid Gitleaks report.'];
        yield 'leak is not an object' => [ExecutionOutcome::Completed, 3, ['github-pat'], $found, $unsupported];
        yield 'secret that is not redacted' => [ExecutionOutcome::Completed, 3, [['Secret' => 'secret-canary'] + $leak], $found, $unsupported];
        yield 'secret missing' => [ExecutionOutcome::Completed, 3, [array_diff_key($leak, ['Secret' => true])], $found, $unsupported];
        yield 'leak behind a symbolic link' => [ExecutionOutcome::Completed, 3, [['SymlinkFile' => 'link'] + $leak], $found, $unsupported];
        yield 'symbolic link that is not text' => [ExecutionOutcome::Completed, 3, [['SymlinkFile' => 7] + $leak], $found, $unsupported];
        yield 'symbolic link that is null' => [ExecutionOutcome::Completed, 3, [['SymlinkFile' => null] + $leak], $found, $unsupported];
        yield 'symbolic link not stated' => [ExecutionOutcome::Completed, 3, [array_diff_key($leak, ['SymlinkFile' => true])], $found, $unsupported];
        yield 'rule missing' => [ExecutionOutcome::Completed, 3, [array_diff_key($leak, ['RuleID' => true])], $found, $unsupported];
        yield 'file that is not text' => [ExecutionOutcome::Completed, 3, [['File' => 7] + $leak], $found, $unsupported];
        yield 'file outside the project' => [ExecutionOutcome::Completed, 3, [['File' => '../outside.env'] + $leak], $found, 'Invalid source location.', InvalidSecurityFindingException::class];
        yield 'absolute file' => [ExecutionOutcome::Completed, 3, [['File' => '/etc/passwd'] + $leak], $found, 'Invalid source location.', InvalidSecurityFindingException::class];
        yield 'line zero' => [ExecutionOutcome::Completed, 3, [['StartLine' => 0] + $leak], $found, 'Invalid source location.', InvalidSecurityFindingException::class];
        yield 'negative column' => [ExecutionOutcome::Completed, 3, [['StartColumn' => -1] + $leak], $found, $location];
        yield 'line is text' => [ExecutionOutcome::Completed, 3, [['EndLine' => '2'] + $leak], $found, $location];
        yield 'column missing' => [ExecutionOutcome::Completed, 3, [array_diff_key($leak, ['EndColumn' => true])], $found, $location];
        yield 'unredacted secret before a wrong location' => [ExecutionOutcome::Completed, 3, [['Secret' => 'x', 'StartLine' => -1] + $leak], $found, $unsupported];
        yield 'wrong location before a file outside the project' => [ExecutionOutcome::Completed, 3, [['EndColumn' => -1, 'File' => '../x'] + $leak], $found, $location];
        yield 'first leak decides' => [ExecutionOutcome::Completed, 3, [['StartColumn' => -1] + $leak, 'github-pat'], "9:40AM WRN leaks found: 2\n", $location];
        yield 'later leak is refused too' => [ExecutionOutcome::Completed, 3, [$leak, ['File' => '/etc/passwd'] + $leak], "9:40AM WRN leaks found: 2\n", 'Invalid source location.', InvalidSecurityFindingException::class];
    }

    private function adapter(): GitleaksAdapter
    {
        return new GitleaksAdapter('8.30.1', str_repeat('a', 64), $this->root, $this->workspace);
    }

    /** @return array<string, mixed> */
    private static function leak(string $rule, string $file, int $line): array
    {
        return [
            'RuleID' => $rule, 'Description' => 'description-canary', 'StartLine' => $line, 'EndLine' => $line, 'StartColumn' => 14, 'EndColumn' => 53,
            'Match' => 'REDACTED', 'Secret' => 'REDACTED', 'File' => $file, 'SymlinkFile' => '', 'Commit' => '', 'Entropy' => 4.9,
            'Author' => '', 'Email' => '', 'Date' => '', 'Message' => '', 'Tags' => [], 'Fingerprint' => $file . ':' . $rule . ':' . $line,
        ];
    }

    #[Test]
    public function usesTheOfficialFailureFamiliesAndFixedCodes(): void
    {
        foreach ([
            [GitleaksUnsupportedVersionException::class, Configuration::class, 9680],
            [GitleaksUnauditableProjectException::class, Configuration::class, 9681],
            [GitleaksIncompleteScanException::class, Runtime::class, 9682],
            [GitleaksInvalidReportException::class, Runtime::class, 9683],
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
