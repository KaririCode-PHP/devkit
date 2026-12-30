<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use Closure;
use KaririCode\Devkit\Core\DocumentationKnowledgeIntegrity;
use KaririCode\Devkit\Documentation\AdmittedExport;
use KaririCode\Devkit\Documentation\ExportedInventory;
use KaririCode\Devkit\Documentation\ExportedInventoryProblem;
use KaririCode\Devkit\Documentation\KnowledgeInspection;
use KaririCode\Devkit\Documentation\KnowledgeInspectionRecord;
use KaririCode\Devkit\Documentation\KnowledgeSection;
use KaririCode\Devkit\Documentation\PackageName;
use KaririCode\Devkit\Documentation\Reference;
use KaririCode\Devkit\Documentation\ReferenceRecord;
use KaririCode\Devkit\Documentation\ReleaseTag;
use KaririCode\Devkit\Documentation\SymbolIdentity;
use KaririCode\Devkit\Documentation\SymbolIdentityRecord;
use KaririCode\Devkit\ValueObject\GitRevision;
use KaririCode\Devkit\ValueObject\Sha256;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(DocumentationKnowledgeIntegrity::class)]
#[CoversClass(ExportedInventory::class)]
#[CoversClass(KnowledgeInspection::class)]
#[CoversClass(KnowledgeInspectionRecord::class)]
#[CoversClass(KnowledgeSection::class)]
#[CoversClass(Reference::class)]
#[CoversClass(ReferenceRecord::class)]
#[CoversClass(SymbolIdentity::class)]
#[CoversClass(SymbolIdentityRecord::class)]
#[CoversClass(AdmittedExport::class)]
#[CoversClass(PackageName::class)]
#[CoversClass(ReleaseTag::class)]
#[CoversClass(ExportedInventoryProblem::class)]
final class DocumentationKnowledgeIntegrityTest extends DocumentationProjectTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->write('src/Service.php', '<?php namespace Example; interface Contract {} class Service implements Contract { public \Vendor\Thing $thing; public Twin $twin; }');
        $this->write('src/First.php', '<?php namespace Example; class Twin {}');
        $this->write('src/Second.php', '<?php namespace Example; class TWIN {}');
    }

    #[Test]
    public function admitsAnExportAsItWasWritten(): void
    {
        $inspection = new DocumentationKnowledgeIntegrity()->inspect($this->encode($this->export()));
        $digest = hash_file('sha256', $this->root . '/src/Service.php');

        $this->assertSame([
            'package' => 'example/library',
            'revision' => null,
            'tag' => null,
            'passed' => true,
            'publicationEligible' => false,
            'symbols' => [
                ['name' => 'Example\\Twin', 'path' => 'src/First.php', 'sha256' => hash_file('sha256', $this->root . '/src/First.php'), 'line' => 1],
                ['name' => 'Example\\TWIN', 'path' => 'src/Second.php', 'sha256' => hash_file('sha256', $this->root . '/src/Second.php'), 'line' => 1],
                ['name' => 'Example\\Contract', 'path' => 'src/Service.php', 'sha256' => $digest, 'line' => 1],
                ['name' => 'Example\\Service', 'path' => 'src/Service.php', 'sha256' => $digest, 'line' => 1],
            ],
            'references' => [
                ['from' => 'Example\\Service', 'to' => 'Example\\Contract', 'relation' => 'implements', 'status' => 'internal', 'path' => 'src/Service.php', 'line' => 1],
                ['from' => 'Example\\Service', 'to' => 'Vendor\\Thing', 'relation' => 'property-type', 'status' => 'outside-inventory', 'path' => 'src/Service.php', 'line' => 1],
                ['from' => 'Example\\Service', 'to' => 'Example\\Twin', 'relation' => 'property-type', 'status' => 'ambiguous', 'path' => 'src/Service.php', 'line' => 1],
            ],
            'issues' => [],
        ], KnowledgeInspectionRecord::fields($inspection));
    }

    #[Test]
    public function refusesBytesThatAreNotJson(): void
    {
        $invalid = ['package' => null, 'revision' => null, 'tag' => null, 'passed' => false, 'publicationEligible' => false, 'symbols' => [], 'references' => [], 'issues' => ['Invalid JSON.']];
        $export = $this->export();
        $export['sections']['inventory']['overflow'] = 'beyond the float range';

        $this->assertSame($invalid, $this->document('{'));
        // A number beyond the float range decodes to INF, which JSON cannot encode again.
        $this->assertSame($invalid, $this->document(str_replace('"beyond the float range"', '1e999', $this->encode($export))));
        $this->assertSame($invalid, $this->document(str_replace('"beyond the float range"', '-1e999', $this->encode($export))));
    }

    /**
     * @param Closure(array<array-key, mixed>): array<array-key, mixed> $tamper
     * @param list<string> $issues
     */
    #[Test]
    #[DataProvider('tamperedExports')]
    public function reportsEveryTamperedPartInTheOrderOfItsChecks(Closure $tamper, bool $reseal, array $issues): void
    {
        $export = $tamper($this->export());
        $inspection = new DocumentationKnowledgeIntegrity()->inspect($this->encode($reseal ? $this->reseal($export) : $export));

        $this->assertSame($issues, $inspection->issues);
        $this->assertFalse($inspection->passed);
        $this->assertFalse($inspection->publicationEligible);
    }

    /** @return iterable<string, array{Closure(array<array-key, mixed>): array<array-key, mixed>, bool, list<string>}> */
    public static function tamperedExports(): iterable
    {
        $set = static fn(array $path, mixed $value): Closure => static fn(array $export): array => self::with($export, $path, $value);
        $drop = static fn(array $path): Closure => static fn(array $export): array => self::without($export, $path);

        yield 'an envelope of another version' => [$set(['schemaVersion'], '2.0'), false, ['Unsupported knowledge envelope.']];
        yield 'sections that are not an object' => [$set(['sections'], 'sections'), false, ['Unsupported knowledge envelope.']];
        yield 'an envelope that is a list' => [static fn(array $export): array => [$export], false, ['Unsupported knowledge envelope.']];
        yield 'no section manifest' => [$drop(['manifest']), false, ['Unsupported knowledge envelope.']];
        yield 'inventory sources that are not a list' => [$set(['sections', 'inventory', 'sources'], ['a' => 1]), false, ['Invalid inventory section.']];
        yield 'no inventory' => [$drop(['sections', 'inventory']), true, ['Invalid inventory section.']];
        yield 'package metadata that is not an object' => [$set(['sections', 'inventory', 'package'], 'example/library'), false, ['Invalid package metadata.']];
        yield 'an invalid package name' => [$set(['sections', 'inventory', 'package', 'name'], 'Example'), true, ['Invalid package identity.']];
        yield 'a package name after other text' => [$set(['sections', 'inventory', 'package', 'name'], 'Vendor example/library'), true, ['Invalid package identity.']];
        yield 'a package name before other text' => [$set(['sections', 'inventory', 'package', 'name'], 'example/library!'), true, ['Invalid package identity.']];
        yield 'a package name before a line end' => [$set(['sections', 'inventory', 'package', 'name'], "example/library\n"), true, ['Invalid package identity.']];
        yield 'no PHP constraint' => [$drop(['sections', 'inventory', 'package', 'php']), true, ['Invalid package identity.']];
        yield 'another source count' => [$set(['sourceCount'], 7), false, ['Inventory envelope mismatch.']];
        yield 'another package' => [$set(['package', 'php'], '^8.5'), false, ['Inventory envelope mismatch.']];
        yield 'another inventory digest' => [$set(['inventorySha256'], str_repeat('0', 64)), false, ['Inventory envelope mismatch.']];
        yield 'another sections digest' => [$set(['sectionsSha256'], str_repeat('0', 64)), false, ['Section manifest or digest mismatch.']];
        yield 'a manifest out of order' => [static fn(array $export): array => self::with($export, ['manifest'], array_reverse(self::listAt($export, ['manifest']))), false, ['Section manifest or digest mismatch.']];
        yield 'a section of another version' => [$set(['sections', 'lint', 'schemaVersion'], '2.0'), true, ['Missing or unsupported section: lint', 'Section manifest or digest mismatch.']];
        yield 'a missing gate section' => [$drop(['sections', 'examples']), true, ['Missing or unsupported section: examples', 'Invalid gate report: examples']];
        yield 'a duplicate source' => [static fn(array $export): array => self::with($export, ['sections', 'inventory', 'sources'], [...self::listAt($export, ['sections', 'inventory', 'sources']), self::listAt($export, ['sections', 'inventory', 'sources'])[0]]), true, ['Invalid or duplicate source identity.']];
        yield 'a source that is not an object' => [$set(['sections', 'inventory', 'sources', 0], 'LICENSE'), true, ['Invalid or duplicate source identity.']];
        yield 'a source without a path' => [$drop(['sections', 'inventory', 'sources', 0, 'path']), true, ['Invalid or duplicate source identity.']];
        yield 'a source without a digest' => [$drop(['sections', 'inventory', 'sources', 0, 'sha256']), true, ['Invalid or duplicate source identity.']];
        yield 'two sources without an identity' => [static fn(array $export): array => self::with(self::with($export, ['sections', 'inventory', 'sources', 0], null), ['sections', 'inventory', 'sources', 1, 'role'], 7), true, ['Invalid or duplicate source identity.', 'Invalid or duplicate source identity.']];
        yield 'a source path outside the project' => [$set(['sections', 'inventory', 'sources', 0, 'path'], '../LICENSE'), true, ['Invalid or duplicate source identity.']];
        yield 'a source path with a drive' => [$set(['sections', 'inventory', 'sources', 0, 'path'], 'C:LICENSE'), true, ['Invalid or duplicate source identity.']];
        yield 'a source path with a null byte' => [$set(['sections', 'inventory', 'sources', 0, 'path'], "LICENSE\0"), true, ['Invalid or duplicate source identity.']];
        yield 'a source path with a backslash' => [$set(['sections', 'inventory', 'sources', 0, 'path'], 'docs\\LICENSE'), true, ['Invalid or duplicate source identity.']];
        yield 'a source digest that is not lowercase hex' => [$set(['sections', 'inventory', 'sources', 0, 'sha256'], str_repeat('A', 64)), true, ['Invalid or duplicate source identity.']];
        yield 'a source without a role' => [$drop(['sections', 'inventory', 'sources', 0, 'role']), true, ['Invalid or duplicate source identity.']];
        yield 'a declaration index that is not a list' => [$set(['sections', 'declarations', 'symbols'], ['a' => 1]), true, ['Invalid declaration index.', 'Invalid architectural reference.', 'Invalid architectural reference.', 'Invalid architectural reference.']];
        yield 'declarations that are not an object' => [$set(['sections', 'declarations'], []), true, ['Missing or unsupported section: declarations', 'Section manifest or digest mismatch.', 'Invalid declaration index.', 'Invalid architectural reference.', 'Invalid architectural reference.', 'Invalid architectural reference.']];
        yield 'a declaration that is not an object' => [$set(['sections', 'declarations', 'symbols', 2], 'Example\\Contract'), true, ['Invalid declaration source identity.', 'Architectural reference status or owner mismatch.']];
        yield 'a declaration without a path' => [$drop(['sections', 'declarations', 'symbols', 2, 'path']), true, ['Invalid declaration source identity.', 'Architectural reference status or owner mismatch.']];
        yield 'a declaration without a digest' => [$drop(['sections', 'declarations', 'symbols', 2, 'sha256']), true, ['Invalid declaration source identity.', 'Architectural reference status or owner mismatch.']];
        yield 'a declaration without a line' => [$drop(['sections', 'declarations', 'symbols', 2, 'line']), true, ['Invalid declaration source identity.', 'Architectural reference status or owner mismatch.']];
        yield 'a declaration on line zero' => [$set(['sections', 'declarations', 'symbols', 3, 'line'], 0), true, ['Invalid declaration source identity.', 'Invalid architectural reference.', 'Invalid architectural reference.', 'Invalid architectural reference.']];
        yield 'a declaration without a name' => [$set(['sections', 'declarations', 'symbols', 2, 'name'], ''), true, ['Invalid declaration source identity.', 'Architectural reference status or owner mismatch.']];
        yield 'a declaration of another digest' => [$set(['sections', 'declarations', 'symbols', 0, 'sha256'], str_repeat('0', 64)), true, ['Invalid declaration source identity.', 'Architectural reference status or owner mismatch.']];
        yield 'an edge index that is not a list' => [$set(['sections', 'architecture', 'edges'], 'edges'), true, ['Invalid architectural edge index.']];
        yield 'an edge that is not an object' => [$set(['sections', 'architecture', 'edges', 0], 'implements'), true, ['Invalid architectural reference.']];
        yield 'an edge from nothing' => [$drop(['sections', 'architecture', 'edges', 0, 'from']), true, ['Invalid architectural reference.']];
        yield 'an edge without a file' => [$drop(['sections', 'architecture', 'edges', 0, 'path']), true, ['Invalid architectural reference.']];
        yield 'an edge without a relation' => [$drop(['sections', 'architecture', 'edges', 0, 'relation']), true, ['Invalid architectural reference.']];
        yield 'an edge of an unknown status' => [$set(['sections', 'architecture', 'edges', 0, 'status'], 'external'), true, ['Invalid architectural reference.']];
        yield 'an edge in a file its declaration is not in' => [$set(['sections', 'architecture', 'edges', 0, 'path'], 'src/First.php'), true, ['Invalid architectural reference.']];
        yield 'an edge to nothing' => [$set(['sections', 'architecture', 'edges', 0, 'to'], ''), true, ['Invalid architectural reference.']];
        yield 'an edge on line zero' => [$set(['sections', 'architecture', 'edges', 0, 'line'], 0), true, ['Invalid architectural reference.']];
        yield 'an edge that claims another status' => [$set(['sections', 'architecture', 'edges', 1, 'status'], 'internal'), true, ['Architectural reference status or owner mismatch.']];
        yield 'two edges that claim another status' => [static fn(array $export): array => self::with(self::with($export, ['sections', 'architecture', 'edges', 0, 'status'], 'ambiguous'), ['sections', 'architecture', 'edges', 2, 'status'], 'internal'), true, ['Architectural reference status or owner mismatch.', 'Architectural reference status or owner mismatch.']];
        yield 'an edge from an ambiguous declaration' => [$set(['sections', 'architecture', 'edges', 2, 'from'], 'Example\\Twin'), true, ['Invalid architectural reference.']];
        yield 'a gate report without a list of issues' => [$set(['sections', 'lint', 'issues'], 'none'), true, ['Invalid gate report: lint']];
        yield 'a gate diagnostic that is not text' => [$set(['sections', 'references', 'issues'], [7]), true, ['Invalid gate diagnostic: references']];
        yield 'two gate reports without a list of issues' => [static fn(array $export): array => self::without(self::with($export, ['sections', 'lint', 'issues'], null), ['sections', 'references', 'issues']), true, ['Invalid gate report: lint', 'Invalid gate report: references']];
        yield 'gate diagnostics of which one is text' => [$set(['sections', 'lint', 'issues'], [7, 'broken', null]), true, ['Invalid gate diagnostic: lint', 'Invalid gate diagnostic: lint', 'Gate status mismatch.', 'lint: broken']];
        yield 'another gate status' => [$set(['passed'], false), false, ['Gate status mismatch.']];
        yield 'other gate issues' => [$set(['issues'], ['lint: invented']), false, ['Gate status mismatch.']];
        yield 'provenance requested without its section' => [$set(['provenanceRequested'], true), false, ['Invalid provenance identity.']];
        yield 'an unknown provenance request' => [$set(['provenanceRequested'], 'yes'), false, ['Unexpected provenance state.']];
        yield 'a revision without provenance' => [$set(['revision'], str_repeat('a', 40)), false, ['Unexpected provenance state.']];
        yield 'a release without provenance' => [$set(['sections', 'release'], ['schemaVersion' => '1.0', 'tag' => 'v1.0.0', 'revision' => null, 'issues' => []]), true, ['Invalid release identity.']];
        yield 'a release that is not an object' => [$set(['sections', 'release'], []), true, ['Missing or unsupported section: release', 'Section manifest or digest mismatch.', 'Invalid gate report: release', 'Invalid release identity.']];
        yield 'several parts at once' => [static fn(array $export): array => self::with(self::with($export, ['sourceCount'], 0), ['passed'], false), false, ['Inventory envelope mismatch.', 'Gate status mismatch.']];
    }

    #[Test]
    public function reportsTheRecordedGateIssuesAfterItsOwnFindings(): void
    {
        $this->write('README.md', "# Example\n[Broken](missing.md)\n");
        $export = $this->export();
        $integrity = new DocumentationKnowledgeIntegrity();

        $inspection = $integrity->inspect($this->encode($export));
        $this->assertFalse($inspection->passed);
        $this->assertSame(['lint: README.md:2: missing or external local link: missing.md'], $inspection->issues);

        $inspection = $integrity->inspect($this->encode(self::with($export, ['sourceCount'], 0)));
        $this->assertSame(['Inventory envelope mismatch.', 'lint: README.md:2: missing or external local link: missing.md'], $inspection->issues);
    }

    #[Test]
    public function admitsForPublicationOnlyAnExportBoundToAReleaseTag(): void
    {
        $this->commit('v1.0.0');
        $integrity = new DocumentationKnowledgeIntegrity();
        $release = $this->export(true, 'v1.0.0');

        $inspection = $integrity->inspect($this->encode($release));
        $this->assertSame([], $inspection->issues);
        $this->assertTrue($inspection->passed);
        $this->assertTrue($inspection->publicationEligible);
        $this->assertSame('v1.0.0', $inspection->tag?->name);
        $this->assertSame($release['revision'], $inspection->revision?->digits);
        $this->assertSame($release['revision'], $inspection->statedRevision);

        $provenance = $integrity->inspect($this->encode($this->export(true)));
        $this->assertTrue($provenance->passed);
        $this->assertFalse($provenance->publicationEligible);
        $this->assertNotInstanceOf(ReleaseTag::class, $provenance->tag);

        $tampered = $integrity->inspect($this->encode(self::with($release, ['revision'], 'abc')));
        $this->assertSame(['Invalid provenance identity.', 'Invalid release identity.'], $tampered->issues);
        $this->assertNotInstanceOf(ReleaseTag::class, $tampered->tag);
        $this->assertNotInstanceOf(GitRevision::class, $tampered->revision);
        $this->assertSame('abc', KnowledgeInspectionRecord::fields($tampered)['revision']);

        $tampered = $integrity->inspect($this->encode($this->reseal(self::with($release, ['sections', 'release', 'tag'], 'not a tag'))));
        $this->assertSame(['Invalid release identity.'], $tampered->issues);
        $this->assertFalse($tampered->publicationEligible);

        $tampered = $integrity->inspect($this->encode($this->reseal(self::with($release, ['sections', 'provenance', 'checked'], 0))));
        $this->assertSame(['Invalid provenance identity.'], $tampered->issues);

        $tampered = $integrity->inspect($this->encode($this->reseal(self::without($release, ['sections', 'provenance']))));
        $this->assertSame(['Invalid provenance identity.'], $tampered->issues);
    }

    #[Test]
    public function admitsTheFirstSoundExportOfEachPackage(): void
    {
        $sound = $this->export();
        $bytes = $this->encode($sound);
        $unsound = $this->encode(self::with($sound, ['sourceCount'], 0));
        $other = $this->encode($this->reseal(self::with($sound, ['sections', 'inventory', 'package', 'name'], 'example/other')));
        $integrity = new DocumentationKnowledgeIntegrity();
        $issues = [];

        $admitted = $integrity->admit([$bytes, '{', $unsound, $bytes, $other], false, $issues);
        $inspection = $integrity->inspect($bytes);

        $this->assertSame(['Artifact 2: not admitted.', 'Invalid JSON.', 'Artifact 3: not admitted.', 'Inventory envelope mismatch.', 'Duplicate component: example/library'], $issues);
        $this->assertSame(['example/library', 'example/other'], array_keys($admitted));
        $export = $admitted['example/library'];
        $this->assertSame('example/library', $export->package->name);
        $this->assertSame($bytes, $export->bytes);
        $this->assertSame(hash('sha256', $bytes), $export->sha256->digits);
        $this->assertNotInstanceOf(GitRevision::class, $export->revision);
        $this->assertNotInstanceOf(ReleaseTag::class, $export->tag);
        $this->assertSame(
            array_map(fn(string $path): string => (string) hash_file('sha256', $this->root . '/' . $path), array_combine($paths = ['LICENSE', 'README.md', 'composer.json', 'src/First.php', 'src/Second.php', 'src/Service.php'], $paths)),
            array_map(static fn(Sha256 $sha256): string => $sha256->digits, $export->sources),
        );
        $this->assertSame(array_map(SymbolIdentityRecord::fields(...), $inspection->symbols), array_map(SymbolIdentityRecord::fields(...), $export->symbols));
        $this->assertSame(array_map(ReferenceRecord::fields(...), $inspection->references), array_map(ReferenceRecord::fields(...), $export->references));

        $issues = [];
        $this->assertSame([], $integrity->admit([$bytes], true, $issues));
        $this->assertSame(['Artifact 1: not admitted.'], $issues);
    }

    #[Test]
    public function admitsAReleaseWithItsRevisionAndTag(): void
    {
        $this->commit('v1.0.0');
        $release = $this->export(true, 'v1.0.0');
        $issues = [];

        $admitted = new DocumentationKnowledgeIntegrity()->admit([$this->encode($release)], true, $issues);

        $this->assertSame([], $issues);
        $this->assertSame('v1.0.0', $admitted['example/library']->tag?->name);
        $this->assertSame($release['revision'], $admitted['example/library']->revision?->digits);
    }

    /** @return array<string, mixed> */
    private function document(string $bytes): array
    {
        return KnowledgeInspectionRecord::fields(new DocumentationKnowledgeIntegrity()->inspect($bytes));
    }
}
