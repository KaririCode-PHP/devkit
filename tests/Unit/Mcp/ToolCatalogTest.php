<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Mcp;

use KaririCode\Devkit\Exception\InvalidMcpToolCallException;
use KaririCode\Devkit\Mcp\ToolCatalog;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use stdClass;

#[CoversClass(ToolCatalog::class)]
#[CoversClass(InvalidMcpToolCallException::class)]
final class ToolCatalogTest extends TestCase
{
    /** Commands that change the project, run an arbitrary program, manage containers or attack an application. */
    private const array NEVER_EXPOSED = ['init', 'migrate', 'format', 'run', 'exec', 'shell', 'up', 'down', 'clean', 'rector-apply', 'security:dast', 'security:image', 'evidence', 'coverage:evidence', 'sbom'];

    #[Test]
    public function describesEveryToolAsTheSpecificationAsks(): void
    {
        $tools = new ToolCatalog()->tools();

        $this->assertCount(17, $tools);
        foreach ($tools as $tool) {
            $this->assertMatchesRegularExpression('/\A[A-Za-z0-9_.-]{1,128}\z/', $tool['name']);
            $this->assertIsString($tool['title']);
            $this->assertIsString($tool['description']);
            $this->assertSame('object', $tool['inputSchema']['type']);
            $this->assertFalse($tool['inputSchema']['additionalProperties']);
            $this->assertInstanceOf(stdClass::class, $tool['inputSchema']['properties']);
            $this->assertSame(ToolCatalog::outputSchema(), $tool['outputSchema']);
            $this->assertSame(['title', 'readOnlyHint', 'destructiveHint', 'idempotentHint', 'openWorldHint'], array_keys($tool['annotations']));
            $this->assertFalse($tool['annotations']['destructiveHint'], $tool['name']);
        }
        $this->assertSame(array_values(array_unique(array_column($tools, 'name'))), array_column($tools, 'name'));
    }

    #[Group('fail-closed')]
    #[Test]
    public function exposesNoCommandThatChangesTheProjectOrRunsAnArbitraryProgram(): void
    {
        $catalog = new ToolCatalog();

        foreach ($catalog->tools() as $tool) {
            $command = $catalog->command($tool['name'], []);
            $this->assertNotContains($command[0], self::NEVER_EXPOSED, $tool['name']);
            $this->assertNotContains('--fix', $command, $tool['name']);
        }
        $this->assertSame(['cs:fix', '--check', '--json'], $catalog->command('cs_check', []));
        $this->assertSame(['rector', '--json'], $catalog->command('rector_preview', []));
    }

    #[Test]
    public function turnsTheArgumentsOfACallIntoOptions(): void
    {
        $catalog = new ToolCatalog();

        $this->assertSame(['test', '--json', '--filter=testExample', '--suite=Unit'], $catalog->command('test', ['filter' => 'testExample', 'suite' => 'Unit']));
        $this->assertSame(['assure', '--plan', '--profile=fast'], $catalog->command('assure_plan', ['profile' => 'fast']));
        $this->assertSame(['perf:audit', '--json'], $catalog->command('perf_audit', []));
        $this->assertSame(['--help', '--json'], $catalog->command('commands', []));
        $this->assertTrue($catalog->printsJson('quality'));
        $this->assertTrue($catalog->printsJson('perf_audit'));
        $this->assertFalse($catalog->printsJson('assure'));
        $this->assertFalse($catalog->has('format'));
    }

    /** @param array<string, mixed> $arguments */
    #[Group('fail-closed')]
    #[Test]
    #[DataProvider('refusedArguments')]
    public function refusesAnArgumentItDoesNotAccept(string $tool, array $arguments, string $message): void
    {
        $this->expectException(InvalidMcpToolCallException::class);
        $this->expectExceptionCode(19442);
        $this->expectExceptionMessage($message);

        new ToolCatalog()->command($tool, $arguments);
    }

    /** @return iterable<string, array{string, array<string, mixed>, string}> */
    public static function refusedArguments(): iterable
    {
        yield 'unknown argument' => ['quality', ['filter' => 'x'], 'The tool quality accepts no argument "filter".'];
        yield 'suite with a space' => ['test', ['suite' => 'Unit tests'], 'The argument "suite" must be 1 to 64 letters, digits, dots, underscores or hyphens.'];
        yield 'filter that is not a string' => ['test', ['filter' => 42], 'The argument "filter" must be a string of 1 to 256 characters without control characters.'];
        yield 'filter with a newline' => ['test', ['filter' => "a\nb"], 'The argument "filter" must be a string'];
        yield 'empty filter' => ['test', ['filter' => ''], 'The argument "filter" must be a string'];
        yield 'unknown profile' => ['assure', ['profile' => 'strict'], 'The argument "profile" must be fast or standard.'];
        yield 'argument of the performance audit' => ['perf_audit', ['tier' => 'all'], 'The tool perf_audit accepts no argument "tier".'];
        yield 'nonidentifier argument' => ['quality', ['key with control-space syntax' => 'x'], 'The tool quality accepts no argument "(invalid name)".'];
        yield 'nonidentifier tool' => ['invalid name', [], 'Unknown tool: (invalid name)'];
        yield 'unknown tool' => ['format', [], 'Unknown tool: format'];
    }
}
