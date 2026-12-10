<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Mcp;

use const JSON_THROW_ON_ERROR;

use KaririCode\Devkit\Mcp\McpProtocol;
use KaririCode\Devkit\Mcp\ToolCatalog;
use KaririCode\Devkit\ValueObject\ToolResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(McpProtocol::class)]
final class McpProtocolTest extends TestCase
{
    private const array STATELESS = ['io.modelcontextprotocol/protocolVersion' => '2026-07-28', 'io.modelcontextprotocol/clientCapabilities' => []];

    /** @var list<list<string>> */
    private array $commands = [];

    private ToolResult $next;

    protected function setUp(): void
    {
        $this->next = new ToolResult('kcode', 0, '', '', 0.1);
    }

    #[Test]
    public function negotiatesTheHandshakeOfAStatefulClient(): void
    {
        $protocol = $this->protocol();

        $result = $this->send($protocol, 'initialize', ['protocolVersion' => '2025-06-18', 'capabilities' => [], 'clientInfo' => ['name' => 'client', 'version' => '1']])['result'];

        $this->assertSame('2025-06-18', $result['protocolVersion']);
        $this->assertSame(['tools' => ['listChanged' => false]], $result['capabilities']);
        $this->assertSame(['name' => 'kcode', 'title' => 'KaririCode Devkit', 'version' => '9.9.9'], $result['serverInfo']);
        $this->assertSame('Use the tools.', $result['instructions']);
        $this->assertSame('2025-11-25', $this->send($this->protocol(), 'initialize', ['protocolVersion' => '2024-01-01'])['result']['protocolVersion']);
        $this->assertNull($protocol->reply('{"jsonrpc":"2.0","method":"notifications/initialized"}'));
        $this->assertSame('{"jsonrpc":"2.0","id":7,"result":{}}', $protocol->reply('{"jsonrpc":"2.0","id":7,"method":"ping"}'));
    }

    #[Test]
    public function servesTheToolsAfterTheHandshake(): void
    {
        $protocol = $this->protocol();
        $this->send($protocol, 'initialize', ['protocolVersion' => '2025-11-25']);

        $list = $this->send($protocol, 'tools/list')['result'];
        $this->assertSame(['tools'], array_keys($list));
        $this->assertSame(array_column(new ToolCatalog()->tools(), 'name'), array_column($list['tools'], 'name'));

        $this->next = new ToolResult('kcode', 1, '{"command":"test","passed":false}', "\033[36m⚙\033[0m Installing\n", 2.0);
        $call = $this->send($protocol, 'tools/call', ['name' => 'test', 'arguments' => ['filter' => 'testExample']])['result'];

        $this->assertSame([['test', '--json', '--filter=testExample']], $this->commands);
        $this->assertFalse($call['isError']);
        $this->assertSame(['exit_code' => 1, 'passed' => false, 'output' => '⚙ Installing', 'truncated' => false, 'report' => ['command' => 'test', 'passed' => false]], $call['structuredContent']);
        $this->assertSame($call['structuredContent'], json_decode($call['content'][0]['text'], true, 64, JSON_THROW_ON_ERROR));
        $this->assertArrayNotHasKey('resultType', $call);
    }

    #[Test]
    public function servesAStatelessClientWithoutAHandshake(): void
    {
        $protocol = $this->protocol();

        $discover = $this->send($protocol, 'server/discover')['result'];
        $this->assertSame('complete', $discover['resultType']);
        $this->assertSame(['2026-07-28'], $discover['supportedVersions']);
        $this->assertSame('kcode', $discover['_meta']['io.modelcontextprotocol/serverInfo']['name']);

        $list = $this->send($protocol, 'tools/list', ['_meta' => self::STATELESS])['result'];
        $this->assertSame(['resultType', 'tools', 'ttlMs', 'cacheScope', '_meta'], array_keys($list));
        $this->assertSame('public', $list['cacheScope']);

        $this->next = new ToolResult('kcode', 0, "Plan of profile fast\n", '', 0.2);
        $call = $this->send($protocol, 'tools/call', ['name' => 'assure_plan', 'arguments' => ['profile' => 'fast'], '_meta' => self::STATELESS])['result'];
        $this->assertSame('complete', $call['resultType']);
        $this->assertSame(['exit_code' => 0, 'passed' => true, 'output' => 'Plan of profile fast', 'truncated' => false], $call['structuredContent']);
        $this->assertSame([['assure', '--plan', '--profile=fast']], $this->commands);
    }

    #[Test]
    public function refusesAStatelessRequestItCannotServe(): void
    {
        $protocol = $this->protocol();

        $old = $this->send($protocol, 'tools/list', ['_meta' => ['io.modelcontextprotocol/protocolVersion' => '1900-01-01', 'io.modelcontextprotocol/clientCapabilities' => []]]);
        $this->assertSame(['code' => -32022, 'message' => 'Unsupported protocol version', 'data' => ['supported' => ['2026-07-28'], 'requested' => '1900-01-01']], $old['error']);

        $noCapabilities = $this->send($protocol, 'tools/list', ['_meta' => ['io.modelcontextprotocol/protocolVersion' => '2026-07-28']]);
        $this->assertSame(-32602, $noCapabilities['error']['code']);

        $neither = $this->send($protocol, 'tools/list');
        $this->assertSame(-32602, $neither['error']['code']);
        $this->assertStringContainsString('send initialize first', $neither['error']['message']);
        $this->assertSame([], $this->commands);
    }

    #[Test]
    public function separatesProtocolErrorsFromToolErrors(): void
    {
        $protocol = $this->protocol();

        $unknown = $this->send($protocol, 'tools/call', ['name' => 'format', '_meta' => self::STATELESS]);
        $this->assertSame(['code' => -32602, 'message' => 'Unknown tool: format'], $unknown['error']);

        $invalid = $this->send($protocol, 'tools/call', ['name' => 'test', 'arguments' => ['suite' => 'a b'], '_meta' => self::STATELESS])['result'];
        $this->assertTrue($invalid['isError']);
        $this->assertSame('The argument "suite" must be 1 to 64 letters, digits, dots, underscores or hyphens.', $invalid['content'][0]['text']);
        $this->assertArrayNotHasKey('structuredContent', $invalid);

        $notAnObject = $this->send($protocol, 'tools/call', ['name' => 'quality', 'arguments' => 'all', '_meta' => self::STATELESS])['result'];
        $this->assertTrue($notAnObject['isError']);
        $this->assertSame([], $this->commands);
    }

    #[Test]
    public function answersMalformedMessagesAsJsonRpcRequires(): void
    {
        $protocol = $this->protocol();

        $this->assertSame('{"jsonrpc":"2.0","id":null,"error":{"code":-32700,"message":"Parse error."}}', $protocol->reply('{not json'));
        $this->assertSame(-32600, $this->decode($protocol->reply('[{"jsonrpc":"2.0","id":1,"method":"ping"}]'))['error']['code']);
        $this->assertSame(-32600, $this->decode($protocol->reply('{"jsonrpc":"1.0","id":1,"method":"ping"}'))['error']['code']);
        $this->assertSame(-32600, $this->decode($protocol->reply('{"jsonrpc":"2.0","id":{"x":1},"method":"ping"}'))['error']['code']);
        $this->assertSame(-32602, $this->decode($protocol->reply('{"jsonrpc":"2.0","id":1,"method":"tools/list","params":"x"}'))['error']['code']);
        $this->assertSame(['code' => -32601, 'message' => 'Method not found: resources/list'], $this->decode($protocol->reply('{"jsonrpc":"2.0","id":"a","method":"resources/list"}'))['error']);
        $this->assertNull($protocol->reply('{"jsonrpc":"2.0","method":"notifications/cancelled","params":{"requestId":1}}'));
        $this->assertSame(-32600, $this->decode($protocol->oversized())['error']['code']);
    }

    #[Test]
    public function keepsTheEndOfALongOutputAndLeavesOutAnOversizedReport(): void
    {
        $protocol = $this->protocol();
        $this->send($protocol, 'initialize', ['protocolVersion' => '2025-11-25']);

        $this->next = new ToolResult('kcode', 1, str_repeat('a', McpProtocol::OUTPUT_LIMIT) . 'TAIL', '', 1.0);
        $long = $this->send($protocol, 'tools/call', ['name' => 'secret_scan'])['result']['structuredContent'];
        $this->assertTrue($long['truncated']);
        $this->assertStringStartsWith("[4 bytes omitted]\n", $long['output']);
        $this->assertStringEndsWith('TAIL', $long['output']);

        $this->next = new ToolResult('kcode', 0, '{"padding":"' . str_repeat('b', McpProtocol::REPORT_LIMIT) . '"}', '', 1.0);
        $oversized = $this->send($protocol, 'tools/call', ['name' => 'docs_lint'])['result']['structuredContent'];
        $this->assertArrayNotHasKey('report', $oversized);
        $this->assertTrue($oversized['truncated']);
    }

    private function protocol(): McpProtocol
    {
        return new McpProtocol(new ToolCatalog(), function (array $command): ToolResult {
            $this->commands[] = $command;

            return $this->next;
        }, '9.9.9', 'Use the tools.');
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    private function send(McpProtocol $protocol, string $method, array $params = []): array
    {
        $message = ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method];

        return $this->decode($protocol->reply(json_encode([] === $params ? $message : [...$message, 'params' => $params], JSON_THROW_ON_ERROR)));
    }

    /** @return array<string, mixed> */
    private function decode(?string $reply): array
    {
        $this->assertNotNull($reply);
        $decoded = json_decode($reply, true, 64, JSON_THROW_ON_ERROR);
        $this->assertIsArray($decoded);

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }
}
