<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Integration;

use KaririCode\Devkit\Command\DocumentationExamplesRunCommand;
use KaririCode\Devkit\Core\DocumentationExampleCollection;
use KaririCode\Devkit\Core\DocumentationExampleRun;
use KaririCode\Devkit\Tests\Integration\Support\KcodeTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(DocumentationExamplesRunCommand::class)]
#[CoversClass(DocumentationExampleRun::class)]
#[CoversClass(DocumentationExampleCollection::class)]
final class DocumentationExamplesRunTest extends KcodeTestCase
{
    private const string FENCE = '```';

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        mkdir($this->projectRoot . '/vendor');
        file_put_contents($this->projectRoot . '/vendor/autoload.php', <<<'PHP'
            <?php
            spl_autoload_register(static function (string $class): void {
                $file = __DIR__ . '/../src/' . str_replace(['KaririCode\\Demo\\', '\\'], ['', '/'], $class) . '.php';
                if (is_file($file)) {
                    require $file;
                }
            });
            PHP);
        file_put_contents($this->projectRoot . '/src/Greeter.php', <<<'PHP'
            <?php

            declare(strict_types=1);

            namespace KaririCode\Demo;

            /**
             * Greets a person.
             *
             * ```php
             * use KaririCode\Demo\Greeter;
             *
             * assert(new Greeter()->greet('Ana') === 'Hello, Ana!');
             * ```
             */
            final class Greeter
            {
                public function greet(string $name): string
                {
                    return 'Hello, ' . $name . '!';
                }
            }
            PHP);
        file_put_contents($this->projectRoot . '/README.md', implode("\n", [
            '# Demo',
            '',
            self::FENCE . 'php',
            "echo new KaririCode\\Demo\\Greeter()->greet('World');",
            self::FENCE,
            '',
            self::FENCE . 'php',
            '// illustrative',
            '->greet()',
            self::FENCE,
        ]));
    }

    #[Test]
    public function explainsTimedOutAndFailedExamplesInTheHumanReport(): void
    {
        file_put_contents($this->projectRoot . '/README.md', implode("\n", [
            '# Examples',
            self::FENCE . 'php',
            'sleep(5);',
            self::FENCE,
            self::FENCE . 'php',
            'throw new RuntimeException("example failed");',
            self::FENCE,
        ]));
        $report = $this->kcode(['docs:examples:run', '--timeout=1']);
        self::assertSame(1, $report['exitCode'], $report['stderr']);
        self::assertStringContainsString('stopped after 1 s', $report['stdout']);
        self::assertStringContainsString('example failed', $report['stdout']);
    }

    #[Test]
    public function runsTheExamplesAndPrintsOneJsonDocument(): void
    {
        $result = $this->kcode(['docs:examples:run', '--json']);

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $report = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('passed', $report['status']);
        $this->assertSame(['examples' => 3, 'run' => 2, 'skipped' => 1, 'passed' => 2, 'failed' => 0], $report['summary']);
        $this->assertSame([['README.md', 4], ['README.md', 8], ['src/Greeter.php', 11]], array_map(static fn(array $example): array => [$example['path'], $example['line']], $report['examples']));

        mkdir($this->projectRoot . '/docs');
        file_put_contents($this->projectRoot . '/docs/guide.md', implode("\n", ['# Guide', self::FENCE . 'php', "assert(new KaririCode\\Demo\\Greeter()->greet('Ana') === 'Hi');", self::FENCE]));
        $result = $this->kcode(['docs:examples:run', '--json']);

        $this->assertSame(1, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $report = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('failed', $report['status']);
        $failed = array_values(array_filter($report['examples'], static fn(array $example): bool => 'failed' === $example['status']));
        $this->assertSame('docs/guide.md', $failed[0]['path']);
        $this->assertStringContainsString('AssertionError', $failed[0]['output']);
        $this->assertStringContainsString('docs/guide.md:3', $failed[0]['output']);
        $this->assertSame('', $this->dockerCalls());
        $this->assertSame('', $this->composerCalls());
        $this->assertSame([], glob($this->temporaryDirectory() . '/kcode-examples-*/example-*.php') ?: []);
    }

    #[Test]
    public function printsEachExampleForAPerson(): void
    {
        $result = $this->kcode(['docs:examples:run', '--timeout=10']);

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertStringContainsString('Documentation examples', $result['stdout']);
        $this->assertStringContainsString('README.md:4', $result['stdout']);
        $this->assertStringContainsString('README.md:8 (illustrative, not run)', $result['stdout']);
        $this->assertStringContainsString('3 examples: 2 passed, 0 failed, 1 illustrative not run. Result: passed.', $result['stdout']);
    }

    #[Test]
    public function withoutTheAutoloaderTheRunIsIncomplete(): void
    {
        unlink($this->projectRoot . '/vendor/autoload.php');

        $result = $this->kcode(['docs:examples:run']);

        $this->assertSame(2, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertStringContainsString('vendor/autoload.php is missing', $result['stdout']);
        $this->assertStringContainsString('Result: incomplete.', $result['stdout']);
    }

    /** 1 would say that an example failed. */
    #[Test]
    public function endsWithTwoWhenNoExampleRan(): void
    {
        $docker = \dirname($this->projectRoot) . '/bin/docker-that-fails';
        file_put_contents($docker, "#!/bin/sh\nexit 3\n");
        chmod($docker, 0o755);

        $result = $this->kcode(['docs:examples:run', '--docker'], environment: ['KCODE_DOCKER_BINARY' => $docker]);

        $this->assertSame(2, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertStringEndsWith("✗ Toolchain preparation failed (exit 3).\n", $result['stderr']);

        file_put_contents($this->projectRoot . '/composer.json', '{');
        $result = $this->kcode(['docs:examples:run']);

        $this->assertSame([2, ''], [$result['exitCode'], $result['stdout']]);
        $this->assertStringContainsString('is not valid JSON. Fix the file and run again.', $result['stderr']);
    }

    #[Test]
    public function refusesAnUnknownArgumentAndATimeLimitOutOfRange(): void
    {
        foreach (['--timeout=0', '--timeout=301', '--timeout=ten', '--fast'] as $argument) {
            $result = $this->kcode(['docs:examples:run', $argument]);
            $this->assertSame(2, $result['exitCode'], $argument);
            $this->assertStringContainsString('Usage: kcode docs:examples:run [--timeout=<seconds>] [--json]', $result['stderr'], $argument);
        }
    }

    #[Test]
    public function printsItsUsageAndPurpose(): void
    {
        $result = $this->kcode(['docs:examples:run', '--help']);

        $this->assertSame(0, $result['exitCode']);
        $this->assertStringContainsString('Usage: kcode docs:examples:run [--timeout=<seconds>] [--json]', $result['stdout']);
        $this->assertStringContainsString('runs the project code', $result['stdout']);
    }
}
