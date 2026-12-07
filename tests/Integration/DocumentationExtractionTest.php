<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Integration;

use KaririCode\Devkit\Command\DocumentationExtractCommand;
use KaririCode\Devkit\Core\DocumentationExamples;
use KaririCode\Devkit\Core\DocumentationInventory;
use KaririCode\Devkit\Core\DocumentationSymbols;
use KaririCode\Devkit\Tests\Integration\Support\KcodeTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(DocumentationExtractCommand::class)]
#[CoversClass(DocumentationExamples::class)]
#[CoversClass(DocumentationInventory::class)]
#[CoversClass(DocumentationSymbols::class)]
final class DocumentationExtractionTest extends KcodeTestCase
{
    #[Test]
    public function extractsNamedTypesWithoutLoadingCode(): void
    {
        file_put_contents(
            $this->projectRoot . '/src/Types.php',
            '<?php namespace Demo; interface Contract {} final class Service implements Contract {} enum State {case Ready;} trait Shared {} $x = new class {}; $y = Service::class; throw new \RuntimeException("never run");',
        );

        $result = $this->kcode(['docs:extract']);
        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $report = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(['Demo\\Contract', 'Demo\\Service', 'Demo\\State', 'Demo\\Shared'], array_column($report['symbols'], 'name'));
        $this->assertSame(['interface', 'class', 'enum', 'trait'], array_column($report['symbols'], 'kind'));
    }

    #[Test]
    public function inventoriesExamplesWithoutExecutingThem(): void
    {
        mkdir($this->projectRoot . '/examples', 0o700);
        $fence = str_repeat(\chr(96), 3);
        file_put_contents($this->projectRoot . '/README.md', "# Demo\n{$fence}php\n<?php echo 'ok';\n{$fence}\n~~~php\nreturn 1;\n~~~\n{$fence}php\n<?php echo ;\n{$fence}\n");
        file_put_contents($this->projectRoot . '/examples/demo.php', '<?php throw new \RuntimeException("never run");');

        $result = $this->kcode(['docs:examples']);
        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $report = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(['parsed', 'fragment', 'invalid', 'parsed'], array_column($report['examples'], 'syntax'));
        $this->assertSame(3, $report['examples'][0]['startLine']);
        $this->assertSame(3, $report['examples'][0]['endLine']);
        $this->assertSame($result['stdout'], $this->kcode(['docs:examples'])['stdout']);
    }
}
