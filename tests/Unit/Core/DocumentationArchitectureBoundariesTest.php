<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use KaririCode\Devkit\Core\DocumentationArchitectureBoundaries;
use KaririCode\Devkit\Documentation\Boundary;
use KaririCode\Devkit\Documentation\BoundaryReport;
use KaririCode\Devkit\Documentation\BoundaryReportRecord;
use KaririCode\Devkit\Documentation\BoundaryViolation;
use KaririCode\Devkit\Documentation\Dependency;
use KaririCode\Devkit\Documentation\DependencyRecord;
use KaririCode\Devkit\Documentation\DependencyRelation;
use KaririCode\Devkit\Documentation\DependencyStatus;
use KaririCode\Devkit\ValueObject\Refusal;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(DocumentationArchitectureBoundaries::class)]
#[CoversClass(Boundary::class)]
#[CoversClass(BoundaryReport::class)]
#[CoversClass(BoundaryReportRecord::class)]
#[CoversClass(BoundaryViolation::class)]
#[CoversClass(DependencyRecord::class)]
final class DocumentationArchitectureBoundariesTest extends TestCase
{
    #[Test]
    public function readsEachBoundaryAsALowercasePairOfNamespaces(): void
    {
        $this->assertSame(
            [['from' => 'demo\domain', 'to' => 'demo\infrastructure'], ['from' => '_app', 'to' => 'vendor2']],
            array_map(get_object_vars(...), new DocumentationArchitectureBoundaries()->parse(['--forbid=Demo\Domain:Demo\Infrastructure', '--forbid=_App:Vendor2'])),
        );
        $this->assertSame([], new DocumentationArchitectureBoundaries()->parse([]));
    }

    /** @return iterable<string, array{string, string}> */
    public static function invalidArguments(): iterable
    {
        yield 'another option' => ['--strict', 'Expected --forbid=SourceNamespace:TargetNamespace.'];
        yield 'a bare pair' => ['Demo\Domain:Demo\Infrastructure', 'Expected --forbid=SourceNamespace:TargetNamespace.'];
        yield 'no target' => ['--forbid=Demo\Domain', 'Invalid namespace boundary.'];
        yield 'three namespaces' => ['--forbid=Demo:Web:Domain', 'Invalid namespace boundary.'];
        yield 'an empty segment' => ['--forbid=Demo\\\Domain:Web', 'Invalid namespace boundary.'];
        yield 'a segment that starts with a digit' => ['--forbid=Demo:2Web', 'Invalid namespace boundary.'];
    }

    #[Test]
    #[DataProvider('invalidArguments')]
    public function refusesAnArgumentThatIsNoBoundary(string $argument, string $message): void
    {
        $refusal = new DocumentationArchitectureBoundaries()->parse(['--forbid=Demo:Web', $argument]);

        $this->assertInstanceOf(Refusal::class, $refusal);
        $this->assertSame($message, $refusal->reason);
    }

    #[Test]
    public function reportsTheInternalEdgesFromOneNamespaceIntoTheOther(): void
    {
        $boundaries = new DocumentationArchitectureBoundaries();
        $rules = $boundaries->parse(['--forbid=Demo\Domain:Demo\Infrastructure']);
        $this->assertIsArray($rules);
        $edge = static fn(string $from, string $to, DependencyStatus $status = DependencyStatus::Internal): Dependency => new Dependency($from, $to, DependencyRelation::PropertyType, 'src/Domain/Order.php', 7, 'database', $status);

        $report = $boundaries->check([
            $edge('Demo\Domain\Order', 'DEMO\Infrastructure\Database'),
            $edge('Demo\Domain\Order', 'Demo\Infrastructure\Database', DependencyStatus::OutsideInventory),
            $edge('Demo\Infrastructure\Database', 'Demo\Domain\Order'),
            // A namespace that only begins with the same letters is another namespace.
            $edge('Demo\DomainEvents\Placed', 'Demo\Infrastructure\Database'),
            $edge('Demo\Domain\Order', 'Demo\InfrastructureTools\Clock'),
        ], $rules);

        $rule = ['from' => 'demo\domain', 'to' => 'demo\infrastructure'];
        $this->assertSame([
            'rules' => [$rule],
            'violations' => [[
                'rule' => $rule,
                'edge' => ['from' => 'Demo\Domain\Order', 'to' => 'DEMO\Infrastructure\Database', 'relation' => 'property-type', 'path' => 'src/Domain/Order.php', 'line' => 7, 'member' => 'database', 'status' => 'internal'],
            ]],
        ], BoundaryReportRecord::fields($report));
    }
}
