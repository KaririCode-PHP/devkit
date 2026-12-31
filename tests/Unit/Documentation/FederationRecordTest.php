<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Documentation;

use KaririCode\Devkit\Documentation\AdmittedExport;
use KaririCode\Devkit\Documentation\ComponentCoupling;
use KaririCode\Devkit\Documentation\ComponentDependency;
use KaririCode\Devkit\Documentation\ComponentGraph;
use KaririCode\Devkit\Documentation\ComponentSymbol;
use KaririCode\Devkit\Documentation\DependencyStatus;
use KaririCode\Devkit\Documentation\Federation;
use KaririCode\Devkit\Documentation\FederationRecord;
use KaririCode\Devkit\Documentation\Reference;
use KaririCode\Devkit\Documentation\ReferenceCount;
use KaririCode\Devkit\Documentation\ReferenceCountRecord;
use KaririCode\Devkit\Documentation\ReferenceRecord;
use KaririCode\Devkit\Documentation\ReleaseTag;
use KaririCode\Devkit\Documentation\SymbolIdentity;
use KaririCode\Devkit\Documentation\SymbolIdentityRecord;
use KaririCode\Devkit\ValueObject\GitRevision;
use KaririCode\Devkit\ValueObject\PackageName;
use KaririCode\Devkit\ValueObject\Sha256;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(AdmittedExport::class)]
#[CoversClass(ComponentCoupling::class)]
#[CoversClass(ComponentDependency::class)]
#[CoversClass(ComponentGraph::class)]
#[CoversClass(ComponentSymbol::class)]
#[CoversClass(Federation::class)]
#[CoversClass(FederationRecord::class)]
#[CoversClass(Reference::class)]
#[CoversClass(ReferenceCount::class)]
#[CoversClass(ReferenceCountRecord::class)]
#[CoversClass(ReferenceRecord::class)]
#[CoversClass(SymbolIdentity::class)]
#[CoversClass(SymbolIdentityRecord::class)]
#[CoversClass(PackageName::class)]
#[CoversClass(ReleaseTag::class)]
final class FederationRecordTest extends TestCase
{
    #[Test]
    public function encodesTheDocumentOfTheFederation(): void
    {
        $app = $this->package('example/app');
        $lib = $this->package('example/lib');
        $contract = new ComponentSymbol($lib, new SymbolIdentity('Lib\Contract', 'src/Contract.php', Sha256::from(str_repeat('a', 64)), 7));
        $twin = new ComponentSymbol($app, new SymbolIdentity('App\Contract', 'src/Twin.php', Sha256::from(str_repeat('b', 64)), 3));
        $reference = new Reference('App\Service', 'Lib\Contract', 'implements', DependencyStatus::OutsideInventory, 'src/Service.php', 12);
        $federation = new Federation(
            true,
            [new AdmittedExport($app, '{}', GitRevision::from(str_repeat('c', 40)), ReleaseTag::tryFrom('v1.0.0')), new AdmittedExport($lib, '[]')],
            [$twin, $contract],
            [new ComponentDependency($app, $reference, [$contract]), new ComponentDependency($lib, $reference, [])],
            new ComponentGraph([new ComponentCoupling($app, 0, 1), new ComponentCoupling($lib, 1, 0)], [new ReferenceCount('example/app', 'example/lib', 1)], [['example/app', 'example/lib']]),
            ['Artifact 3: not admitted.'],
        );

        $this->assertSame([
            'schemaVersion' => '1.1',
            'publicationRequired' => true,
            'components' => [
                ['package' => 'example/app', 'revision' => str_repeat('c', 40), 'tag' => 'v1.0.0', 'sha256' => hash('sha256', '{}')],
                ['package' => 'example/lib', 'revision' => null, 'tag' => null, 'sha256' => hash('sha256', '[]')],
            ],
            'symbols' => [
                ['package' => 'example/app', 'name' => 'App\Contract', 'path' => 'src/Twin.php', 'sha256' => str_repeat('b', 64), 'line' => 3],
                ['package' => 'example/lib', 'name' => 'Lib\Contract', 'path' => 'src/Contract.php', 'sha256' => str_repeat('a', 64), 'line' => 7],
            ],
            'dependencies' => [
                [
                    'reference' => ['package' => 'example/app', 'from' => 'App\Service', 'to' => 'Lib\Contract', 'relation' => 'implements', 'status' => 'outside-inventory', 'path' => 'src/Service.php', 'line' => 12],
                    'target' => ['package' => 'example/lib', 'name' => 'Lib\Contract', 'path' => 'src/Contract.php', 'sha256' => str_repeat('a', 64), 'line' => 7],
                    'status' => 'cross-component',
                ],
                [
                    'reference' => ['package' => 'example/lib', 'from' => 'App\Service', 'to' => 'Lib\Contract', 'relation' => 'implements', 'status' => 'outside-inventory', 'path' => 'src/Service.php', 'line' => 12],
                    'target' => null,
                    'status' => 'unresolved',
                ],
            ],
            'componentGraph' => [
                'nodes' => [['package' => 'example/app', 'incoming' => 0, 'outgoing' => 1], ['package' => 'example/lib', 'incoming' => 1, 'outgoing' => 0]],
                'edges' => [['from' => 'example/app', 'to' => 'example/lib', 'references' => 1]],
                'cycles' => [['example/app', 'example/lib']],
            ],
            'passed' => false,
            'issues' => ['Artifact 3: not admitted.'],
        ], FederationRecord::fields($federation));
    }

    #[Test]
    public function aReferenceLeadsToTheOnlyDeclarationOfItsName(): void
    {
        $reference = new Reference('App\Service', 'Lib\Contract', 'implements', DependencyStatus::OutsideInventory, 'src/Service.php', 12);
        $identity = new SymbolIdentity('Lib\Contract', 'src/Contract.php', Sha256::of('contract'), 7);
        $here = new ComponentSymbol($this->package('example/app'), $identity);
        $there = new ComponentSymbol($this->package('example/lib'), $identity);

        foreach ([['unresolved', null, []], ['ambiguous', null, [$here, $there]], ['same-component', $here, [$here]], ['cross-component', $there, [$there]]] as [$status, $target, $owners]) {
            $dependency = new ComponentDependency($this->package('example/app'), $reference, $owners);

            $this->assertSame($status, $dependency->status->value);
            $this->assertSame($target, $dependency->target, $status);
        }
    }

    private function package(string $name): PackageName
    {
        $package = PackageName::tryFrom($name);
        $this->assertInstanceOf(PackageName::class, $package);

        return $package;
    }
}
