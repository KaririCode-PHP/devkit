<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Security;

use InvalidArgumentException;
use KaririCode\Devkit\Security\EvidenceContext;
use KaririCode\Devkit\Security\ProviderScanReport;
use KaririCode\Devkit\Security\RecipeDigestReview;
use KaririCode\Devkit\Security\RecipeInputs;
use KaririCode\Devkit\Security\ReportOrigin;
use KaririCode\Devkit\Security\ScannedSource;
use KaririCode\Devkit\Security\ScanStatus;
use KaririCode\Devkit\Security\SecurityConfiguration;
use KaririCode\Devkit\Security\SecurityEvidence;
use KaririCode\Devkit\Security\SecurityFinding;
use KaririCode\Devkit\Security\SecurityPolicy;
use KaririCode\Devkit\Security\Workspace;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(RecipeDigestReview::class)]
#[CoversClass(RecipeInputs::class)]
final class RecipeDigestReviewTest extends TestCase
{
    private const string NAME = 'kariricode/rest-api';
    private const string TARGET = 'config/packages/rest-api.php';
    private const string TEMPLATE = 'recipe/rest-api.php';

    private string $root;
    private string $original;
    private string $installed;
    private array $facts;
    private array $record;
    private EvidenceContext $context;

    #[Override]
    protected function setUp(): void
    {
        $this->root = Workspace::create('review-', ['vendor', 'vendor/composer', 'vendor/kariricode', 'vendor/kariricode/rest-api', 'vendor/kariricode/rest-api/recipe', 'config', 'config/packages']);
        $package = [
            'name' => self::NAME, 'version' => 'v1.2.3',
            'source' => ['reference' => str_repeat('a', 40), 'url' => 'https://github.com/KaririCode-PHP/rest-api.git'],
            'extra' => ['kariricode' => ['recipe' => ['files' => [self::TEMPLATE => self::TARGET]]]],
        ];
        $vendor = $this->root . '/vendor/' . self::NAME;
        $this->original = $vendor . '/' . self::TEMPLATE;
        $this->installed = $this->root . '/vendor/composer/installed.json';
        file_put_contents($this->original, 'template bytes');
        file_put_contents($this->root . '/' . self::TARGET, 'custom application bytes');
        file_put_contents($vendor . '/composer.json', self::json($package));
        $composer = self::json(['packages' => [$package]]);
        file_put_contents($this->installed, $composer);
        file_put_contents($this->root . '/composer.lock', $composer);
        $digest = hash_file('sha256', $this->original);
        $lock = json_encode([self::NAME => ['version' => 'v1.2.3', 'files' => [self::TARGET => $digest]]], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        file_put_contents($this->root . '/kariricode.lock', $lock);
        $this->context = $this->context();
        $this->facts = [
            'rule' => RecipeDigestReview::RULE, 'application' => basename($this->root),
            'revision' => $this->context->source->revision, 'source_sha256' => $this->context->source->sha256,
            'composer_lock_sha256' => hash('sha256', $composer), 'recipe_lock_sha256' => hash('sha256', $lock),
            'templates' => [[
                'line' => 5, 'package' => self::NAME, 'version' => 'v1.2.3', 'reference' => str_repeat('a', 40),
                'template' => self::TEMPLATE, 'target' => self::TARGET, 'sha256' => $digest,
            ]],
        ];
        $this->record = [
            'schema_version' => '1.0', 'provider' => 'gitleaks', 'provider_version' => '8.30.1',
            'provider_sha256' => str_repeat('b', 64), 'category' => 'secret', 'subject_kind' => 'source',
            'subject' => 'kariricode.lock', 'line' => 5, 'rule' => 'generic-api-key', 'occurrence' => '5:31-5:111',
            'severity' => 'unknown', 'confidence' => 'unknown', 'cve' => null, 'cwe' => null, 'cvss_tenths' => null, 'cvss_vector' => null,
        ];
    }

    #[Override]
    protected function tearDown(): void
    {
        Workspace::remove($this->root);
    }

    private function context(bool $dirty = false, bool $missing = false): EvidenceContext
    {
        $pin = ['id' => 'gitleaks', 'version' => '8.30.1', 'path' => '/opt/gitleaks', 'sha256' => str_repeat('b', 64), 'timeout_ms' => 1000, 'output_bytes' => 4096];
        $pins = $missing ? [$pin, array_replace($pin, ['id' => 'semgrep'])] : [$pin];

        return new EvidenceContext(
            SecurityConfiguration::fromJson(self::json(['schema_version' => '1.0', 'required' => array_column($pins, 'id'), 'providers' => $pins])),
            SecurityPolicy::fromArray(['schema_version' => '1.0', 'minimum_blocking_severity' => 'medium']),
            new ScannedSource(str_repeat('c', 40), str_repeat('d', 64), $dirty),
            str_repeat('e', 32),
        );
    }

    private static function json(array $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    private function review(array $others = [], ?string $pin = null, ScanStatus $status = ScanStatus::Complete): array
    {
        $origin = new ReportOrigin('gitleaks', '8.30.1', str_repeat('b', 64), SecurityEvidence::scope($this->context));
        $findings = array_map(SecurityFinding::fromArray(...), [$this->record, ...$others]);
        $evidence = SecurityEvidence::create($this->context, [new ProviderScanReport($origin, $status, $findings)]);
        $facts = self::json($this->facts);

        return RecipeDigestReview::review(
            $this->root,
            $this->context,
            ['bytes' => $evidence, 'sha256' => hash('sha256', $evidence)],
            ['bytes' => $facts, 'sha256' => $pin ?? hash('sha256', $facts)],
        );
    }

    #[Test]
    #[Group('fail-closed')]
    public function aCustomizedTargetKeepsTheOriginalFindingAndAnUnrelatedFindingStillBlocks(): void
    {
        $other = array_replace($this->record, ['line' => 6, 'occurrence' => '6:1-6:70']);
        $review = $this->review([$other]);
        self::assertSame('failed', $review['outcome']);
        $index = array_column($review['findings'], 'provenance', 'fingerprint');
        self::assertSame('verified-template', $index[SecurityFinding::fromArray($this->record)->fingerprint()]);
        self::assertSame('unresolved', $index[SecurityFinding::fromArray($other)->fingerprint()]);
        self::assertSame('failed', $this->review()['outcome']);
        $this->context = $this->context(missing: true);
        self::assertSame('incomplete', $this->review()['outcome']);
    }

    public static function changed(): iterable
    {
        yield 'other rule' => ['finding', 'rule', 'github-pat'];
        yield 'other subject' => ['finding', 'subject', 'other.lock'];
        yield 'other occurrence on same line' => ['finding', 'occurrence', '5:32-5:111'];
        yield 'other package' => ['template', 'package', 'kariricode/other'];
        yield 'other version' => ['template', 'version', 'v1.2.4'];
        yield 'other commit' => ['template', 'reference', str_repeat('f', 40)];
        yield 'other target' => ['template', 'target', 'tests/Other.php'];
        yield 'other digest' => ['template', 'sha256', str_repeat('3', 64)];
        yield 'other template' => ['template', 'template', 'recipe/other.php'];
        yield 'unsafe path' => ['template', 'template', 'recipe/../other.php'];
        yield 'extra key' => ['template', 'reason', 'unsolicited'];
        yield 'wrong type' => ['template', 'version', 1];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('changed')]
    public function unsupportedEvidenceStaysUnresolved(string $where, string $key, string|int $value): void
    {
        if ('finding' === $where) {
            $this->record[$key] = $value;
        } else {
            $this->facts['templates'][0][$key] = $value;
        }
        $review = $this->review();
        self::assertSame('failed', $review['outcome']);
        self::assertSame('unresolved', $review['findings'][0]['provenance']);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aLookalikeReplacementOrLinkCannotStandInForTheOriginal(): void
    {
        file_put_contents($this->original, 'changed');
        self::assertSame('unresolved', $this->review()['findings'][0]['provenance']);
        unlink($this->original);
        file_put_contents($this->root . '/other', 'template bytes');
        symlink($this->root . '/other', $this->original);
        self::assertSame('unresolved', $this->review()['findings'][0]['provenance']);
    }

    #[Test]
    #[Group('fail-closed')]
    public function installedReferenceAndUnambiguousMappingAreRequired(): void
    {
        $bytes = file_get_contents($this->installed);
        file_put_contents($this->installed, str_replace(str_repeat('a', 40), str_repeat('0', 40), $bytes));
        self::assertSame('unresolved', $this->review()['findings'][0]['provenance']);
        file_put_contents($this->installed, $bytes);
        $this->facts['templates'][] = $this->facts['templates'][0];
        self::assertSame('unresolved', $this->review()['findings'][0]['provenance']);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aMatchingLineOutsideTheRecipeCannotBorrowItsProvenance(): void
    {
        $path = $this->root . '/kariricode.lock';
        $lines = explode("\n", file_get_contents($path));
        $field = $lines[4];
        $lines[4] = str_replace('/', '\/', $field);
        $raw = substr(implode("\n", $lines), 0, -2) . ",\n    \"other\": {\n        \"files\": {\n" . $field . "\n        }\n    }\n}";
        file_put_contents($path, $raw);
        $this->facts['recipe_lock_sha256'] = hash('sha256', $raw);
        $this->facts['templates'][0]['line'] = 10;
        $this->record['line'] = 10;
        $this->record['occurrence'] = '10:31-10:111';
        $review = $this->review();
        self::assertSame('failed', $review['outcome']);
        self::assertSame('unresolved', $review['findings'][0]['provenance']);
    }

    #[Test]
    #[Group('fail-closed')]
    public function rejectsDuplicateDecodedKeysEvenWithAnUpdatedLockPin(): void
    {
        $path = $this->root . '/kariricode.lock';
        $raw = '{"kariricode\\/rest-api":{},' . substr(file_get_contents($path), 1);
        file_put_contents($path, $raw);
        $this->facts['recipe_lock_sha256'] = hash('sha256', $raw);
        $this->expectException(InvalidArgumentException::class);
        $this->review();
    }

    #[Test]
    #[Group('fail-closed')]
    public function rejectsUnpinnedFacts(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->review(pin: str_repeat('0', 64));
    }

    #[Test]
    #[Group('fail-closed')]
    public function rejectsAnotherRevision(): void
    {
        $this->facts['revision'] = str_repeat('1', 40);
        $this->expectException(InvalidArgumentException::class);
        $this->review();
    }

    #[Test]
    #[Group('fail-closed')]
    public function rejectsDirtySource(): void
    {
        $this->context = $this->context(dirty: true);
        $this->expectException(InvalidArgumentException::class);
        $this->review();
    }

    #[Test]
    #[Group('fail-closed')]
    public function rejectsFailedScanner(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->review(status: ScanStatus::Error);
    }

    #[Test]
    #[Group('fail-closed')]
    public function rejectsAChangedLock(): void
    {
        file_put_contents($this->root . '/kariricode.lock', "\n", FILE_APPEND);
        $this->expectException(InvalidArgumentException::class);
        $this->review();
    }
}
