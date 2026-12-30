<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Security;

use InvalidArgumentException;
use JsonException;
use KaririCode\Contract\Exception\Configuration;
use KaririCode\Contract\Exception\Runtime;
use KaririCode\Devkit\Exception\TrivyChangedImageArchiveException;
use KaririCode\Devkit\Exception\TrivyIncompleteScanException;
use KaririCode\Devkit\Exception\TrivyInvalidReportException;
use KaririCode\Devkit\Exception\TrivyUnauditableImageException;
use KaririCode\Devkit\Exception\TrivyUnsupportedVersionException;
use KaririCode\Devkit\Security\BoundedResult;
use KaririCode\Devkit\Security\DistributionRelease;
use KaririCode\Devkit\Security\ExecutionOutcome;
use KaririCode\Devkit\Security\FindingClassification;
use KaririCode\Devkit\Security\ImageInventory;
use KaririCode\Devkit\Security\ImageSelection;
use KaririCode\Devkit\Security\InspectedImage;
use KaririCode\Devkit\Security\ProviderScanReport;
use KaririCode\Devkit\Security\SecurityFinding;
use KaririCode\Devkit\Security\SecurityFindingRecord;
use KaririCode\Devkit\Security\TrivyFiles;
use KaririCode\Devkit\Security\TrivyImageAdapter;
use KaririCode\Devkit\ValueObject\Sha256;
use LogicException;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Report shapes are the ones real Trivy 0.71.1 and 0.77.0 wrote for `trivy image --format=json --list-all-pkgs=false`. */
#[CoversClass(TrivyChangedImageArchiveException::class)]
#[CoversClass(TrivyIncompleteScanException::class)]
#[CoversClass(TrivyInvalidReportException::class)]
#[CoversClass(TrivyUnauditableImageException::class)]
#[CoversClass(TrivyUnsupportedVersionException::class)]
#[CoversClass(TrivyImageAdapter::class)]
#[CoversClass(TrivyFiles::class)]
#[CoversClass(FindingClassification::class)]
#[CoversClass(DistributionRelease::class)]
#[CoversClass(ImageInventory::class)]
#[CoversClass(InspectedImage::class)]
final class TrivyImageAdapterTest extends TestCase
{
    private const string DIGEST = '72c42ed48c3a2db31b7dafe17d275b634664a708d901ec9fd57b1529280f01fb';
    private const string IMAGE_ID = 'sha256:961769676411f082461f9ef46626dd7a2d1e2b2a38e6a44364bcbecf51e66dd4';
    private const string VECTOR = 'CVSS:3.1/AV:N/AC:L/PR:N/UI:N/S:U/C:H/I:N/A:H';

    private string $directory = '';
    private string $cache = '';
    private string $output = '';

    #[Override]
    protected function setUp(): void
    {
        $directory = sys_get_temp_dir() . '/kcode-trivy-adapter-' . bin2hex(random_bytes(6));
        mkdir($directory . '/cache', 0o700, true);
        $this->directory = (string) realpath($directory);
        $this->cache = $this->directory . '/cache';
        $this->output = $this->directory . '/report.json';
    }

    #[Override]
    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->directory));
    }

    #[Test]
    public function supportsStableReleasesWithTheDatabaseDownloadFix(): void
    {
        foreach (['0.71.1', '0.71.2', '0.77.0', '0.100.3'] as $version) {
            $this->assertTrue(TrivyImageAdapter::supports($version), $version);
        }
        // 0.69.4 to 0.69.6 were published by an attacker; 0.69.3 and 0.71.0 lack the database download fix.
        foreach (['0.71.0', '0.70.0', '0.69.6', '0.69.5', '0.69.4', '0.69.3', '1.0.0', '0.77', 'v0.77.0', '0.77.0-rc1', ''] as $version) {
            $this->assertFalse(TrivyImageAdapter::supports($version), $version);
        }
        $this->expectException(TrivyUnsupportedVersionException::class);
        new TrivyImageAdapter('0.69.4', Sha256::from(str_repeat('a', 64)), $this->reference(), new TrivyFiles($this->cache, $this->output));
    }

    #[Test]
    public function readsAReferenceFromItsRegistryOnly(): void
    {
        $adapter = $this->adapter();

        $this->assertSame('trivy-image', $adapter->id());
        $this->assertNull($adapter->refusal());
        $this->assertNull($adapter->inspected());
        $this->assertSame([
            'image', '--scanners=vuln', '--format=json', '--quiet', '--exit-code=3', '--timeout=6m0s', '--disable-telemetry',
            '--skip-version-check', '--list-all-pkgs=false', '--cache-dir=' . $this->cache, '--output=' . $this->output,
            '--image-src=remote', 'alpine@sha256:' . self::DIGEST,
        ], $adapter->arguments());
    }

    #[Test]
    public function readsAnArchiveFromItsFile(): void
    {
        $arguments = $this->adapter($this->archive())->arguments();

        $this->assertSame('--input=' . $this->directory . '/image.tar', $arguments[\count($arguments) - 1]);
        $this->assertNotContains('--image-src=remote', $arguments);
        $this->assertSame('--output=' . $this->output, $arguments[\count($arguments) - 2]);
    }

    #[Test]
    public function refusesACacheThatIsNotAPrivateCanonicalDirectory(): void
    {
        $message = 'The Trivy cache must be an existing directory given by its canonical path, writable by its owner only.';
        chmod($this->cache, 0o755);
        $this->assertNull($this->adapter()->refusal());

        foreach ([0o775, 0o757, 0o777] as $mode) {
            chmod($this->cache, $mode);
            $this->assertSame($message, $this->adapter()->refusal(), decoct($mode));
        }
        chmod($this->cache, 0o700);
        symlink($this->cache, $this->directory . '/link');
        file_put_contents($this->directory . '/file', '');
        foreach ([$this->directory . '/link', $this->directory . '/file', $this->directory . '/missing', $this->cache . '/../cache', 'cache'] as $cache) {
            $adapter = new TrivyImageAdapter('0.77.0', Sha256::from(str_repeat('a', 64)), $this->reference(), new TrivyFiles($cache, $this->output));
            $this->assertSame($message, $adapter->refusal(), $cache);
        }
        $this->expectException(TrivyUnauditableImageException::class);
        new TrivyImageAdapter('0.77.0', Sha256::from(str_repeat('a', 64)), $this->reference(), new TrivyFiles($this->directory . '/missing', $this->output))->arguments();
    }

    #[Test]
    public function normalizesVulnerabilitiesOfOperatingSystemAndLanguagePackages(): void
    {
        $adapter = $this->adapter();
        $findings = $adapter->normalize($this->completed($this->report([
            $this->inventory('os-pkgs', 'alpine', [
                $this->vulnerability('CVE-2019-14697', 'musl', '1.1.22-r2', 'CRITICAL', ['CweIDs' => ['CWE-787'], 'SeveritySource' => 'nvd', 'CVSS' => ['nvd' => ['V3Vector' => self::VECTOR, 'V3Score' => 9.8]]]),
            ]),
            $this->inventory('lang-pkgs', 'composer-vendor', [
                $this->vulnerability('GHSA-f7hx-fqxw-rvvj', 'phpmailer/phpmailer', 'v5.2.17', 'HIGH'),
                $this->vulnerability('CVE-2017-5223', 'phpmailer/phpmailer', 'v5.2.17', 'MEDIUM', ['Title' => 'title-canary', 'Description' => 'description-canary', 'PrimaryURL' => 'https://example.org/url-canary']),
            ]),
            $this->inventory('lang-pkgs', 'node-pkg'),
        ]), 3));

        $this->assertSame([
            ['alpine/musl@1.1.22-r2', 'CVE-2019-14697', 'critical', 'CVE-2019-14697', 'CWE-787', 98, self::VECTOR],
            ['composer-vendor/phpmailer/phpmailer@v5.2.17', 'CVE-2017-5223', 'medium', 'CVE-2017-5223', null, null, null],
            ['composer-vendor/phpmailer/phpmailer@v5.2.17', 'GHSA-f7hx-fqxw-rvvj', 'high', null, null, null, null],
        ], $this->rows($findings));
        foreach ($findings as $finding) {
            $record = SecurityFindingRecord::fields($finding);
            $this->assertSame(['trivy-image', '0.77.0', str_repeat('a', 64), 'infrastructure', 'package', null, 'unknown'], [
                $record['provider'], $record['provider_version'], $record['provider_sha256'], $record['category'], $record['subject_kind'], $record['line'], $record['confidence'],
            ]);
            $this->assertSame($record['rule'], $record['occurrence']);
            $this->assertStringNotContainsString('canary', SecurityFindingRecord::canonicalJson($finding));
        }
        $image = $adapter->inspected();
        $this->assertInstanceOf(InspectedImage::class, $image);
        $this->assertSame(self::IMAGE_ID, $image->id);
        $this->assertNull($image->release);
        $this->assertSame(['alpine (os-pkgs)', 'composer-vendor (lang-pkgs)', 'node-pkg (lang-pkgs)'], $image->inventories);
    }

    #[Test]
    public function passesAnImageWhoseInventoriesHoldNoVulnerability(): void
    {
        $adapter = $this->adapter($this->archive());
        $report = $this->report([$this->inventory('lang-pkgs', 'composer-vendor')], ['Family' => 'debian', 'Name' => '13.2']);
        unset($report['Metadata']['RepoDigests']);

        $this->assertSame([], $adapter->normalize($this->completed($report, 0)));
        $image = $adapter->inspected();
        $this->assertInstanceOf(InspectedImage::class, $image);
        $this->assertSame(self::IMAGE_ID, $image->id);
        $this->assertSame(['name' => 'debian 13.2', 'ended' => false], get_object_vars($image->release ?? throw new LogicException('No release was read.')));
        $this->assertSame(['composer-vendor (lang-pkgs)'], $image->inventories);
    }

    #[Test]
    public function reportsADistributionReleaseWithoutSecurityFixesAsABlockingFinding(): void
    {
        $adapter = $this->adapter();
        $findings = $adapter->normalize($this->completed($this->report([$this->inventory('os-pkgs', 'amazon')], ['Family' => 'amazon', 'Name' => '2 (Karoo)', 'EOSL' => true]), 0));

        $this->assertSame([['os/amazon@2__Karoo_', 'os-end-of-service-life', 'unknown', null, null, null, null]], $this->rows($findings));
        $this->assertSame('amazon 2__Karoo_', $adapter->inspected()?->release?->name);
        $this->assertTrue($adapter->inspected()?->release?->ended);

        $supported = $this->adapter();
        $this->assertSame([], $supported->normalize($this->completed($this->report([$this->inventory('os-pkgs', 'alpine')], ['Family' => 'alpine', 'Name' => '3.22.1', 'EOSL' => false]), 0)));
        $this->assertFalse($supported->inspected()?->release?->ended);
        // Trivy leaves EOSL out while the release receives fixes.
        $this->assertSame([], $supported->normalize($this->completed($this->report([$this->inventory('os-pkgs', 'alpine')], ['Family' => 'alpine', 'Name' => '3.22.1']), 0)));
        $this->assertFalse($supported->inspected()?->release?->ended);
    }

    /**
     * @param array<string, mixed> $fields
     * @param array{?int, ?string} $expected
     */
    #[Test]
    #[DataProvider('scores')]
    public function takesTheScoreFromTheSourceOfTheSeverityOnly(array $fields, array $expected): void
    {
        $findings = $this->adapter()->normalize($this->completed($this->report([
            $this->inventory('os-pkgs', 'debian', [$this->vulnerability('CVE-2024-0001', 'openssl', '3.0.11-1~deb12u2', 'HIGH', $fields)]),
        ]), 3));

        $this->assertSame([$expected[0], $expected[1]], \array_slice($this->rows($findings)[0], 5));
    }

    /** @return iterable<string, array{array<string, mixed>, array{?int, ?string}}> */
    public static function scores(): iterable
    {
        $nvd = ['V3Vector' => self::VECTOR, 'V3Score' => 9.1];
        $four = 'CVSS:4.0/AV:N/AC:L/AT:N/PR:N/UI:N/VC:H/VI:H/VA:H/SC:N/SI:N/SA:N';

        yield 'severity source with a version 3 vector' => [['SeveritySource' => 'nvd', 'CVSS' => ['nvd' => $nvd, 'redhat' => ['V3Vector' => self::VECTOR, 'V3Score' => 7.5]]], [91, self::VECTOR]];
        yield 'whole score' => [['SeveritySource' => 'nvd', 'CVSS' => ['nvd' => ['V3Vector' => self::VECTOR, 'V3Score' => 10]]], [100, self::VECTOR]];
        yield 'version 4 vector only' => [['SeveritySource' => 'ghsa', 'CVSS' => ['ghsa' => ['V40Vector' => $four, 'V40Score' => 9.3]]], [93, $four]];
        yield 'another source has the score' => [['SeveritySource' => 'debian', 'CVSS' => ['nvd' => $nvd]], [null, null]];
        yield 'no severity source' => [['CVSS' => ['nvd' => $nvd]], [null, null]];
        yield 'no score' => [['SeveritySource' => 'nvd'], [null, null]];
        yield 'version 2 vector only' => [['SeveritySource' => 'nvd', 'CVSS' => ['nvd' => ['V2Vector' => 'AV:N/AC:L/Au:N/C:P/I:N/A:P', 'V2Score' => 6.4]]], [null, null]];
        yield 'vector outside the grammar' => [['SeveritySource' => 'nvd', 'CVSS' => ['nvd' => ['V3Vector' => 'CVSS:3.1/av:n', 'V3Score' => 9.1]]], [null, null]];
        yield 'score out of range' => [['SeveritySource' => 'nvd', 'CVSS' => ['nvd' => ['V3Vector' => self::VECTOR, 'V3Score' => 11]]], [null, null]];
        yield 'score that is not a number' => [['SeveritySource' => 'nvd', 'CVSS' => ['nvd' => ['V3Vector' => self::VECTOR, 'V3Score' => '9.1']]], [null, null]];
        yield 'source name that is no property' => [['SeveritySource' => '', 'CVSS' => ['nvd' => $nvd]], [null, null]];
    }

    #[Test]
    public function keepsTheFirstWellFormedWeaknessAndNamesPackagesInTheSubjectAlphabet(): void
    {
        $findings = $this->adapter()->normalize($this->completed($this->report([
            $this->inventory('os-pkgs', 'suse linux enterprise server', [
                $this->vulnerability('SUSE-SU-2024:0001-1', 'lib ssl (compat)', '1.0 beta', 'UNKNOWN', ['CweIDs' => ['NVD-CWE-noinfo', 'CWE-20', 'CWE-787']]),
                $this->vulnerability('CVE-2024-0002', 'libc6', '2.36-9+deb12u4', 'LOW', ['CweIDs' => 'CWE-20']),
                // Reported twice by Trivy for two layers: one normalized record.
                $this->vulnerability('CVE-2024-0002', 'libc6', '2.36-9+deb12u4', 'LOW', ['Layer' => ['DiffID' => 'sha256:other']]),
            ]),
        ]), 3));

        $this->assertSame([
            ['suse_linux_enterprise_server/lib_ssl__compat_@1.0_beta', 'SUSE-SU-2024:0001-1', 'unknown', null, 'CWE-20', null, null],
            ['suse_linux_enterprise_server/libc6@2.36-9+deb12u4', 'CVE-2024-0002', 'low', 'CVE-2024-0002', null, null, null],
        ], $this->rows($findings));
    }

    /** @param array<string, mixed> $report */
    #[Group('fail-closed')]
    #[Test]
    #[DataProvider('inadmissibleReports')]
    public function refusesAReportItCannotTrust(array $report, int $exitCode, string $message): void
    {
        $adapter = $this->adapter();

        try {
            $adapter->normalize($this->completed($report, $exitCode));
            $this->fail('The report was admitted.');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame($message, $exception->getMessage());
            $this->assertNull($adapter->inspected());
            $this->assertFalse($adapter->tooLarge());
        }
    }

    /** @return iterable<string, array{array<string, mixed>, int, string}> */
    public static function inadmissibleReports(): iterable
    {
        $base = self::baseReport([self::baseInventory('os-pkgs', 'alpine')], null);
        $vulnerable = static fn(array $vulnerability): array => self::baseReport([self::baseInventory('os-pkgs', 'alpine', [$vulnerability])], null);
        $finding = ['VulnerabilityID' => 'CVE-2019-14697', 'PkgName' => 'musl', 'InstalledVersion' => '1.1.22-r2', 'Severity' => 'CRITICAL'];
        $otherImage = ['ImageID' => self::IMAGE_ID, 'RepoDigests' => ['alpine@sha256:' . str_repeat('0', 64)]];
        $unsupported = 'Unsupported Trivy report, or the executable is not the declared release.';
        $image = 'Trivy does not report the selected image.';
        $result = 'Unsupported Trivy result.';
        $invalid = 'Invalid Trivy vulnerability.';
        $unchecked = 'Trivy checked no package inventory, or its exit status contradicts its report.';
        $os = 'Invalid Trivy operating system report.';

        yield 'failure status' => [$base, 1, 'Trivy did not produce an admissible result.'];
        yield 'failure status with another report schema' => [['SchemaVersion' => 3] + $base, 1, 'Trivy did not produce an admissible result.'];
        yield 'another report schema' => [['SchemaVersion' => 3] + $base, 0, $unsupported];
        yield 'report schema as text' => [['SchemaVersion' => '2'] + $base, 0, $unsupported];
        yield 'not an image report' => [['ArtifactType' => 'filesystem'] + $base, 0, $unsupported];
        yield 'another Trivy release' => [['Trivy' => ['Version' => '0.76.2']] + $base, 0, $unsupported];
        yield 'Trivy release as text' => [['Trivy' => '0.77.0'] + $base, 0, $unsupported];
        yield 'no Trivy release' => [array_diff_key($base, ['Trivy' => true]), 0, $unsupported];
        yield 'no metadata' => [array_diff_key($base, ['Metadata' => true]), 0, $unsupported];
        yield 'metadata as text' => [['Metadata' => self::IMAGE_ID] + $base, 0, $unsupported];
        yield 'another image in a report of another schema' => [['SchemaVersion' => 3, 'Metadata' => $otherImage] + $base, 0, $unsupported];
        yield 'no image ID' => [['Metadata' => ['RepoDigests' => ['alpine@sha256:' . self::DIGEST]]] + $base, 0, $image];
        yield 'malformed image ID' => [['Metadata' => ['ImageID' => 'sha256:abc', 'RepoDigests' => ['alpine@sha256:' . self::DIGEST]]] + $base, 0, $image];
        yield 'another image' => [['Metadata' => $otherImage] + $base, 0, $image];
        yield 'no registry digest' => [['Metadata' => ['ImageID' => self::IMAGE_ID]] + $base, 0, $image];
        yield 'registry digests that are no list of names' => [['Metadata' => ['ImageID' => self::IMAGE_ID, 'RepoDigests' => 'alpine@sha256:' . self::DIGEST]] + $base, 0, $image];
        yield 'another image with results that are no list' => [['Metadata' => $otherImage, 'Results' => 'none'] + $base, 0, $image];
        yield 'no package inventory' => [array_diff_key($base, ['Results' => true]), 0, $unchecked];
        yield 'empty results' => [['Results' => []] + $base, 0, $unchecked];
        yield 'results that are no list' => [['Results' => ['a' => self::baseInventory('os-pkgs', 'alpine')]] + $base, 0, 'Invalid Trivy results.'];
        yield 'results as text' => [['Results' => 'none'] + $base, 3, 'Invalid Trivy results.'];
        yield 'result that is no object' => [['Results' => ['alpine']] + $base, 0, $result];
        yield 'secret result' => [['Results' => [['Target' => 'app/.env', 'Class' => 'secret']]] + $base, 0, $result];
        yield 'misconfiguration result' => [['Results' => [self::baseInventory('config', 'dockerfile')]] + $base, 0, $result];
        yield 'inventory without a type' => [['Results' => [['Target' => 'x', 'Class' => 'os-pkgs']]] + $base, 0, $result];
        yield 'inventory with an empty type' => [['Results' => [self::baseInventory('os-pkgs', '')]] + $base, 0, $result];
        yield 'inventory type as a number' => [['Results' => [['Target' => 'x', 'Class' => 'lang-pkgs', 'Type' => 5]]] + $base, 0, $result];
        yield 'vulnerabilities that are no list' => [['Results' => [['Target' => 'x', 'Class' => 'os-pkgs', 'Type' => 'alpine', 'Vulnerabilities' => ['a' => $finding]]]] + $base, 3, $result];
        yield 'vulnerabilities as text' => [['Results' => [['Target' => 'x', 'Class' => 'os-pkgs', 'Type' => 'alpine', 'Vulnerabilities' => 'none']]] + $base, 3, $result];
        yield 'unsupported result after an invalid vulnerability' => [['Results' => [self::baseInventory('os-pkgs', 'alpine', [['Severity' => 'NEGLIGIBLE'] + $finding]), self::baseInventory('config', 'dockerfile')]] + $base, 3, $invalid];
        yield 'invalid vulnerability after an unsupported result' => [['Results' => [self::baseInventory('config', 'dockerfile'), self::baseInventory('os-pkgs', 'alpine', [['Severity' => 'NEGLIGIBLE'] + $finding])]] + $base, 3, $result];
        yield 'vulnerabilities with a success status' => [$vulnerable($finding), 0, $unchecked];
        yield 'no vulnerability with a findings status' => [$base, 3, $unchecked];
        yield 'unknown severity word' => [$vulnerable(['Severity' => 'NEGLIGIBLE'] + $finding), 3, $invalid];
        yield 'severity in lower case' => [$vulnerable(['Severity' => 'critical'] + $finding), 3, $invalid];
        yield 'no severity' => [$vulnerable(array_diff_key($finding, ['Severity' => true])), 3, $invalid];
        yield 'no identifier' => [$vulnerable(array_diff_key($finding, ['VulnerabilityID' => true])), 3, $invalid];
        yield 'identifier as a number' => [$vulnerable(['VulnerabilityID' => 14697] + $finding), 3, $invalid];
        yield 'no package name' => [$vulnerable(array_diff_key($finding, ['PkgName' => true])), 3, $invalid];
        yield 'empty package name' => [$vulnerable(['PkgName' => ''] + $finding), 3, $invalid];
        yield 'empty installed version' => [$vulnerable(['InstalledVersion' => ''] + $finding), 3, $invalid];
        yield 'installed version as a number' => [$vulnerable(['InstalledVersion' => 1] + $finding), 3, $invalid];
        yield 'invalid vulnerability with a success status' => [$vulnerable(['PkgName' => ''] + $finding), 0, $invalid];
        yield 'identifier outside the rule alphabet' => [$vulnerable(['VulnerabilityID' => 'CVE 2019 14697'] + $finding), 3, 'Invalid finding identity.'];
        yield 'identifier outside the rule alphabet with an empty package name' => [$vulnerable(['VulnerabilityID' => 'CVE 2019 14697', 'PkgName' => ''] + $finding), 3, $invalid];
        yield 'vulnerability that is no object' => [$vulnerable(['CVE-2019-14697']), 3, $invalid];
        yield 'operating system without a release' => [self::baseReport([self::baseInventory('os-pkgs', 'alpine')], ['Family' => 'alpine']), 0, $os];
        yield 'operating system that is no pair of names' => [self::baseReport([self::baseInventory('os-pkgs', 'alpine')], ['Family' => ['alpine'], 'Name' => '3.10.2']), 0, $os];
        yield 'operating system with an empty name' => [self::baseReport([self::baseInventory('os-pkgs', 'alpine')], ['Family' => 'alpine', 'Name' => '']), 0, $os];
        yield 'operating system without a release, with a findings status' => [self::baseReport([self::baseInventory('os-pkgs', 'alpine')], ['Family' => 'alpine']), 3, $unchecked];
        // A record of another shape could hide a release at its end of service life, so it is refused.
        $record = static function (mixed $os) use ($base): array {
            $base['Metadata']['OS'] = $os;

            return $base;
        };
        yield 'operating system that is text' => [$record('alpine 3.10.2'), 0, $os];
        yield 'operating system that is a list' => [$record(['alpine', '3.10.2']), 0, $os];
        yield 'operating system that is null' => [$record(null), 0, $os];
        yield 'end of service life as a number' => [$record(['Family' => 'alpine', 'Name' => '3.10.2', 'EOSL' => 1]), 0, $os];
        yield 'end of service life as text' => [$record(['Family' => 'alpine', 'Name' => '3.10.2', 'EOSL' => 'true']), 0, $os];
        yield 'end of service life that is null' => [$record(['Family' => 'alpine', 'Name' => '3.10.2', 'EOSL' => null]), 0, $os];
    }

    #[Test]
    public function forgetsWhatAnEarlierReportLeftWhenItNormalizesAgain(): void
    {
        $adapter = $this->adapter();
        $adapter->normalize($this->completed($this->report([$this->inventory('os-pkgs', 'alpine')]), 0));
        $this->assertNotNull($adapter->inspected());

        // A run that left no report says nothing of the image: the earlier inspection is not its own.
        $this->assertRefusedRun($adapter);
        $this->assertNull($adapter->inspected());

        // Nor is an earlier report that was too large to read.
        $this->completed($this->report([$this->inventory('os-pkgs', 'alpine')]), 0);
        $handle = fopen($this->output, 'r+');
        $this->assertIsResource($handle);
        ftruncate($handle, 67_108_864 + 1);
        fclose($handle);

        try {
            $adapter->normalize(new BoundedResult(ExecutionOutcome::Completed, 0, '', ''));
            $this->fail('The report was read.');
        } catch (InvalidArgumentException) {
            $this->assertTrue($adapter->tooLarge());
        }
        $this->assertRefusedRun($adapter);
        $this->assertFalse($adapter->tooLarge());
    }

    #[Test]
    public function refusesARunThatLeftNoCompleteReportInItsFile(): void
    {
        $adapter = $this->adapter();
        $report = json_encode($this->report([$this->inventory('os-pkgs', 'alpine')]), JSON_THROW_ON_ERROR);

        file_put_contents($this->output, $report);
        foreach ([ExecutionOutcome::Timeout, ExecutionOutcome::OutputLimit, ExecutionOutcome::SpawnError] as $outcome) {
            try {
                $adapter->normalize(new BoundedResult($outcome, null, '', ''));
                $this->fail($outcome->value);
            } catch (InvalidArgumentException) {
                $this->assertNull($adapter->inspected());
            }
        }
        foreach (['', '[]', '"text"', substr($report, 0, -20)] as $written) {
            file_put_contents($this->output, $written);

            try {
                $adapter->normalize(new BoundedResult(ExecutionOutcome::Completed, 0, '', ''));
                $this->fail($written);
            } catch (InvalidArgumentException|JsonException) {
                $this->assertNull($adapter->inspected());
            }
        }
        // What the run printed is never the report: only the file Trivy was told to write is read.
        unlink($this->output);
        mkdir($this->output);
        foreach ([$this->output, $this->directory . '/missing/report.json'] as $output) {
            $unwritten = new TrivyImageAdapter('0.77.0', Sha256::from(str_repeat('a', 64)), $this->reference(), new TrivyFiles($this->cache, $output));

            try {
                $unwritten->normalize(new BoundedResult(ExecutionOutcome::Completed, 0, $report, ''));
                $this->fail($output);
            } catch (InvalidArgumentException $exception) {
                $this->assertSame('Trivy wrote no report, or one too large to read.', $exception->getMessage());
                $this->assertFalse($unwritten->tooLarge());
            }
        }
        $this->assertFalse($adapter->tooLarge());
    }

    #[Test]
    public function readsAReportLargerThanOneBoundedRunMayPrint(): void
    {
        $limit = \ini_get('memory_limit');
        ini_set('memory_limit', '-1');

        try {
            $adapter = $this->adapter();
            $vulnerability = $this->vulnerability('CVE-2019-14697', 'musl', '1.1.22-r2', 'CRITICAL', ['Description' => str_repeat('advisory text ', 1_250_000)]);
            $findings = $adapter->normalize($this->completed($this->report([$this->inventory('os-pkgs', 'alpine', [$vulnerability])]), 3));

            $this->assertGreaterThan(16_777_216, filesize($this->output));
            $this->assertSame([['alpine/musl@1.1.22-r2', 'CVE-2019-14697', 'critical', 'CVE-2019-14697', null, null, null]], $this->rows($findings));
            $this->assertFalse($adapter->tooLarge());
        } finally {
            ini_set('memory_limit', $limit);
        }
    }

    #[Test]
    public function refusesAReportOverTheSizeItReads(): void
    {
        $adapter = $this->adapter();
        $this->completed($this->report([$this->inventory('os-pkgs', 'alpine')]), 0);
        // One byte over the limit, without writing that much: the size is refused before the file is read.
        $handle = fopen($this->output, 'r+');
        $this->assertIsResource($handle);
        ftruncate($handle, 67_108_864 + 1);
        fclose($handle);

        try {
            $adapter->normalize(new BoundedResult(ExecutionOutcome::Completed, 0, '', ''));
            $this->fail('The report was read.');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame('Trivy wrote no report, or one too large to read.', $exception->getMessage());
            $this->assertTrue($adapter->tooLarge());
            $this->assertNull($adapter->inspected());
        }
    }

    #[Test]
    public function refusesAReportItCannotReadWithinTheMemoryLimit(): void
    {
        $adapter = $this->adapter();
        $report = json_encode($this->report([$this->inventory('os-pkgs', 'alpine')]), JSON_THROW_ON_ERROR);
        // Valid JSON of four mebibytes: trailing white space is part of the document.
        file_put_contents($this->output, $report . str_repeat(' ', 4_194_304 - \strlen($report)));
        $limit = \ini_get('memory_limit');
        // Twelve mebibytes are free: less than the five times its size that reading a report of four may take.
        ini_set('memory_limit', (string) (memory_get_usage(true) + 12_582_912));

        try {
            $adapter->normalize(new BoundedResult(ExecutionOutcome::Completed, 0, '', ''));
            $this->fail('The report was read.');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame('Trivy wrote no report, or one too large to read.', $exception->getMessage());
            $this->assertTrue($adapter->tooLarge());
            $this->assertNull($adapter->inspected());
        } finally {
            ini_set('memory_limit', $limit);
        }
        // The same report with the memory it takes: read, and no longer too large.
        $this->assertSame([], $adapter->normalize(new BoundedResult(ExecutionOutcome::Completed, 0, '', '')));
        $this->assertFalse($adapter->tooLarge());
    }

    #[Test]
    public function refusesMoreVulnerabilitiesThanOneReportHolds(): void
    {
        $vulnerabilities = [];
        for ($number = 0; $number <= ProviderScanReport::MAX_FINDINGS; ++$number) {
            $vulnerabilities[] = $this->vulnerability(\sprintf('CVE-2024-%05d', $number), 'linux-libc-dev', '6.1.90-1', 'LOW');
        }
        $adapter = $this->adapter();

        try {
            $adapter->normalize($this->completed($this->report([$this->inventory('os-pkgs', 'debian', $vulnerabilities)]), 3));
            $this->fail('The report was admitted.');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame('Trivy reported more vulnerabilities than one report holds.', $exception->getMessage());
            $this->assertTrue($adapter->tooLarge());
            $this->assertNull($adapter->inspected());
        }
        array_pop($vulnerabilities);
        $this->assertCount(ProviderScanReport::MAX_FINDINGS, $adapter->normalize($this->completed($this->report([$this->inventory('os-pkgs', 'debian', $vulnerabilities)]), 3)));
        $this->assertFalse($adapter->tooLarge());

        // The finding of a release without security fixes counts as well.
        $ended = $this->report([$this->inventory('os-pkgs', 'debian', $vulnerabilities)], ['Family' => 'debian', 'Name' => '9.13', 'EOSL' => true]);
        $this->assertRefused('Trivy reported more vulnerabilities than one report holds.', $adapter, $ended, true);
        // An archive that changed is refused first, and is not a report too large to list.
        $archive = $this->adapter($this->archive());
        file_put_contents($this->directory . '/image.tar', 'another archive');
        $this->assertRefused('The image archive changed during the scan.', $archive, $ended, false);
    }

    #[Test]
    public function refusesAnArchiveThatChangedDuringTheScan(): void
    {
        $adapter = $this->adapter($this->archive());
        $report = $this->report([$this->inventory('lang-pkgs', 'composer-vendor')]);
        file_put_contents($this->directory . '/image.tar', 'another archive');

        $this->expectException(TrivyChangedImageArchiveException::class);
        $this->expectExceptionMessage('The image archive changed during the scan.');
        $adapter->normalize($this->completed($report, 0));
    }

    private function reference(): ImageSelection
    {
        return ImageSelection::reference('alpine@sha256:' . self::DIGEST) ?? throw new InvalidArgumentException('Invalid test reference.');
    }

    private function archive(): ImageSelection
    {
        file_put_contents($this->directory . '/image.tar', 'archive bytes');

        return ImageSelection::archive($this->directory . '/image.tar') ?? throw new InvalidArgumentException('Invalid test archive.');
    }

    private function adapter(?ImageSelection $image = null): TrivyImageAdapter
    {
        return new TrivyImageAdapter('0.77.0', Sha256::from(str_repeat('a', 64)), $image ?? $this->reference(), new TrivyFiles($this->cache, $this->output));
    }

    /** @param array<string, mixed> $report */
    private function assertRefused(string $message, TrivyImageAdapter $adapter, array $report, bool $tooLarge): void
    {
        try {
            $adapter->normalize($this->completed($report, 3));
            $this->fail('The report was admitted.');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame([$message, $tooLarge], [$exception->getMessage(), $adapter->tooLarge()]);
        }
    }

    private function assertRefusedRun(TrivyImageAdapter $adapter): void
    {
        try {
            $adapter->normalize(new BoundedResult(ExecutionOutcome::Timeout, null, '', ''));
            $this->fail('A run that timed out was admitted.');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame('Trivy did not produce an admissible result.', $exception->getMessage());
        }
    }

    /**
     * A run that wrote this report to its file and printed nothing, as Trivy does with --output and --quiet.
     * @param array<string, mixed> $report
     */
    private function completed(array $report, int $exitCode): BoundedResult
    {
        file_put_contents($this->output, json_encode($report, JSON_THROW_ON_ERROR));

        return new BoundedResult(ExecutionOutcome::Completed, $exitCode, '', '');
    }

    /**
     * @param list<array<string, mixed>> $results
     * @param array<string, mixed>|null $os
     * @return array<string, mixed>
     */
    private function report(array $results, ?array $os = null): array
    {
        return self::baseReport($results, $os);
    }

    /**
     * @param list<array<string, mixed>> $vulnerabilities
     * @return array<string, mixed>
     */
    private function inventory(string $class, string $type, array $vulnerabilities = []): array
    {
        return self::baseInventory($class, $type, $vulnerabilities);
    }

    /**
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    private function vulnerability(string $id, string $package, string $installed, string $severity, array $fields = []): array
    {
        return ['VulnerabilityID' => $id, 'PkgName' => $package, 'InstalledVersion' => $installed, 'Status' => 'fixed', 'Severity' => $severity, ...$fields];
    }

    /**
     * @param list<array<string, mixed>> $results
     * @param array<string, mixed>|null $os
     * @return array<string, mixed>
     */
    private static function baseReport(array $results, ?array $os): array
    {
        $metadata = ['Size' => 5_843_968, 'ImageID' => self::IMAGE_ID, 'RepoDigests' => ['alpine@sha256:' . self::DIGEST], 'Reference' => 'alpine@sha256:' . self::DIGEST];
        if (null !== $os) {
            $metadata['OS'] = $os;
        }

        return [
            'SchemaVersion' => 2, 'Trivy' => ['Version' => '0.77.0'], 'ReportID' => '01a2570b-ec9e-7cc3-9036-80e9bf62de57',
            'CreatedAt' => '2026-12-08T16:05:28.990839032-03:00', 'ArtifactName' => 'alpine@sha256:' . self::DIGEST,
            'ArtifactType' => 'container_image', 'Metadata' => $metadata, 'Results' => $results,
        ];
    }

    /**
     * @param list<array<string, mixed>> $vulnerabilities
     * @return array<string, mixed>
     */
    private static function baseInventory(string $class, string $type, array $vulnerabilities = []): array
    {
        $inventory = ['Target' => 'target of ' . $type, 'Class' => $class, 'Type' => $type];

        return [] === $vulnerabilities ? $inventory : $inventory + ['Vulnerabilities' => $vulnerabilities];
    }

    /**
     * @param list<SecurityFinding> $findings
     * @return list<array{mixed, mixed, mixed, mixed, mixed, mixed, mixed}> Ordered by subject and rule
     */
    private function rows(array $findings): array
    {
        $rows = [];
        foreach ($findings as $finding) {
            $record = SecurityFindingRecord::fields($finding);
            $rows[] = [$record['subject'], $record['rule'], $record['severity'], $record['cve'], $record['cwe'], $record['cvss_tenths'], $record['cvss_vector']];
        }
        sort($rows);

        return $rows;
    }

    #[Test]
    public function usesTheOfficialFailureFamiliesAndFixedCodes(): void
    {
        foreach ([
            [TrivyUnsupportedVersionException::class, Configuration::class, 9640],
            [TrivyUnauditableImageException::class, Configuration::class, 9641],
            [TrivyIncompleteScanException::class, Runtime::class, 9642],
            [TrivyInvalidReportException::class, Runtime::class, 9643],
            [TrivyChangedImageArchiveException::class, Runtime::class, 9644],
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
