<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use KaririCode\Devkit\Core\DocumentationExampleCollection;
use KaririCode\Devkit\Core\DocumentationExampleRun;
use KaririCode\Devkit\Core\DocumentationInventory;
use KaririCode\Devkit\Core\MarkdownFences;
use KaririCode\Devkit\Core\ProcessExecutor;
use KaririCode\Devkit\Documentation\ExampleOutcome;
use KaririCode\Devkit\Documentation\ExampleProgram;
use KaririCode\Devkit\Documentation\ExampleRunRecord;
use KaririCode\Devkit\Documentation\ExampleRunReport;
use KaririCode\Devkit\Documentation\ExampleRunStatus;
use KaririCode\Devkit\Documentation\ExampleStatus;
use KaririCode\Devkit\ValueObject\ToolResult;

use const PHP_BINARY;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(DocumentationExampleRun::class)]
#[CoversClass(ExampleOutcome::class)]
#[CoversClass(ExampleProgram::class)]
#[CoversClass(ExampleRunReport::class)]
#[CoversClass(ExampleRunStatus::class)]
#[CoversClass(ExampleRunRecord::class)]
#[UsesClass(DocumentationExampleCollection::class)]
#[UsesClass(DocumentationInventory::class)]
#[UsesClass(MarkdownFences::class)]
#[UsesClass(ProcessExecutor::class)]
#[UsesClass(ToolResult::class)]
final class DocumentationExampleRunTest extends DocumentationProjectTestCase
{
    private const string FENCE = '```';

    private string $work;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->work = $this->root . '/.work';
        mkdir($this->work, 0o700);
        $this->write('vendor/autoload.php', "<?php\nfunction library(): string { return 'library'; }\n");
        $this->write(DocumentationExampleRun::PRELUDE, "<?php\nfunction fixture(): string { return 'fixture'; }\n");
    }

    #[Test]
    public function runsEachExampleAfterTheAutoloaderAndThePreludeWithAssertionsAndStrictTypes(): void
    {
        $this->readme(
            "assert(library() === 'library');\nassert(fixture() === 'fixture');",
            "<?php\n\nnamespace App;\n\nassert(\\library() === 'library');",
            "// illustrative: the next line does not parse\ncatch (\\Throwable) {}",
            "function half(int \$value): int { return intdiv(\$value, 2); }\n\$caught = false;\ntry {\n    half('4');\n} catch (\\TypeError) {\n    \$caught = true;\n}\nassert(\$caught);",
        );

        $report = $this->runExamples();

        $this->assertSame(ExampleRunStatus::Passed, $report->status, json_encode(ExampleRunRecord::fields($report), JSON_THROW_ON_ERROR));
        $this->assertSame(['examples' => 4, 'run' => 3, 'skipped' => 1, 'passed' => 3, 'failed' => 0], ExampleRunRecord::fields($report)['summary']);
        $this->assertSame(
            [[4, ExampleStatus::Passed], [9, ExampleStatus::Passed], [17, ExampleStatus::Skipped], [22, ExampleStatus::Passed]],
            array_map(static fn(ExampleOutcome $outcome): array => [$outcome->example->line, $outcome->status], $report->outcomes),
        );
        $this->assertNull($report->outcomes[2]->exitCode);
        $this->assertSame('', $report->message);
        $this->assertSame(30, $report->timeoutSeconds);
    }

    #[Test]
    public function aFailedAssertionOrAWarningFailsTheExampleAndPointsAtItsLine(): void
    {
        $this->readme("\$greeting = 'Hi';\nassert(\$greeting === 'Hello');", "echo \$undefined;");
        $this->write('src/Docs.php', "<?php\n/**\n * " . self::FENCE . "php\n * throw new \\LogicException('from a docblock');\n * " . self::FENCE . "\n */\nfinal class Docs {}\n");

        $report = $this->runExamples();

        $this->assertSame(ExampleRunStatus::Failed, $report->status);
        $this->assertSame(['examples' => 3, 'run' => 3, 'skipped' => 0, 'passed' => 0, 'failed' => 3], ExampleRunRecord::fields($report)['summary']);
        [$assertion, $warning, $docblock] = $report->outcomes;
        $this->assertSame(ExampleStatus::Failed, $assertion->status);
        $this->assertSame(255, $assertion->exitCode);
        $this->assertStringContainsString("assert(\$greeting === 'Hello') in README.md:5", $assertion->output);
        $this->assertStringContainsString('README.md(5)', $assertion->output);
        $this->assertStringNotContainsString($this->work, $assertion->output);
        $this->assertStringContainsString('Undefined variable $undefined in README.md:9', $warning->output);
        $this->assertStringContainsString('kcode-bootstrap.php', $warning->output);
        $this->assertStringContainsString('from a docblock in src/Docs.php:4', $docblock->output);
    }

    #[Test]
    public function anExampleThatRunsPastItsTimeLimitIsStopped(): void
    {
        $this->readme("echo 'started';\nsleep(10);");

        $report = new DocumentationExampleRun(new ProcessExecutor($this->root), PHP_BINARY, 1)->run($this->root, $this->work);

        $this->assertSame(ExampleRunStatus::Failed, $report->status);
        $this->assertSame(ExampleStatus::Timeout, $report->outcomes[0]->status);
        $this->assertSame(124, $report->outcomes[0]->exitCode);
        $this->assertLessThan(5.0, $report->outcomes[0]->elapsedSeconds);
        $this->assertSame(1, $report->timeoutSeconds);
    }

    #[Test]
    public function aLongOutputKeepsItsEnd(): void
    {
        $this->readme("echo str_repeat('x', 10000);\nexit(3);");

        $output = $this->runExamples()->outcomes[0]->output;

        $this->assertSame(4001, mb_strlen($output));
        $this->assertStringStartsWith('…', $output);
    }

    #[Test]
    public function withoutTheAutoloaderOrAWritableDirectoryTheRunIsIncomplete(): void
    {
        $this->readme('echo 1;');
        $missing = $this->runExamples(directory: $this->root . '/missing');
        $this->assertSame(ExampleRunStatus::Incomplete, $missing->status);
        $this->assertSame([], $missing->outcomes);
        $this->assertStringStartsWith('Cannot write the examples to ', $missing->message);

        unlink($this->root . '/vendor/autoload.php');
        $report = $this->runExamples();
        $this->assertSame(ExampleRunStatus::Incomplete, $report->status);
        $this->assertStringContainsString('vendor/autoload.php is missing', $report->message);
        $this->assertSame(['examples' => 0, 'run' => 0, 'skipped' => 0, 'passed' => 0, 'failed' => 0], ExampleRunRecord::fields($report)['summary']);
    }

    #[Test]
    public function anExampleThatCannotBeWrittenMakesTheRunIncomplete(): void
    {
        $this->readme('echo 1;', 'echo 2;');
        mkdir($this->work . '/example-2.php');

        $report = $this->runExamples();

        $this->assertSame(ExampleRunStatus::Incomplete, $report->status);
        $this->assertSame([], $report->outcomes);
        $this->assertSame('Cannot write the examples to ' . $this->work . '.', $report->message);
    }

    #[Test]
    public function aPhpThatCannotStartMakesTheRunIncomplete(): void
    {
        $this->readme('echo 1;');

        $report = $this->runExamples(php: '/nonexistent/php');

        $this->assertSame(ExampleRunStatus::Incomplete, $report->status);
        $this->assertSame(ExampleStatus::Incomplete, $report->outcomes[0]->status);
        $this->assertSame(127, $report->outcomes[0]->exitCode);
    }

    private function readme(string ...$examples): void
    {
        $lines = ['# Example', ''];
        foreach ($examples as $code) {
            $lines = [...$lines, self::FENCE . 'php', $code, self::FENCE, ''];
        }
        $this->write('README.md', implode("\n", $lines));
    }

    private function runExamples(string $php = PHP_BINARY, ?string $directory = null): ExampleRunReport
    {
        return new DocumentationExampleRun(new ProcessExecutor($this->root), $php)->run($this->root, $directory ?? $this->work);
    }
}
