<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Mcp;

use KaririCode\Devkit\Mcp\McpProtocol;
use KaririCode\Devkit\Mcp\McpServer;
use KaririCode\Devkit\Mcp\ToolCatalog;
use KaririCode\Devkit\ValueObject\ToolResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(McpServer::class)]
final class McpServerTest extends TestCase
{
    #[Test]
    public function answersEachRequestOnItsOwnLineAndNothingElse(): void
    {
        $output = $this->serve(
            "{\"jsonrpc\":\"2.0\",\"id\":1,\"method\":\"ping\"}\n"
            . "\n"
            . "{\"jsonrpc\":\"2.0\",\"method\":\"notifications/initialized\"}\n"
            . "{\"jsonrpc\":\"2.0\",\"id\":2,\"method\":\"ping\"}",
        );

        $this->assertSame("{\"jsonrpc\":\"2.0\",\"id\":1,\"result\":{}}\n{\"jsonrpc\":\"2.0\",\"id\":2,\"result\":{}}\n", $output);
    }

    #[Test]
    public function refusesALineLongerThanTheLimitAndGoesOn(): void
    {
        $output = $this->serve('{"padding":"' . str_repeat('x', 1_048_600) . "\"}\n{\"jsonrpc\":\"2.0\",\"id\":3,\"method\":\"ping\"}\n");

        $lines = explode("\n", rtrim($output, "\n"));
        $this->assertCount(2, $lines);
        $this->assertStringContainsString('"code":-32600', $lines[0]);
        $this->assertSame('{"jsonrpc":"2.0","id":3,"result":{}}', $lines[1]);
    }

    private function serve(string $input): string
    {
        $in = fopen('php://memory', 'w+');
        $out = fopen('php://memory', 'w+');
        $this->assertIsResource($in);
        $this->assertIsResource($out);
        fwrite($in, $input);
        rewind($in);

        $protocol = new McpProtocol(new ToolCatalog(), static fn (array $command): ToolResult => new ToolResult('kcode', 0, '', '', 0.0), '1.0.0', '');
        $this->assertSame(0, new McpServer($protocol, $in, $out)->serve());

        rewind($out);

        return (string) stream_get_contents($out);
    }
}
