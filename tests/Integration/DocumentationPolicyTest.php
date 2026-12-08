<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Integration;

use KaririCode\Devkit\Command\DocumentationPolicyCommand;
use KaririCode\Devkit\Core\DocumentationReferences;
use KaririCode\Devkit\Tests\Integration\Support\KcodeTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(DocumentationPolicyCommand::class)]
#[CoversClass(DocumentationReferences::class)]
final class DocumentationPolicyTest extends KcodeTestCase
{
    #[Test]
    public function checksSimpleAnchorsAndAggregatesIndependentGates(): void
    {
        mkdir($this->projectRoot . '/docs', 0o700);
        file_put_contents($this->projectRoot . '/LICENSE', 'Example license');
        file_put_contents($this->projectRoot . '/README.md', "# Demo\n[Local](#demo)\n[Second](docs/guide.md#topic-1)\n[Broken](docs/guide.md#missing)\n");
        file_put_contents($this->projectRoot . '/docs/guide.md', "# Guide\n## Topic\n## Topic\n~~~php\n<?php echo 1;\n~~~\n");
        file_put_contents($this->projectRoot . '/src/Service.php', '<?php /** Service. */ class Service {}');
        $result = $this->kcode(['docs:references']);
        $this->assertSame(1, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $report = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(3, $report['checked']);
        $this->assertCount(1, $report['issues']);
        $this->assertStringContainsString('#missing', $report['issues'][0]);

        $result = $this->kcode(['docs:quality', '--min=100', '--require-complete']);
        $this->assertSame(1, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $report = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(['references'], $report['failed']);
        $this->assertFalse($report['passed']);
        file_put_contents($this->projectRoot . '/README.md', "# Demo\n[Local](#demo)\n");
        $result = $this->kcode(['docs:quality', '--min=100', '--require-complete']);
        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertTrue(json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR)['passed']);
        $this->assertSame(1, $this->kcode(['docs:quality', '--min=80', '--min=90'])['exitCode']);
    }
}
