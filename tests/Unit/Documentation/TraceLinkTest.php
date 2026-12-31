<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Documentation;

use KaririCode\Devkit\Documentation\Endpoint;
use KaririCode\Devkit\Documentation\SourceRole;
use KaririCode\Devkit\Documentation\SymbolKind;
use KaririCode\Devkit\Documentation\TraceLink;
use KaririCode\Devkit\Documentation\TraceRelation;
use KaririCode\Devkit\ValueObject\Sha256;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(TraceLink::class)]
#[CoversClass(Endpoint::class)]
final class TraceLinkTest extends TestCase
{
    #[Test]
    public function isToldApartByItsRelationAndTheKindAndNameOfBothEndpoints(): void
    {
        $service = new Endpoint('Demo\\Service', 'src/Service.php', 3, Sha256::of('service'), SymbolKind::Class_);
        $specification = new Endpoint('docs/spec/SPEC-001.md', 'docs/spec/SPEC-001.md', null, Sha256::of('specification'), SourceRole::Specification);

        $this->assertSame("symbol:Demo\\Service\0implements\0file:docs/spec/SPEC-001.md", new TraceLink(TraceRelation::Implements, $service, $specification)->key());
        $this->assertSame("file:docs/spec/SPEC-001.md\0specifies\0symbol:Demo\\Service", new TraceLink(TraceRelation::Specifies, $specification, $service)->key());
    }
}
