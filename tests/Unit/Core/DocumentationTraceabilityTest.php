<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use JsonException;
use KaririCode\Devkit\Core\DocumentationTraceability;
use KaririCode\Devkit\Documentation\Endpoint;
use KaririCode\Devkit\Documentation\EndpointRecord;
use KaririCode\Devkit\Documentation\KnowledgeSection;
use KaririCode\Devkit\Documentation\Traceability;
use KaririCode\Devkit\Documentation\TraceabilityRecord;
use KaririCode\Devkit\Documentation\TraceLink;
use KaririCode\Devkit\Documentation\TraceLinkProblem;
use KaririCode\Devkit\Exception\InvalidDocumentationTraceabilityManifestException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;

#[CoversClass(DocumentationTraceability::class)]
#[CoversClass(Endpoint::class)]
#[CoversClass(EndpointRecord::class)]
#[CoversClass(Traceability::class)]
#[CoversClass(TraceabilityRecord::class)]
#[CoversClass(TraceLink::class)]
#[CoversClass(KnowledgeSection::class)]
#[CoversClass(TraceLinkProblem::class)]
#[CoversClass(InvalidDocumentationTraceabilityManifestException::class)]
final class DocumentationTraceabilityTest extends DocumentationProjectTestCase
{
    private const string MANIFEST = 'docs/traceability.json';

    protected function setUp(): void
    {
        parent::setUp();
        $this->write('docs/spec/SPEC-001.md', '# Specification');
        $this->write('docs/adr/ADR-001.md', '# Decision');
        $this->write('docs/quality/report.json', '{}');
        $this->write('docs/notes.md', '# Notes');
        $this->write('tests/Unit/ServiceTest.php', '<?php class ServiceTest {}');
        $this->write('src/Service.php', '<?php namespace Demo; class Service implements Contract {} interface Contract {}');
        $this->write('src/Twin.php', '<?php namespace Demo; class Twin {}');
        $this->write('src/UpperTwin.php', '<?php namespace Demo; class TWIN {}');
    }

    #[Test]
    public function listsTheLinkableSourcesAndContractsWithoutAManifest(): void
    {
        $traceability = new DocumentationTraceability();
        $expected = [
            'schemaVersion' => '1.0',
            'configured' => false,
            'manifestSha256' => null,
            'sources' => [
                $this->file('docs/adr/ADR-001.md', 'decision'),
                $this->file('docs/quality/report.json', 'evidence'),
                $this->file('docs/spec/SPEC-001.md', 'specification'),
                $this->file('tests/Unit/ServiceTest.php', 'test'),
            ],
            'contracts' => [$this->symbol('Demo\\Contract', 'src/Service.php', 'interface')],
            'links' => [],
            'issues' => [],
        ];

        $this->assertSame($expected, TraceabilityRecord::fields($traceability->build($this->root)));
        $this->assertSame([...$expected, 'issues' => ['Missing required traceability manifest: docs/traceability.json']], TraceabilityRecord::fields($traceability->build($this->root, true)));
    }

    #[Test]
    public function keepsEachLinkWhoseEndpointsResolveToOneIdentity(): void
    {
        $service = ['kind' => 'symbol', 'id' => 'demo\\service'];
        $specification = ['kind' => 'file', 'id' => 'docs/spec/SPEC-001.md'];
        $this->write(self::MANIFEST, json_encode(['schemaVersion' => '1.0', 'links' => [
            ['relation' => 'implements', 'from' => $service, 'to' => $specification],
            ['relation' => 'verifies', 'from' => ['kind' => 'file', 'id' => 'tests/Unit/ServiceTest.php'], 'to' => ['kind' => 'symbol', 'id' => '\\Demo\\Contract']],
            'not a link',
            ['relation' => 'IMPLEMENTS', 'from' => $service, 'to' => $specification],
            ['relation' => 5, 'from' => $service, 'to' => $specification],
            ['relation' => 'implements', 'to' => $specification],
            ['relation' => 'implements', 'from' => ['kind' => 'directory', 'id' => 'src'], 'to' => $specification],
            ['relation' => 'implements', 'from' => ['kind' => 'symbol', 'id' => 7], 'to' => $specification],
            ['relation' => 'implements', 'from' => ['kind' => 'symbol', 'id' => 'Demo\\Twin'], 'to' => $specification],
            ['relation' => 'supports', 'from' => ['kind' => 'file', 'id' => '../outside'], 'to' => $service],
            ['relation' => 'decides', 'from' => $specification, 'to' => $specification],
            ['relation' => 'implements', 'from' => ['kind' => 'symbol', 'id' => 'Demo\\Service'], 'to' => $specification],
            ['relation' => 'specifies', 'from' => $service, 'to' => $specification],
            ['relation' => 'documents', 'from' => ['kind' => 'file', 'id' => 'README.md'], 'to' => ['kind' => 'file', 'id' => 'docs/notes.md']],
        ]], JSON_THROW_ON_ERROR));

        $report = TraceabilityRecord::fields(new DocumentationTraceability()->build($this->root, true));

        $this->assertTrue($report['configured']);
        $this->assertSame(hash_file('sha256', $this->root . '/' . self::MANIFEST), $report['manifestSha256']);
        $serviceEndpoint = $this->symbol('Demo\\Service', 'src/Service.php', 'class');
        $specificationEndpoint = $this->file('docs/spec/SPEC-001.md', 'specification');
        $this->assertSame([
            ['relation' => 'implements', 'from' => $serviceEndpoint, 'to' => $specificationEndpoint],
            ['relation' => 'verifies', 'from' => $this->file('tests/Unit/ServiceTest.php', 'test'), 'to' => $this->symbol('Demo\\Contract', 'src/Service.php', 'interface')],
            ['relation' => 'specifies', 'from' => $serviceEndpoint, 'to' => $specificationEndpoint],
            ['relation' => 'documents', 'from' => $this->file('README.md', 'overview'), 'to' => $this->file('docs/notes.md', 'document')],
        ], $report['links']);
        $this->assertSame([
            'Link 3: invalid relation.',
            'Link 4: invalid relation.',
            'Link 5: invalid relation.',
            'Link 6: unresolved or ambiguous endpoint.',
            'Link 7: unresolved or ambiguous endpoint.',
            'Link 8: unresolved or ambiguous endpoint.',
            'Link 9: unresolved or ambiguous endpoint.',
            'Link 10: unresolved or ambiguous endpoint.',
            'Link 11: identical endpoints.',
            'Link 12: duplicate link.',
        ], $report['issues']);
    }

    #[Test]
    #[DataProvider('unreadableManifests')]
    public function refusesAManifestItCannotRead(string $bytes, string $exception, string $message): void
    {
        $this->write(self::MANIFEST, $bytes);

        $this->expectException($exception);
        $this->expectExceptionMessage($message);
        new DocumentationTraceability()->build($this->root);
    }

    /** @return iterable<string, array{string, class-string<\Throwable>, string}> */
    public static function unreadableManifests(): iterable
    {
        $expected = 'Invalid traceability manifest: expected schemaVersion 1.0 and a links list.';

        yield 'invalid JSON' => ['{', JsonException::class, 'Syntax error'];
        yield 'a string' => ['"links"', RuntimeException::class, $expected];
        yield 'another version' => ['{"schemaVersion": "2.0", "links": []}', RuntimeException::class, $expected];
        yield 'no links' => ['{"schemaVersion": "1.0"}', RuntimeException::class, $expected];
        yield 'links that are not a list' => ['{"schemaVersion": "1.0", "links": {"first": {}}}', RuntimeException::class, $expected];
    }

    /** @return array{kind: string, id: string, path: string, line: ?int, sha256: string, role: string} */
    private function file(string $path, string $role): array
    {
        return ['kind' => 'file', 'id' => $path, 'path' => $path, 'line' => null, 'sha256' => (string) hash_file('sha256', $this->root . '/' . $path), 'role' => $role];
    }

    /** @return array{kind: string, id: string, path: string, line: ?int, sha256: string, role: string} */
    private function symbol(string $name, string $path, string $kind): array
    {
        return ['kind' => 'symbol', 'id' => $name, 'path' => $path, 'line' => 1, 'sha256' => (string) hash_file('sha256', $this->root . '/' . $path), 'role' => $kind];
    }
}
