<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use InvalidArgumentException;
use KaririCode\Devkit\Core\DocumentationArchitectureBoundaries;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(DocumentationArchitectureBoundaries::class)]
final class DocumentationArchitectureBoundariesTest extends TestCase
{
    #[Test]
    public function readsEachBoundaryAsALowercasePairOfNamespaces(): void
    {
        $this->assertSame(
            [['from' => 'demo\domain', 'to' => 'demo\infrastructure'], ['from' => '_app', 'to' => 'vendor2']],
            new DocumentationArchitectureBoundaries()->parse(['--forbid=Demo\Domain:Demo\Infrastructure', '--forbid=_App:Vendor2']),
        );
        $this->assertSame([], new DocumentationArchitectureBoundaries()->parse([]));
    }

    /** @return iterable<string, array{string, string}> */
    public static function invalidArguments(): iterable
    {
        yield 'another option' => ['--strict', 'Expected --forbid=SourceNamespace:TargetNamespace.'];
        yield 'a bare pair' => ['Demo\Domain:Demo\Infrastructure', 'Expected --forbid=SourceNamespace:TargetNamespace.'];
        yield 'no target' => ['--forbid=Demo\Domain', 'Invalid namespace boundary: --forbid=Demo\Domain'];
        yield 'three namespaces' => ['--forbid=Demo:Web:Domain', 'Invalid namespace boundary: --forbid=Demo:Web:Domain'];
        yield 'an empty segment' => ['--forbid=Demo\\\Domain:Web', 'Invalid namespace boundary: --forbid=Demo\\\Domain:Web'];
        yield 'a segment that starts with a digit' => ['--forbid=Demo:2Web', 'Invalid namespace boundary: --forbid=Demo:2Web'];
    }

    #[Test]
    #[DataProvider('invalidArguments')]
    public function refusesAnArgumentThatIsNoBoundary(string $argument, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        new DocumentationArchitectureBoundaries()->parse(['--forbid=Demo:Web', $argument]);
    }

    #[Test]
    public function reportsTheInternalEdgesFromOneNamespaceIntoTheOther(): void
    {
        $boundaries = new DocumentationArchitectureBoundaries();
        $rules = $boundaries->parse(['--forbid=Demo\Domain:Demo\Infrastructure']);
        $edge = static fn (string $from, string $to, string $status = 'internal'): array => [
            'from' => $from, 'to' => $to, 'relation' => 'uses', 'path' => 'src/Domain/Order.php', 'line' => 7, 'member' => null, 'status' => $status,
        ];
        $violating = $edge('Demo\Domain\Order', 'DEMO\Infrastructure\Database');

        $this->assertSame([['rule' => $rules[0], 'edge' => $violating]], $boundaries->check([
            $violating,
            $edge('Demo\Domain\Order', 'Demo\Infrastructure\Database', 'external'),
            $edge('Demo\Infrastructure\Database', 'Demo\Domain\Order'),
            // A namespace that only begins with the same letters is another namespace.
            $edge('Demo\DomainEvents\Placed', 'Demo\Infrastructure\Database'),
            $edge('Demo\Domain\Order', 'Demo\InfrastructureTools\Clock'),
        ], $rules));
    }
}
