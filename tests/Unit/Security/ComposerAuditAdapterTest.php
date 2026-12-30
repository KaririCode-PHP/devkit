<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Security;

use InvalidArgumentException;
use JsonException;
use KaririCode\Contract\Exception\Runtime;
use KaririCode\Devkit\Exception\IncompleteComposerAuditException;
use KaririCode\Devkit\Exception\InvalidComposerAuditJsonException;
use KaririCode\Devkit\Exception\InvalidComposerAuditReportException;
use KaririCode\Devkit\Exception\InvalidSecurityFindingException;
use KaririCode\Devkit\Exception\UnauditableComposerLockException;
use KaririCode\Devkit\Exception\UnsupportedComposerAuditVersionException;
use KaririCode\Devkit\Security\BoundedResult;
use KaririCode\Devkit\Security\ComposerAuditAdapter;
use KaririCode\Devkit\Security\ExecutionOutcome;
use KaririCode\Devkit\Security\SecurityFinding;
use KaririCode\Devkit\Security\SecurityFindingRecord;
use KaririCode\Devkit\ValueObject\Sha256;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Report shapes are the ones real Composer 2.8.0–2.11.3 binaries printed for the reference locks. */
#[CoversClass(ComposerAuditAdapter::class)]
#[CoversClass(UnsupportedComposerAuditVersionException::class)]
#[CoversClass(UnauditableComposerLockException::class)]
#[CoversClass(IncompleteComposerAuditException::class)]
#[CoversClass(InvalidComposerAuditJsonException::class)]
#[CoversClass(InvalidComposerAuditReportException::class)]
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
        $adapter = new ComposerAuditAdapter('2.11.3', Sha256::from(str_repeat('a', 64)), $this->root);

        $this->assertSame('composer-audit', $adapter->id());
        $this->assertSame('composer.lock', $adapter->lock());
        $this->assertNull($adapter->refusal());
        $this->assertSame(self::AUDIT, $adapter->arguments());
    }

    #[Test]
    public function auditsTheToolchainLockAsASeparateProvider(): void
    {
        $adapter = new ComposerAuditAdapter('2.11.3', Sha256::from(str_repeat('a', 64)), $this->root, true);

        $this->assertSame('composer-audit-toolchain', $adapter->id());
        $this->assertSame('.kcode/composer.lock', $adapter->lock());
        $this->assertNull($adapter->refusal());
        $this->assertSame([...self::AUDIT, '--working-dir=.kcode'], $adapter->arguments());
        $record = SecurityFindingRecord::fields($adapter->normalize(new BoundedResult(ExecutionOutcome::Completed, 1, self::ONE_ADVISORY, ''))[0]);
        $this->assertSame('composer-audit-toolchain', $record['provider']);
    }

    #[Test]
    public function acceptsRetainedSecureTransportDefaults(): void
    {
        $manifest = '{"config":{"secure-http":true,"disable-tls":false},"repositories":[{"type":"composer","url":"https://example.invalid","options":{"ssl":{"verify_peer":true,"verify_peer_name":true,"allow_self_signed":false}}}]}';
        file_put_contents($this->root . '/composer.json', $manifest);
        self::assertNull(new ComposerAuditAdapter('2.11.3', Sha256::from(str_repeat('a', 64)), $this->root)->governedTransportRefusal());
    }

    #[Test]
    #[DataProvider('unsafeTransportManifests')]
    public function refusesUnsafeTransportConfiguration(string $manifest): void
    {
        file_put_contents($this->root . '/composer.json', $manifest);
        file_put_contents($this->root . '/.kcode/composer.json', $manifest);
        foreach ([false, true] as $toolchain) {
            $adapter = new ComposerAuditAdapter('2.11.3', Sha256::from(str_repeat('a', 64)), $this->root, $toolchain);
            self::assertSame('The audited composer.json overrides secure transport or certificate authority settings.', $adapter->governedTransportRefusal());
            self::assertNull($adapter->refusal(), 'The legacy direct-only adapter retains its original refusal contract.');
        }
    }

    /** @return iterable<string, array{string}> */
    public static function unsafeTransportManifests(): iterable
    {
        yield 'insecure HTTP' => ['{"config":{"secure-http":false}}'];
        yield 'disabled TLS' => ['{"config":{"disable-tls":true}}'];
        yield 'CA file' => ['{"config":{"cafile":"/untrusted/ca.pem"}}'];
        yield 'CA path' => ['{"config":{"capath":"/untrusted/certs"}}'];
        yield 'ambiguous boolean' => ['{"config":{"secure-http":"true"}}'];
        yield 'repository peer verification' => ['{"repositories":[{"type":"composer","url":"https://example.invalid","options":{"ssl":{"verify_peer":false}}}]}'];
        yield 'repository peer name verification' => ['{"repositories":{"mirror":{"type":"composer","url":"https://example.invalid","options":{"ssl":{"verify_peer_name":false}}}}}'];
        yield 'repository allows self signed' => ['{"repositories":[{"options":{"ssl":{"allow_self_signed":true}}}]}'];
        yield 'repository CA path' => ['{"repositories":[{"options":{"ssl":{"capath":"/untrusted/certs"}}}]}'];
        yield 'repository CA file' => ['{"repositories":[{"options":{"ssl":{"cafile":"/untrusted/ca.pem"}}}]}'];
        yield 'repository peer identity' => ['{"repositories":[{"options":{"ssl":{"peer_name":"example.invalid"}}}]}'];
        yield 'repository proxy' => ['{"repositories":[{"options":{"http":{"proxy":"tcp://other.example.invalid:80"}}}]}'];
        yield 'repository malformed SSL' => ['{"repositories":[{"options":{"ssl":true}}]}'];
        yield 'repository malformed options' => ['{"repositories":[{"options":true}]}'];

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
        $adapter = new ComposerAuditAdapter('2.11.3', Sha256::from(str_repeat('a', 64)), $this->root, $toolchain);

        $this->assertSame($reason, $adapter->refusal());
        $this->assertNull(new ComposerAuditAdapter('2.11.3', Sha256::from(str_repeat('a', 64)), $this->root, ! $toolchain)->refusal());
        $this->expectException(UnauditableComposerLockException::class);
        $this->expectExceptionCode(9602);
        $this->expectExceptionMessage('The Composer lock cannot be audited reliably.');
        $adapter->arguments();
    }

    /** @return iterable<string, array{bool, ?string, bool, string}> */
    public static function unreliableTargets(): iterable
    {
        $project = 'A composer.json of at most 1 MiB and a composer.lock are required in the project root.';
        $toolchain = 'The toolchain lock is missing: .kcode/composer.json and .kcode/composer.lock are required; run kcode init first.';
        $json = 'The audited composer.json is not a valid JSON object.';
        $policy = 'The audited composer.json sets config.audit or config.policy; custom audit policies are not supported.';
        $packagist = 'The audited composer.json disables packagist.org; advisory coverage cannot be established.';

        yield 'project manifest missing' => [false, null, true, $project];
        yield 'project lock missing' => [false, '{}', false, $project];
        yield 'project manifest too large' => [false, '{"description":"' . str_repeat('a', 1_048_576) . '"}', true, $project];
        yield 'toolchain manifest missing' => [true, null, true, $toolchain];
        yield 'toolchain lock missing' => [true, '{}', false, $toolchain];
        yield 'manifest that is not JSON, without a lock' => [false, '{', false, $project];
        yield 'manifest is not JSON' => [false, '{', true, $json];
        yield 'manifest nested too deep' => [false, str_repeat('[', 65) . str_repeat(']', 65), true, $json];
        yield 'manifest is a list' => [true, '[]', true, $json];
        yield 'manifest is text' => [true, '"composer"', true, $json];
        yield 'config is not an object' => [false, '{"config":[]}', true, $policy];
        yield 'config is text' => [false, '{"config":"audit"}', true, $policy];
        yield 'ignored advisories' => [false, '{"config":{"audit":{"ignore":["PKSA-x5pn-v2gj-rt1g"]}}}', true, $policy];
        yield 'custom policy in the toolchain' => [true, '{"config":{"policy":{}}}', true, $policy];
        yield 'custom audit next to a disabled packagist' => [false, '{"repositories":{"packagist.org":false},"config":{"audit":{}}}', true, $policy];
        yield 'packagist disabled in a list' => [false, '{"repositories":[{"packagist.org":false}]}', true, $packagist];
        yield 'packagist disabled in a map' => [true, '{"repositories":{"packagist.org":false}}', true, $packagist];
        yield 'packagist disabled by its legacy name' => [false, '{"repositories":[{"type":"vcs","url":"https://example.org/r.git"},{"packagist":false}]}', true, $packagist];
    }

    #[Test]
    public function acceptsOrdinaryRepositoryAndConfigSettings(): void
    {
        file_put_contents($this->root . '/composer.json', '{"repositories":[{"type":"vcs","url":"https://example.org/r.git"},{"packagist.org":true}],"config":{"sort-packages":true},"extra":{"audit":false}}');

        $this->assertNull(new ComposerAuditAdapter('2.11.3', Sha256::from(str_repeat('a', 64)), $this->root)->refusal());
        file_put_contents($this->root . '/composer.json', '{"repositories":"not-a-map"}');
        $this->assertNull(new ComposerAuditAdapter('2.11.3', Sha256::from(str_repeat('a', 64)), $this->root)->refusal());
        file_put_contents($this->root . '/composer.json', '{"repositories":null,"config":null}');
        $this->assertNull(new ComposerAuditAdapter('2.11.3', Sha256::from(str_repeat('a', 64)), $this->root)->refusal());
        file_put_contents($this->root . '/composer.json', '{"description":"' . str_repeat('a', 1_048_576 - 18) . '"}');
        $this->assertNull(new ComposerAuditAdapter('2.11.3', Sha256::from(str_repeat('a', 64)), $this->root)->refusal());
    }

    #[Test]
    #[DataProvider('versions')]
    public function supportsStableComposerTwoFromTwoEight(string $version, bool $supported): void
    {
        $this->assertSame($supported, ComposerAuditAdapter::supports($version));
        if (! $supported) {
            $this->expectException(UnsupportedComposerAuditVersionException::class);
            $this->expectExceptionCode(9601);
        }
        $this->assertInstanceOf(ComposerAuditAdapter::class, new ComposerAuditAdapter($version, Sha256::from(str_repeat('a', 64)), $this->root));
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
        $record = SecurityFindingRecord::fields($findings[0]);
        $this->assertSame('sca', $record['category']);
        $this->assertSame('package', $record['subject_kind']);
        $this->assertSame('erusev/parsedown', $record['subject']);
        $this->assertSame('PKSA-x5pn-v2gj-rt1g', $record['rule']);
        $this->assertSame('CVE-2019-10905', $record['cve']);
        $this->assertSame('high', $record['severity']);
        $this->assertSame('2.11.3', $record['provider_version']);
        $this->assertStringNotContainsString('canary', SecurityFindingRecord::canonicalJson($findings[0]));
    }

    #[Test]
    public function keepsAnAdvisoryWithoutCveAndReportsUnknownSeverityAsUnknown(): void
    {
        $withoutSeverity = str_replace('"severity":"low"', '"severity":null', self::TWO_PACKAGES);
        $bySubject = [];
        foreach ($this->normalize('2.11.3', $withoutSeverity, 1) as $finding) {
            $bySubject[(string) SecurityFindingRecord::fields($finding)['subject']][] = SecurityFindingRecord::fields($finding);
        }

        $this->assertCount(2, $bySubject['erusev/parsedown']);
        $this->assertNull($bySubject['paragonie/random_compat'][0]['cve']);
        $this->assertSame('unknown', $bySubject['paragonie/random_compat'][0]['severity']);
        $unlisted = str_replace('"severity":"high"', '"severity":"catastrophic"', self::ONE_ADVISORY);
        $this->assertSame('unknown', SecurityFindingRecord::fields($this->normalize('2.11.3', $unlisted, 1)[0])['severity']);
        $graded = str_replace('"severity":"high"', '"severity":["high"]', self::ONE_ADVISORY);
        $this->assertSame('unknown', SecurityFindingRecord::fields($this->normalize('2.11.3', $graded, 1)[0])['severity']);
        $bare = '{"advisories":{"erusev/parsedown":[{"advisoryId":"PKSA-x5pn-v2gj-rt1g","packageName":"erusev/parsedown"}]},"abandoned":[]}';
        $this->assertSame(['unknown', null], [SecurityFindingRecord::fields($this->normalize('2.11.3', $bare, 1)[0])['severity'], SecurityFindingRecord::fields($this->normalize('2.11.3', $bare, 1)[0])['cve']]);
    }

    #[Test]
    public function reportsAbandonedPackagesAsFindingsOfUnknownSeverity(): void
    {
        $record = SecurityFindingRecord::fields($this->normalize('2.11.3', self::ABANDONED, 1)[0]);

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
            } catch (InvalidComposerAuditReportException $exception) {
                $this->assertSame(9604, $exception->getCode());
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
        $this->assertSame([], $this->normalize('2.11.3', '{"advisories":[],"abandoned":[],"ignored-advisories":{},"unreachable-repositories":[]}', 0));
        $this->assertSame([], $this->normalize('2.11.3', '', 0, "No packages - skipping audit.\n"));
    }

    #[Test]
    #[DataProvider('inadmissibleResults')]
    public function rejectsInadmissibleResults(string $report, int $exitCode, string $stderr, string $message, string $class = InvalidComposerAuditReportException::class): void
    {
        try {
            $this->normalize('2.11.3', $report, $exitCode, $stderr);
            $this->fail('An inadmissible result was admitted.');
        } catch (InvalidArgumentException|JsonException $exception) {
            $this->assertSame([$class, $message], [$exception::class, $exception->getMessage()]);
        }
    }

    /** @return iterable<string, array{0: string, 1: int, 2: string, 3: string, 4?: string}> */
    public static function inadmissibleResults(): iterable
    {
        $refused = 'Composer audit did not produce an admissible result.';
        $incomplete = 'Composer audit report is incomplete.';
        $unsupported = 'Unsupported or incomplete Composer audit report.';
        $map = 'Invalid Composer audit map.';
        $name = 'Invalid Composer package name.';
        $list = 'Invalid Composer advisory list.';
        $identity = 'Invalid Composer advisory identity.';
        $cve = 'Invalid Composer advisory CVE.';
        $abandoned = 'Invalid abandoned package report.';
        $contradicts = 'Composer audit exit status contradicts its report.';

        yield 'warning on stderr' => [self::CLEAN, 0, 'Composer could not detect the root package version', $refused];
        yield 'no-package notice with a failure status' => ['', 1, 'No packages - skipping audit.', $refused];
        yield 'no-package notice with a report' => [self::CLEAN, 0, 'No packages - skipping audit.', $refused];
        yield 'warning next to output that is not JSON' => ['{', 0, 'warning', $refused];
        yield 'output that is not JSON' => ['In JsonFile.php line 401:', 1, '', 'Composer audit output is not valid JSON.', InvalidComposerAuditJsonException::class];
        yield 'report nested too deep' => [str_repeat('[', 33) . str_repeat(']', 33), 0, '', 'Composer audit output is not valid JSON.', InvalidComposerAuditJsonException::class];
        yield 'report without advisories' => ['{"abandoned":[]}', 0, '', $incomplete];
        yield 'report without abandoned' => ['{"advisories":[]}', 0, '', $incomplete];
        yield 'report is a list' => ['[]', 0, '', $incomplete];
        yield 'unknown section in a report without abandoned' => ['{"licenses":[],"advisories":[]}', 0, '', $incomplete];
        yield 'ignored advisories' => ['{"advisories":[],"ignored-advisories":{"erusev/parsedown":[]},"abandoned":[]}', 0, '', $unsupported];
        yield 'unreachable repositories' => ['{"advisories":[],"unreachable-repositories":["https://example.org"],"abandoned":[]}', 0, '', $unsupported];
        yield 'filter match' => ['{"advisories":[],"abandoned":[],"filter":{"erusev/parsedown":[]},"cooldown":[]}', 1, '', $unsupported];
        yield 'cooldown match' => ['{"advisories":[],"abandoned":[],"filter":[],"cooldown":{"erusev/parsedown":{}}}', 1, '', $unsupported];
        yield 'unknown section' => ['{"advisories":[],"abandoned":[],"licenses":[]}', 0, '', $unsupported];
        yield 'unknown section next to invalid advisories' => ['{"advisories":["erusev/parsedown"],"abandoned":[],"licenses":[]}', 1, '', $unsupported];
        yield 'advisories is a list' => ['{"advisories":["erusev/parsedown"],"abandoned":[]}', 1, '', $map];
        yield 'advisories is text' => ['{"advisories":"none","abandoned":[]}', 1, '', $map];
        yield 'advisories and abandoned are lists' => ['{"advisories":["erusev/parsedown"],"abandoned":["fzaninotto/faker"]}', 1, '', $map];
        yield 'numeric package name' => ['{"advisories":{"123":[{"advisoryId":"PKSA-1","packageName":"123"}]},"abandoned":[]}', 1, '', $name];
        yield 'package name without vendor' => ['{"advisories":[],"abandoned":{"faker":null}}', 1, '', $name];
        yield 'uppercase package name' => ['{"advisories":[],"abandoned":{"Fzaninotto/Faker":null}}', 1, '', $name];
        yield 'empty advisory list' => ['{"advisories":{"erusev/parsedown":[]},"abandoned":[]}', 1, '', $list];
        yield 'advisory list that is a map' => ['{"advisories":{"erusev/parsedown":{"first":{}}},"abandoned":[]}', 1, '', $list];
        yield 'empty advisory list next to an abandoned list' => ['{"advisories":{"erusev/parsedown":[]},"abandoned":["fzaninotto/faker"]}', 1, '', $list];
        yield 'advisory list after a package name without vendor' => ['{"advisories":{"erusev/parsedown":[],"faker":[]},"abandoned":[]}', 1, '', $name];
        yield 'advisory that is not an object' => ['{"advisories":{"erusev/parsedown":["PKSA-x5pn-v2gj-rt1g"]},"abandoned":[]}', 1, '', $identity];
        yield 'advisory for another package' => [str_replace('"packageName":"erusev/parsedown"', '"packageName":"other/package"', self::ONE_ADVISORY), 1, '', $identity];
        yield 'advisory without a package name' => [str_replace('"packageName":"erusev/parsedown",', '', self::ONE_ADVISORY), 1, '', $identity];
        yield 'advisory without identifier' => ['{"advisories":{"erusev/parsedown":[{"packageName":"erusev/parsedown"}]},"abandoned":[]}', 1, '', $identity];
        yield 'advisory identifier that is a number' => [str_replace('"PKSA-x5pn-v2gj-rt1g"', '7', self::ONE_ADVISORY), 1, '', $identity];
        yield 'advisory identifier with a space' => [str_replace('PKSA-x5pn-v2gj-rt1g', 'PKSA x5pn', self::ONE_ADVISORY), 1, '', 'Invalid finding identity.', InvalidSecurityFindingException::class];
        yield 'malformed CVE' => [str_replace('CVE-2019-10905', 'cve-2019', self::ONE_ADVISORY), 1, '', $cve];
        yield 'CVE that is a number' => [str_replace('"CVE-2019-10905"', '2019', self::ONE_ADVISORY), 1, '', $cve];
        yield 'malformed CVE for another package' => [str_replace(['CVE-2019-10905', '"packageName":"erusev/parsedown"'], ['cve-2019', '"packageName":"other/package"'], self::ONE_ADVISORY), 1, '', $identity];
        yield 'malformed CVE with an identifier with a space' => [str_replace(['CVE-2019-10905', 'PKSA-x5pn-v2gj-rt1g'], ['cve-2019', 'PKSA x5pn'], self::ONE_ADVISORY), 1, '', $cve];
        yield 'second advisory for another package' => [str_replace('"packageName":"erusev/parsedown","cve":"CVE-2018-1000162"', '"packageName":"other/package","cve":"CVE-2018-1000162"', self::TWO_PACKAGES), 1, '', $identity];
        yield 'abandoned replacement is not a name' => ['{"advisories":[],"abandoned":{"fzaninotto/faker":{"name":"x"}}}', 1, '', $abandoned];
        yield 'abandoned replacement is a number, with a success status' => ['{"advisories":[],"abandoned":{"fzaninotto/faker":7}}', 0, '', $abandoned];
        yield 'abandoned package after an invalid advisory' => [str_replace('"abandoned":[]', '"abandoned":{"fzaninotto/faker":7}', str_replace('CVE-2019-10905', 'cve-2019', self::ONE_ADVISORY)), 1, '', $cve];
        yield 'findings with a success status' => [self::MIXED, 0, '', $contradicts];
    }

    #[Test]
    public function rejectsOutputThatIsNotJsonAndProcessesThatDidNotComplete(): void
    {
        $adapter = new ComposerAuditAdapter('2.11.3', Sha256::from(str_repeat('a', 64)), $this->root);

        try {
            $adapter->normalize(new BoundedResult(ExecutionOutcome::Completed, 1, 'In JsonFile.php line 401:', ''));
            $this->fail('Non-JSON output was accepted.');
        } catch (InvalidComposerAuditJsonException $failure) {
            $this->assertSame(9605, $failure->getCode());
            $this->assertInstanceOf(JsonException::class, $failure->getPrevious());
        }
        foreach ([[ExecutionOutcome::Timeout, null, ''], [ExecutionOutcome::Completed, null, ''], [ExecutionOutcome::Cancelled, 0, 'No packages - skipping audit.']] as [$outcome, $exitCode, $stderr]) {
            try {
                $adapter->normalize(new BoundedResult($outcome, $exitCode, '', $stderr));
                $this->fail('A process that did not complete was accepted.');
            } catch (IncompleteComposerAuditException $exception) {
                $this->assertInstanceOf(Runtime::class, $exception);
                $this->assertSame(9603, $exception->getCode());
                $this->assertSame('Composer audit did not complete.', $exception->getMessage());
            }
        }
    }

    /** @return list<SecurityFinding> */
    private function normalize(string $version, string $report, int $exitCode, string $stderr = ''): array
    {
        return new ComposerAuditAdapter($version, Sha256::from(str_repeat('a', 64)), $this->root)
            ->normalize(new BoundedResult(ExecutionOutcome::Completed, $exitCode, $report, $stderr));
    }
}
