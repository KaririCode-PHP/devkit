<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Security;

use InvalidArgumentException;
use JsonException;
use KaririCode\Devkit\Security\BoundedResult;
use KaririCode\Devkit\Security\ComposerAuditAdapter;
use KaririCode\Devkit\Security\ExecutionOutcome;
use KaririCode\Devkit\Security\SecurityFinding;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Report shapes are the ones real Composer 2.8.0–2.11.3 binaries printed for the reference locks. */
#[CoversClass(ComposerAuditAdapter::class)]
final class ComposerAuditAdapterTest extends TestCase
{
    private const string CLEAN = '{"advisories":[],"abandoned":[]}';
    private const string ONE_ADVISORY = '{"advisories":{"erusev/parsedown":[{"advisoryId":"PKSA-x5pn-v2gj-rt1g","packageName":"erusev/parsedown","affectedVersions":"<1.7.2","title":"title-canary","cve":"CVE-2019-10905","link":"https://link-canary.example","severity":"high"}]},"abandoned":[]}';
    private const string TWO_PACKAGES = '{"advisories":{"erusev/parsedown":[{"advisoryId":"PKSA-x5pn-v2gj-rt1g","packageName":"erusev/parsedown","cve":"CVE-2019-10905","severity":"high"},{"advisoryId":"PKSA-m4n3-db3z-ggrg","packageName":"erusev/parsedown","cve":"CVE-2018-1000162","severity":"medium"}],"paragonie/random_compat":[{"advisoryId":"PKSA-cncr-q695-v65g","packageName":"paragonie/random_compat","cve":null,"severity":"low"}]},"abandoned":[]}';
    private const string ABANDONED = '{"advisories":[],"abandoned":{"fzaninotto/faker":null}}';
    private const string MIXED = '{"advisories":{"erusev/parsedown":[{"advisoryId":"PKSA-x5pn-v2gj-rt1g","packageName":"erusev/parsedown","cve":"CVE-2019-10905","severity":"high"}]},"abandoned":{"fzaninotto/faker":"fakerphp/faker"}}';
    private const array AUDIT = ['audit', '--locked', '--format=json', '--abandoned=fail', '--no-plugins', '--no-scripts', '--no-interaction', '--no-ansi'];

    private string $root = '';

    #[Override]
    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/kcode-composer-adapter-' . bin2hex(random_bytes(6));
        mkdir($this->root . '/.kcode', 0o700, true);
        foreach (['', '/.kcode'] as $directory) {
            file_put_contents($this->root . $directory . '/composer.json', '{"require":{}}');
            file_put_contents($this->root . $directory . '/composer.lock', '{}');
        }
    }

    #[Override]
    protected function tearDown(): void
    {
        foreach (['/.kcode/composer.json', '/.kcode/composer.lock', '/composer.json', '/composer.lock'] as $file) {
            @unlink($this->root . $file);
        }
        rmdir($this->root . '/.kcode');
        rmdir($this->root);
    }

    #[Test]
    public function declaresThePinnedJsonAuditInvocation(): void
    {
        $adapter = new ComposerAuditAdapter('2.11.3', str_repeat('a', 64), $this->root);

        $this->assertSame('composer-audit', $adapter->id());
        $this->assertSame('composer.lock', $adapter->lock());
        $this->assertNull($adapter->refusal());
        $this->assertSame(self::AUDIT, $adapter->arguments());
    }

    #[Test]
    public function auditsTheToolchainLockAsASeparateProvider(): void
    {
        $adapter = new ComposerAuditAdapter('2.11.3', str_repeat('a', 64), $this->root, true);

        $this->assertSame('composer-audit-toolchain', $adapter->id());
        $this->assertSame('.kcode/composer.lock', $adapter->lock());
        $this->assertNull($adapter->refusal());
        $this->assertSame([...self::AUDIT, '--working-dir=.kcode'], $adapter->arguments());
        $record = $adapter->normalize(new BoundedResult(ExecutionOutcome::Completed, 1, self::ONE_ADVISORY, ''))[0]->toArray();
        $this->assertSame('composer-audit-toolchain', $record['provider']);
    }

    #[Test]
    #[DataProvider('unreliableTargets')]
    public function refusesATargetItCannotAuditReliably(bool $toolchain, ?string $manifest, bool $lock, string $reason): void
    {
        $directory = $this->root . ($toolchain ? '/.kcode' : '');
        null === $manifest ? unlink($directory . '/composer.json') : file_put_contents($directory . '/composer.json', $manifest);
        if (! $lock) {
            unlink($directory . '/composer.lock');
        }
        $adapter = new ComposerAuditAdapter('2.11.3', str_repeat('a', 64), $this->root, $toolchain);

        $this->assertStringContainsString($reason, (string) $adapter->refusal());
        $this->assertNull(new ComposerAuditAdapter('2.11.3', str_repeat('a', 64), $this->root, ! $toolchain)->refusal());
        $this->expectException(InvalidArgumentException::class);
        $adapter->arguments();
    }

    /** @return iterable<string, array{bool, ?string, bool, string}> */
    public static function unreliableTargets(): iterable
    {
        yield 'project manifest missing' => [false, null, true, 'composer.lock are required in the project root'];
        yield 'project lock missing' => [false, '{}', false, 'composer.lock are required in the project root'];
        yield 'project manifest too large' => [false, '{"description":"' . str_repeat('a', 1_048_576) . '"}', true, 'at most 1 MiB'];
        yield 'toolchain manifest missing' => [true, null, true, 'run kcode init first'];
        yield 'toolchain lock missing' => [true, '{}', false, 'run kcode init first'];
        yield 'manifest is not JSON' => [false, '{', true, 'not a valid JSON object'];
        yield 'manifest is a list' => [true, '[]', true, 'not a valid JSON object'];
        yield 'config is not an object' => [false, '{"config":[]}', true, 'config.audit or config.policy'];
        yield 'ignored advisories' => [false, '{"config":{"audit":{"ignore":["PKSA-x5pn-v2gj-rt1g"]}}}', true, 'config.audit or config.policy'];
        yield 'custom policy in the toolchain' => [true, '{"config":{"policy":{}}}', true, 'config.audit or config.policy'];
        yield 'packagist disabled in a list' => [false, '{"repositories":[{"packagist.org":false}]}', true, 'disables packagist.org'];
        yield 'packagist disabled in a map' => [true, '{"repositories":{"packagist.org":false}}', true, 'disables packagist.org'];
        yield 'packagist disabled by its legacy name' => [false, '{"repositories":[{"type":"vcs","url":"https://example.org/r.git"},{"packagist":false}]}', true, 'disables packagist.org'];
    }

    #[Test]
    public function acceptsOrdinaryRepositoryAndConfigSettings(): void
    {
        file_put_contents($this->root . '/composer.json', '{"repositories":[{"type":"vcs","url":"https://example.org/r.git"},{"packagist.org":true}],"config":{"sort-packages":true},"extra":{"audit":false}}');

        $this->assertNull(new ComposerAuditAdapter('2.11.3', str_repeat('a', 64), $this->root)->refusal());
        file_put_contents($this->root . '/composer.json', '{"repositories":"not-a-map"}');
        $this->assertNull(new ComposerAuditAdapter('2.11.3', str_repeat('a', 64), $this->root)->refusal());
    }

    #[Test]
    #[DataProvider('versions')]
    public function supportsStableComposerTwoFromTwoEight(string $version, bool $supported): void
    {
        $this->assertSame($supported, ComposerAuditAdapter::supports($version));
        if (! $supported) {
            $this->expectException(InvalidArgumentException::class);
        }
        $this->assertInstanceOf(ComposerAuditAdapter::class, new ComposerAuditAdapter($version, str_repeat('a', 64), $this->root));
    }

    /** @return iterable<string, array{string, bool}> */
    public static function versions(): iterable
    {
        yield 'first with audit --abandoned' => ['2.8.0', true];
        yield 'bitmask exit' => ['2.9.8', true];
        yield 'current' => ['2.11.3', true];
        yield 'two-digit minor' => ['2.10.0', true];
        yield 'no --abandoned option' => ['2.7.9', false];
        yield 'long-term 2.2' => ['2.2.33', false];
        yield 'release candidate' => ['2.10.0-RC1', false];
        yield 'next major' => ['3.0.0', false];
        yield 'not a version' => ['latest', false];
        yield 'two components' => ['2.11', false];
    }

    #[Test]
    public function normalizesAdvisoriesWithoutTitlesOrLinks(): void
    {
        $findings = $this->normalize('2.11.3', self::ONE_ADVISORY, 1);

        $this->assertCount(1, $findings);
        $record = $findings[0]->toArray();
        $this->assertSame('sca', $record['category']);
        $this->assertSame('package', $record['subject_kind']);
        $this->assertSame('erusev/parsedown', $record['subject']);
        $this->assertSame('PKSA-x5pn-v2gj-rt1g', $record['rule']);
        $this->assertSame('CVE-2019-10905', $record['cve']);
        $this->assertSame('high', $record['severity']);
        $this->assertSame('2.11.3', $record['provider_version']);
        $this->assertStringNotContainsString('canary', $findings[0]->canonicalJson());
    }

    #[Test]
    public function keepsAnAdvisoryWithoutCveAndReportsUnknownSeverityAsUnknown(): void
    {
        $withoutSeverity = str_replace('"severity":"low"', '"severity":null', self::TWO_PACKAGES);
        $bySubject = [];
        foreach ($this->normalize('2.11.3', $withoutSeverity, 1) as $finding) {
            $bySubject[(string) $finding->toArray()['subject']][] = $finding->toArray();
        }

        $this->assertCount(2, $bySubject['erusev/parsedown']);
        $this->assertNull($bySubject['paragonie/random_compat'][0]['cve']);
        $this->assertSame('unknown', $bySubject['paragonie/random_compat'][0]['severity']);
        $unlisted = str_replace('"severity":"high"', '"severity":"catastrophic"', self::ONE_ADVISORY);
        $this->assertSame('unknown', $this->normalize('2.11.3', $unlisted, 1)[0]->toArray()['severity']);
    }

    #[Test]
    public function reportsAbandonedPackagesAsFindingsOfUnknownSeverity(): void
    {
        $record = $this->normalize('2.11.3', self::ABANDONED, 1)[0]->toArray();

        $this->assertSame('fzaninotto/faker', $record['subject']);
        $this->assertSame('composer-abandoned', $record['rule']);
        $this->assertSame('unknown', $record['severity']);
        $this->assertCount(2, $this->normalize('2.11.3', self::MIXED, 1));
    }

    #[Test]
    #[DataProvider('exitStatuses')]
    public function acceptsOnlyTheExitStatusOfTheDeclaredVersion(string $version, string $report, int $expected): void
    {
        $this->assertIsArray($this->normalize($version, $report, $expected));

        foreach ([0, 1, 2, 3, 4, 100, 255] as $exitCode) {
            if ($exitCode === $expected) {
                continue;
            }

            try {
                $this->normalize($version, $report, $exitCode);
                $this->fail("Composer {$version} exit {$exitCode} was accepted.");
            } catch (InvalidArgumentException $exception) {
                $this->assertSame('Composer audit exit status contradicts its report.', $exception->getMessage());
            }
        }
    }

    /** @return iterable<string, array{string, string, int}> */
    public static function exitStatuses(): iterable
    {
        foreach (['2.8.0', '2.8.3'] as $version) {
            yield "{$version} clean" => [$version, self::CLEAN, 0];
            yield "{$version} counts two vulnerable packages" => [$version, self::TWO_PACKAGES, 2];
            yield "{$version} counts one abandoned package" => [$version, self::ABANDONED, 1];
            yield "{$version} counts both" => [$version, self::MIXED, 2];
        }
        foreach (['2.8.4', '2.8.12', '2.9.8'] as $version) {
            yield "{$version} clean" => [$version, self::CLEAN, 0];
            yield "{$version} vulnerable bit" => [$version, self::TWO_PACKAGES, 1];
            yield "{$version} abandoned bit" => [$version, self::ABANDONED, 2];
            yield "{$version} both bits" => [$version, self::MIXED, 3];
        }
        foreach (['2.10.0', '2.11.3'] as $version) {
            yield "{$version} clean" => [$version, self::CLEAN, 0];
            yield "{$version} vulnerable" => [$version, self::TWO_PACKAGES, 1];
            yield "{$version} abandoned" => [$version, self::ABANDONED, 1];
            yield "{$version} both" => [$version, self::MIXED, 1];
        }
    }

    #[Test]
    public function acceptsTheEmptySectionsOfLaterReleasesAndTheNoPackageNotice(): void
    {
        $this->assertSame([], $this->normalize('2.10.3', '{"advisories":[],"abandoned":[],"filter":[]}', 0));
        $this->assertSame([], $this->normalize('2.11.3', '{"advisories":{},"abandoned":{},"filter":[],"cooldown":[]}', 0));
        $this->assertSame([], $this->normalize('2.11.3', '', 0, "No packages - skipping audit.\n"));
    }

    #[Test]
    #[DataProvider('inadmissibleResults')]
    public function rejectsInadmissibleResults(string $report, int $exitCode, string $stderr): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->normalize('2.11.3', $report, $exitCode, $stderr);
    }

    /** @return iterable<string, array{string, int, string}> */
    public static function inadmissibleResults(): iterable
    {
        yield 'warning on stderr' => [self::CLEAN, 0, 'Composer could not detect the root package version'];
        yield 'no-package notice with a failure status' => ['', 1, 'No packages - skipping audit.'];
        yield 'no-package notice with a report' => [self::CLEAN, 0, 'No packages - skipping audit.'];
        yield 'report without advisories' => ['{"abandoned":[]}', 0, ''];
        yield 'report without abandoned' => ['{"advisories":[]}', 0, ''];
        yield 'report is a list' => ['[]', 0, ''];
        yield 'ignored advisories' => ['{"advisories":[],"ignored-advisories":{"erusev/parsedown":[]},"abandoned":[]}', 0, ''];
        yield 'unreachable repositories' => ['{"advisories":[],"unreachable-repositories":["https://example.org"],"abandoned":[]}', 0, ''];
        yield 'filter match' => ['{"advisories":[],"abandoned":[],"filter":{"erusev/parsedown":[]},"cooldown":[]}', 1, ''];
        yield 'cooldown match' => ['{"advisories":[],"abandoned":[],"filter":[],"cooldown":{"erusev/parsedown":{}}}', 1, ''];
        yield 'unknown section' => ['{"advisories":[],"abandoned":[],"licenses":[]}', 0, ''];
        yield 'advisories is a list' => ['{"advisories":["erusev/parsedown"],"abandoned":[]}', 1, ''];
        yield 'numeric package name' => ['{"advisories":{"123":[{"advisoryId":"PKSA-1","packageName":"123"}]},"abandoned":[]}', 1, ''];
        yield 'package name without vendor' => ['{"advisories":[],"abandoned":{"faker":null}}', 1, ''];
        yield 'uppercase package name' => ['{"advisories":[],"abandoned":{"Fzaninotto/Faker":null}}', 1, ''];
        yield 'empty advisory list' => ['{"advisories":{"erusev/parsedown":[]},"abandoned":[]}', 1, ''];
        yield 'advisory for another package' => [str_replace('"packageName":"erusev/parsedown"', '"packageName":"other/package"', self::ONE_ADVISORY), 1, ''];
        yield 'advisory without identifier' => ['{"advisories":{"erusev/parsedown":[{"packageName":"erusev/parsedown"}]},"abandoned":[]}', 1, ''];
        yield 'advisory identifier with a space' => [str_replace('PKSA-x5pn-v2gj-rt1g', 'PKSA x5pn', self::ONE_ADVISORY), 1, ''];
        yield 'malformed CVE' => [str_replace('CVE-2019-10905', 'cve-2019', self::ONE_ADVISORY), 1, ''];
        yield 'abandoned replacement is not a name' => ['{"advisories":[],"abandoned":{"fzaninotto/faker":{"name":"x"}}}', 1, ''];
    }

    #[Test]
    public function rejectsOutputThatIsNotJsonAndProcessesThatDidNotComplete(): void
    {
        $adapter = new ComposerAuditAdapter('2.11.3', str_repeat('a', 64), $this->root);

        try {
            $adapter->normalize(new BoundedResult(ExecutionOutcome::Completed, 1, 'In JsonFile.php line 401:', ''));
            $this->fail('Non-JSON output was accepted.');
        } catch (JsonException) {
            $this->addToAssertionCount(1);
        }

        $this->expectException(InvalidArgumentException::class);
        $adapter->normalize(new BoundedResult(ExecutionOutcome::Timeout, null, '', ''));
    }

    /** @return list<SecurityFinding> */
    private function normalize(string $version, string $report, int $exitCode, string $stderr = ''): array
    {
        return new ComposerAuditAdapter($version, str_repeat('a', 64), $this->root)
            ->normalize(new BoundedResult(ExecutionOutcome::Completed, $exitCode, $report, $stderr));
    }
}
