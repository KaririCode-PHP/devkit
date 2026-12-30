<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Mcp;

use KaririCode\Devkit\Exception\InvalidMcpToolCallException;
use KaririCode\Devkit\Mcp\CallRecord;
use KaririCode\Devkit\Mcp\Tool;
use KaririCode\Devkit\Mcp\ToolArgument;
use KaririCode\Devkit\Mcp\ToolCatalog;
use KaririCode\Devkit\Mcp\ToolEffect;
use KaririCode\Devkit\Mcp\ToolRecord;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use stdClass;

#[CoversClass(ToolCatalog::class)]
#[CoversClass(InvalidMcpToolCallException::class)]
#[CoversClass(Tool::class)]
#[CoversClass(ToolArgument::class)]
#[CoversClass(ToolEffect::class)]
#[CoversClass(ToolRecord::class)]
#[CoversClass(CallRecord::class)]
final class ToolCatalogTest extends TestCase
{
    /** Commands that change the project, run an arbitrary program, manage containers or attack an application. */
    private const array NEVER_EXPOSED = ['init', 'migrate', 'format', 'run', 'exec', 'shell', 'up', 'down', 'clean', 'rector-apply', 'security:dast', 'security:image', 'evidence', 'coverage:evidence', 'sbom'];

    #[Test]
    public function describesEveryToolAsTheSpecificationAsks(): void
    {
        $tools = array_map(ToolRecord::fields(...), new ToolCatalog()->tools());

        $this->assertCount(17, $tools);
        foreach ($tools as $tool) {
            $this->assertMatchesRegularExpression('/\A[A-Za-z0-9_.-]{1,128}\z/', $tool['name']);
            $this->assertIsString($tool['title']);
            $this->assertIsString($tool['description']);
            $this->assertSame('object', $tool['inputSchema']['type']);
            $this->assertFalse($tool['inputSchema']['additionalProperties']);
            $this->assertInstanceOf(stdClass::class, $tool['inputSchema']['properties']);
            $this->assertSame(CallRecord::schema(), $tool['outputSchema']);
            $this->assertSame(['title', 'readOnlyHint', 'destructiveHint', 'idempotentHint', 'openWorldHint'], array_keys($tool['annotations']));
            $this->assertFalse($tool['annotations']['destructiveHint'], $tool['name']);
        }
        $this->assertSame(array_values(array_unique(array_column($tools, 'name'))), array_column($tools, 'name'));
    }

    #[Test]
    #[DataProvider('effects')]
    public function saysWhatACallDoesOutsideItsAnswer(string $tool, bool $isReadOnly, bool $isOnline): void
    {
        $tool = new ToolCatalog()->tool($tool);

        $this->assertSame([
            'title' => $tool->title,
            'readOnlyHint' => $isReadOnly,
            'destructiveHint' => false,
            'idempotentHint' => true,
            'openWorldHint' => $isOnline,
        ], ToolRecord::fields($tool)['annotations']);
    }

    /** @return iterable<string, array{string, bool, bool}> */
    public static function effects(): iterable
    {
        yield 'reads the project' => ['analyse', true, false];
        yield 'reads the project and the advisories' => ['dependency_audit', true, true];
        yield 'runs the tests' => ['quality', false, false];
        yield 'runs the tests and reads the advisories' => ['assure', false, true];
    }

    #[Test]
    public function describesTheArgumentsOfEachTool(): void
    {
        $catalog = new ToolCatalog();
        $properties = static fn(string $tool): string => json_encode(ToolRecord::fields($catalog->tool($tool))['inputSchema'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

        $this->assertSame('{"type":"object","properties":{},"additionalProperties":false}', $properties('quality'));
        $this->assertSame(
            '{"type":"object","properties":{'
            . '"filter":{"type":"string","minLength":1,"maxLength":256,"description":"Run only the tests whose name matches this PHPUnit filter"},'
            . '"suite":{"type":"string","pattern":"^[A-Za-z0-9_.-]{1,64}$","description":"Run only this PHPUnit test suite"}'
            . '},"additionalProperties":false}',
            $properties('test'),
        );
        $this->assertSame(
            '{"type":"object","properties":{"profile":{"type":"string","enum":["fast","standard"],"description":"The assurance profile; the project default when absent"}},"additionalProperties":false}',
            $properties('assure'),
        );
    }

    #[Group('fail-closed')]
    #[Test]
    public function exposesNoCommandThatChangesTheProjectOrRunsAnArbitraryProgram(): void
    {
        $catalog = new ToolCatalog();

        foreach ($catalog->tools() as $tool) {
            $command = $tool->commandLine([]);
            $this->assertNotContains($command[0], self::NEVER_EXPOSED, $tool->name);
            $this->assertNotContains('--fix', $command, $tool->name);
        }
        $this->assertSame(['cs:fix', '--check', '--json'], $catalog->tool('cs_check')->commandLine([]));
        $this->assertSame(['rector', '--json'], $catalog->tool('rector_preview')->commandLine([]));
    }

    #[Test]
    public function turnsTheArgumentsOfACallIntoOptions(): void
    {
        $catalog = new ToolCatalog();

        $this->assertSame(['test', '--json', '--filter=testExample', '--suite=Unit'], $catalog->tool('test')->commandLine(['filter' => 'testExample', 'suite' => 'Unit']));
        $this->assertSame(['assure', '--plan', '--profile=fast'], $catalog->tool('assure_plan')->commandLine(['profile' => 'fast']));
        $this->assertSame(['perf:audit', '--json'], $catalog->tool('perf_audit')->commandLine([]));
        $this->assertSame(['--help', '--json'], $catalog->tool('commands')->commandLine([]));
        $this->assertTrue($catalog->tool('quality')->printsJson);
        $this->assertTrue($catalog->tool('perf_audit')->printsJson);
        $this->assertFalse($catalog->tool('assure')->printsJson);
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

        new ToolCatalog()->tool($tool)->commandLine($arguments);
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
