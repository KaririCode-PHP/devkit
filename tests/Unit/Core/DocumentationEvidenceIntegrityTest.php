<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use JsonException;
use KaririCode\Devkit\Core\DocumentationEvidenceIntegrity;
use KaririCode\Devkit\Documentation\EvidenceRecord;
use KaririCode\Devkit\Documentation\EvidenceReport;
use KaririCode\Devkit\Documentation\FileDigest;
use KaririCode\Devkit\Exception\InvalidDocumentationEvidenceManifestException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;

#[CoversClass(DocumentationEvidenceIntegrity::class)]
#[CoversClass(EvidenceRecord::class)]
#[CoversClass(EvidenceReport::class)]
#[CoversClass(FileDigest::class)]
#[CoversClass(InvalidDocumentationEvidenceManifestException::class)]
final class DocumentationEvidenceIntegrityTest extends DocumentationProjectTestCase
{
    private const string MANIFEST = 'docs/evidence-manifest.json';

    protected function setUp(): void
    {
        parent::setUp();
        $this->write('docs/quality/report.json', '{"passed": true}');
        $this->write('docs/quality/other.json', '{"passed": false}');
        $this->write('docs/notes.md', "# Notes\n");
    }

    #[Test]
    public function reportsAnAbsentManifestOnlyWhenItIsRequired(): void
    {
        $integrity = new DocumentationEvidenceIntegrity();

        $this->assertSame(['schemaVersion' => '1.0', 'configured' => false, 'manifestSha256' => null, 'checked' => 0, 'issues' => []], EvidenceRecord::fields($integrity->verify($this->root)));
        $this->assertSame(
            ['schemaVersion' => '1.0', 'configured' => false, 'manifestSha256' => null, 'checked' => 0, 'issues' => ['Missing required evidence manifest: docs/evidence-manifest.json']],
            EvidenceRecord::fields($integrity->verify($this->root, true)),
        );
    }

    /**
     * @param list<mixed> $artifacts
     * @param list<string> $issues
     */
    #[Test]
    #[DataProvider('manifests')]
    public function checksEachPinnedArtifactInOrder(array $artifacts, bool $required, int $checked, array $issues): void
    {
        $artifacts = array_map(fn(mixed $artifact): mixed => \is_array($artifact) && 'pinned' === ($artifact['sha256'] ?? null) && \is_string($artifact['path'] ?? null) ? ['path' => $artifact['path'], 'sha256' => hash_file('sha256', $this->root . '/' . $artifact['path'])] : $artifact, $artifacts);
        $this->write(self::MANIFEST, json_encode(['schemaVersion' => '1.0', 'artifacts' => $artifacts], JSON_THROW_ON_ERROR));

        $this->assertSame(
            ['schemaVersion' => '1.0', 'configured' => true, 'manifestSha256' => hash_file('sha256', $this->root . '/' . self::MANIFEST), 'checked' => $checked, 'issues' => $issues],
            EvidenceRecord::fields(new DocumentationEvidenceIntegrity()->verify($this->root, $required)),
        );
    }

    /** @return iterable<string, array{list<mixed>, bool, int, list<string>}> */
    public static function manifests(): iterable
    {
        $report = ['path' => 'docs/quality/report.json', 'sha256' => 'pinned'];
        $other = ['path' => 'docs/quality/other.json', 'sha256' => 'pinned'];
        $unpinned = ['path' => 'docs/quality/report.json', 'sha256' => str_repeat('0', 64)];

        yield 'every artifact pinned' => [[$report, $other], true, 2, []];
        yield 'no artifact' => [[], false, 0, []];
        yield 'no artifact when one is required' => [[], true, 0, ['No evidence artifacts checked.']];
        yield 'every kind of issue' => [
            [
                'not an entry',
                ['path' => 'docs/quality/report.json', 'sha256' => strtoupper(str_repeat('a', 64))],
                ['path' => 5, 'sha256' => str_repeat('a', 64)],
                ['path' => 'docs/quality/report.json'],
                ['path' => 'docs/notes.md', 'sha256' => 'pinned'],
                ['path' => 'docs/quality/missing.json', 'sha256' => str_repeat('a', 64)],
                $unpinned,
                $report,
                $other,
            ],
            false,
            2,
            [
                'Invalid evidence entry: 1',
                'Invalid evidence entry: 2',
                'Invalid evidence entry: 3',
                'Invalid evidence entry: 4',
                'Evidence source outside scope: docs/notes.md',
                'Evidence source outside scope: docs/quality/missing.json',
                'Evidence digest mismatch: docs/quality/report.json',
                'Duplicate evidence entry: docs/quality/report.json',
            ],
        ];
        yield 'nothing checked when one is required' => [[['path' => 'docs/notes.md', 'sha256' => 'pinned'], ['path' => 'docs/notes.md', 'sha256' => 'pinned']], true, 0, [
            'Evidence source outside scope: docs/notes.md',
            'Duplicate evidence entry: docs/notes.md',
            'No evidence artifacts checked.',
        ]];
    }

    #[Test]
    #[DataProvider('unreadableManifests')]
    public function refusesAManifestItCannotRead(string $bytes, string $exception, string $message): void
    {
        $this->write(self::MANIFEST, $bytes);

        $this->expectException($exception);
        $this->expectExceptionMessage($message);
        new DocumentationEvidenceIntegrity()->verify($this->root);
    }

    /** @return iterable<string, array{string, class-string<\Throwable>, string}> */
    public static function unreadableManifests(): iterable
    {
        $expected = 'Expected evidence manifest schemaVersion 1.0 and an artifacts list.';

        yield 'invalid JSON' => ['{', JsonException::class, 'Syntax error'];
        yield 'a string' => ['"manifest"', RuntimeException::class, $expected];
        yield 'another version' => ['{"schemaVersion": "2.0", "artifacts": []}', RuntimeException::class, $expected];
        yield 'no version' => ['{"artifacts": []}', RuntimeException::class, $expected];
        yield 'no artifacts' => ['{"schemaVersion": "1.0"}', RuntimeException::class, $expected];
        yield 'artifacts that are not a list' => ['{"schemaVersion": "1.0", "artifacts": {"report": "docs/quality/report.json"}}', RuntimeException::class, $expected];
    }
}
