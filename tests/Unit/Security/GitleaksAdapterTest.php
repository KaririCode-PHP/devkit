<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Security;

use InvalidArgumentException;
use JsonException;
use KaririCode\Devkit\Security\BoundedResult;
use KaririCode\Devkit\Security\ExecutionOutcome;
use KaririCode\Devkit\Security\GitleaksAdapter;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Report and log shapes are the ones a real Gitleaks 8.30.1 printed for `gitleaks dir` with `--redact=100`. */
#[CoversClass(GitleaksAdapter::class)]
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
        $this->expectException(InvalidArgumentException::class);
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

        $this->expectException(InvalidArgumentException::class);
        $adapter->arguments();
    }

    #[Test]
    public function doesNotRunWithoutAWorkspace(): void
    {
        $this->expectException(InvalidArgumentException::class);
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
        ], $findings[0]->toArray());
        $this->assertSame('src/Settings.php', $findings[1]->toArray()['subject']);
        $this->assertStringNotContainsString('canary', $findings[0]->canonicalJson() . $findings[1]->canonicalJson());
    }

    #[Test]
    public function acceptsTheLeakCountWithATwoDigitHour(): void
    {
        $leak = json_encode([self::leak('github-pat', 'a.env', 1)], JSON_THROW_ON_ERROR);

        $this->assertCount(1, $this->adapter()->normalize(new BoundedResult(ExecutionOutcome::Completed, 3, $leak, "12:05PM WRN leaks found: 1\n")));
    }

    /** @param list<mixed>|array<string, mixed>|string $report */
    #[Test]
    #[DataProvider('inadmissibleResults')]
    public function rejectsAResultItCannotTrust(ExecutionOutcome $outcome, ?int $exitCode, array|string $report, string $stderr): void
    {
        $rejected = false;

        try {
            $this->adapter()->normalize(new BoundedResult($outcome, $exitCode, \is_string($report) ? $report : json_encode($report, JSON_THROW_ON_ERROR), $stderr));
        } catch (InvalidArgumentException|JsonException) {
            $rejected = true;
        }

        $this->assertTrue($rejected);
    }

    /** @return iterable<string, array{ExecutionOutcome, ?int, list<mixed>|array<string, mixed>|string, string}> */
    public static function inadmissibleResults(): iterable
    {
        $leak = self::leak('github-pat', 'config/app.env', 2);
        $found = "9:40AM WRN leaks found: 1\n";

        yield 'timeout' => [ExecutionOutcome::Timeout, null, '', ''];
        yield 'tool failure' => [ExecutionOutcome::Completed, 1, '[]', "9:40AM ERR stderr-canary\n"];
        yield 'unknown option' => [ExecutionOutcome::Completed, 126, '', 'Error: unknown flag'];
        yield 'leaks with a success status' => [ExecutionOutcome::Completed, 0, [$leak], $found];
        yield 'no leak with the leak status' => [ExecutionOutcome::Completed, 3, [], ''];
        yield 'skipped directory' => [ExecutionOutcome::Completed, 0, [], "9:40AM WRN skipping directory error=\"permission denied\" path=locked\n"];
        yield 'skipped file next to leaks' => [ExecutionOutcome::Completed, 3, [$leak], "9:40AM WRN skipping file: permission denied path=secret\n" . $found];
        yield 'log without the leak count' => [ExecutionOutcome::Completed, 3, [$leak], ''];
        yield 'leak count that differs from the report' => [ExecutionOutcome::Completed, 3, [$leak], "9:40AM WRN leaks found: 2\n"];
        yield 'report cut short' => [ExecutionOutcome::Completed, 3, '[{"RuleID":"github-pat"', $found];
        yield 'report is not a list' => [ExecutionOutcome::Completed, 3, ['leaks' => [$leak]], $found];
        yield 'leak is not an object' => [ExecutionOutcome::Completed, 3, ['github-pat'], $found];
        yield 'secret that is not redacted' => [ExecutionOutcome::Completed, 3, [['Secret' => 'secret-canary'] + $leak], $found];
        yield 'secret missing' => [ExecutionOutcome::Completed, 3, [array_diff_key($leak, ['Secret' => true])], $found];
        yield 'leak behind a symbolic link' => [ExecutionOutcome::Completed, 3, [['SymlinkFile' => 'link'] + $leak], $found];
        yield 'rule missing' => [ExecutionOutcome::Completed, 3, [array_diff_key($leak, ['RuleID' => true])], $found];
        yield 'file outside the project' => [ExecutionOutcome::Completed, 3, [['File' => '../outside.env'] + $leak], $found];
        yield 'absolute file' => [ExecutionOutcome::Completed, 3, [['File' => '/etc/passwd'] + $leak], $found];
        yield 'line zero' => [ExecutionOutcome::Completed, 3, [['StartLine' => 0] + $leak], $found];
        yield 'negative column' => [ExecutionOutcome::Completed, 3, [['StartColumn' => -1] + $leak], $found];
        yield 'line is text' => [ExecutionOutcome::Completed, 3, [['EndLine' => '2'] + $leak], $found];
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
}
