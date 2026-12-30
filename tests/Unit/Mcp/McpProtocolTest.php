<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Mcp;

use const JSON_THROW_ON_ERROR;

use KaririCode\Devkit\Mcp\CallOutcome;
use KaririCode\Devkit\Mcp\CallRecord;
use KaririCode\Devkit\Mcp\CallRefusal;
use KaririCode\Devkit\Mcp\ErrorCode;
use KaririCode\Devkit\Mcp\McpProtocol;
use KaririCode\Devkit\Mcp\Request;
use KaririCode\Devkit\Mcp\RequestMetadata;
use KaririCode\Devkit\Mcp\RequestMethod;
use KaririCode\Devkit\Mcp\RequestReader;
use KaririCode\Devkit\Mcp\Response;
use KaririCode\Devkit\Mcp\ResponseError;
use KaririCode\Devkit\Mcp\ResponseRecord;
use KaririCode\Devkit\Mcp\ServerRecord;
use KaririCode\Devkit\Mcp\Tool;
use KaririCode\Devkit\Mcp\ToolCatalog;
use KaririCode\Devkit\ValueObject\ToolResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use stdClass;

#[CoversClass(McpProtocol::class)]
#[CoversClass(RequestMetadata::class)]
#[CoversClass(Request::class)]
#[CoversClass(RequestMethod::class)]
#[CoversClass(RequestReader::class)]
#[CoversClass(Response::class)]
#[CoversClass(ResponseError::class)]
#[CoversClass(ErrorCode::class)]
#[CoversClass(ResponseRecord::class)]
#[CoversClass(ServerRecord::class)]
#[CoversClass(CallOutcome::class)]
#[CoversClass(CallRecord::class)]
#[CoversClass(CallRefusal::class)]
final class McpProtocolTest extends TestCase
{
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
        $this->assertSame(array_map(static fn(Tool $tool): string => $tool->name, new ToolCatalog()->tools()), array_column($list['tools'], 'name'));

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

        $discover = $this->send($protocol, 'server/discover', ['_meta' => self::stateless()])['result'];
        $this->assertSame('complete', $discover['resultType']);
        $this->assertSame(['2026-07-28'], $discover['supportedVersions']);
        $this->assertSame('kcode', $discover['_meta']['io.modelcontextprotocol/serverInfo']['name']);

        $list = $this->send($protocol, 'tools/list', ['_meta' => self::stateless()])['result'];
        $this->assertSame(['resultType', 'tools', 'ttlMs', 'cacheScope', '_meta'], array_keys($list));
        $this->assertSame('public', $list['cacheScope']);

        $this->next = new ToolResult('kcode', 0, "Plan of profile fast\n", '', 0.2);
        $call = $this->send($protocol, 'tools/call', ['name' => 'assure_plan', 'arguments' => ['profile' => 'fast'], '_meta' => self::stateless()])['result'];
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

    /** @param array<string, mixed>|null $answer The members the answer must have; without `id` here, it must have none */
    #[DataProvider('wireVectors')]
    #[Test]
    public function answersTheWireVectorsItSharesWithTheMcpComponent(string $line, ?array $answer): void
    {
        $reply = $this->protocol()->reply($line);

        if (null === $answer) {
            $this->assertNull($reply);

            return;
        }

        $message = $this->decode($reply);
        $this->assertSame(\array_key_exists('id', $answer), \array_key_exists('id', $message), (string) $reply);
        $this->assertSame($answer['id'] ?? null, $message['id'] ?? null);
        $this->assertSame($answer['code'] ?? null, $message['error']['code'] ?? null, (string) $reply);
        $this->assertSame($answer['data'] ?? null, $message['error']['data'] ?? null);
        $this->assertSame($answer['result'] ?? [], array_intersect_key($message['result'] ?? [], $answer['result'] ?? []));
        $this->assertSame([], $this->commands);
    }

    /** @return iterable<string, array{string, array<string, mixed>|null}> */
    public static function wireVectors(): iterable
    {
        /** @var array{vectors: list<array{name: string, line: string, answer: array<string, mixed>|null}>} $file */
        $file = json_decode((string) file_get_contents(\dirname(__DIR__, 2) . '/Fixtures/mcp/wire-vectors.json'), true, 64, JSON_THROW_ON_ERROR);

        foreach ($file['vectors'] as $vector) {
            yield $vector['name'] => [$vector['line'], $vector['answer']];
        }
    }

    #[Test]
    public function checksTheMetadataBeforeTheMethodOfAStatelessRequest(): void
    {
        $old = ['_meta' => ['io.modelcontextprotocol/protocolVersion' => '1900-01-01', 'io.modelcontextprotocol/clientCapabilities' => new stdClass()]];

        foreach (['server/discover', 'tools/list', 'ping', 'resources/list'] as $method) {
            $this->assertSame(-32022, $this->send($this->protocol(), $method, $old)['error']['code'], $method);
        }

        // Discovery belongs to the stateless revision, so a handshake does not stand in for its metadata.
        $protocol = $this->protocol();
        $this->send($protocol, 'initialize', ['protocolVersion' => '2025-11-25']);
        $this->assertSame(-32602, $this->send($protocol, 'server/discover')['error']['code']);
        $this->assertSame('complete', $this->send($protocol, 'server/discover', ['_meta' => self::stateless()])['result']['resultType']);
    }

    #[Test]
    public function keepsWhatAClientOfTheHandshakeRevisionsRelatesTo(): void
    {
        $protocol = $this->protocol();

        // A ping may come before the handshake, and a request without the metadata is not of the stateless revision.
        $this->assertSame('{"jsonrpc":"2.0","id":1,"result":{}}', $protocol->reply('{"jsonrpc":"2.0","id":1,"method":"ping"}'));
        $this->assertSame('{"jsonrpc":"2.0","id":2,"result":{}}', $protocol->reply('{"jsonrpc":"2.0","id":2,"method":"ping","params":{"_meta":{"progressToken":7}}}'));

        $this->send($protocol, 'initialize', ['protocolVersion' => '2025-06-18']);
        $this->assertSame('{"jsonrpc":"2.0","id":3,"result":{}}', $protocol->reply('{"jsonrpc":"2.0","id":3,"method":"ping"}'));
        $this->assertSame('{"jsonrpc":"2.0","id":null,"error":{"code":-32700,"message":"Parse error."}}', $protocol->reply('{not json'));
        $this->assertSame('{"jsonrpc":"2.0","id":null,"error":{"code":-32600,"message":"Invalid Request."}}', $protocol->reply('{"jsonrpc":"2.0","id":1.5,"method":"ping"}'));
        $this->assertStringContainsString('"id":null', $protocol->oversized());
    }

    #[Test]
    public function separatesProtocolErrorsFromToolErrors(): void
    {
        $protocol = $this->protocol();

        $unknown = $this->send($protocol, 'tools/call', ['name' => 'format', '_meta' => self::stateless()]);
        $this->assertSame(['code' => -32602, 'message' => 'Unknown tool: format'], $unknown['error']);

        $unnamed = $this->send($protocol, 'tools/call', ['name' => 7, '_meta' => self::stateless()]);
        $this->assertSame(['code' => -32602, 'message' => 'Unknown tool: no name'], $unnamed['error']);

        $invalid = $this->send($protocol, 'tools/call', ['name' => 'test', 'arguments' => ['suite' => 'a b'], '_meta' => self::stateless()])['result'];
        $this->assertTrue($invalid['isError']);
        $this->assertSame('The argument "suite" must be 1 to 64 letters, digits, dots, underscores or hyphens.', $invalid['content'][0]['text']);
        $this->assertArrayNotHasKey('structuredContent', $invalid);

        $notAnObject = $this->send($protocol, 'tools/call', ['name' => 'quality', 'arguments' => 'all', '_meta' => self::stateless()])['result'];
        $this->assertTrue($notAnObject['isError']);
        $this->assertSame([], $this->commands);
    }

    #[Test]
    public function answersMalformedMessagesAsJsonRpcRequires(): void
    {
        $protocol = $this->protocol();

        $this->assertSame('{"jsonrpc":"2.0","error":{"code":-32700,"message":"Parse error."}}', $protocol->reply('{not json'));
        $this->assertSame(-32600, $this->decode($protocol->reply('[{"jsonrpc":"2.0","id":1,"method":"ping"}]'))['error']['code']);
        $this->assertSame(-32600, $this->decode($protocol->reply('{"jsonrpc":"1.0","id":1,"method":"ping"}'))['error']['code']);
        $this->assertSame(-32600, $this->decode($protocol->reply('{"jsonrpc":"2.0","id":{"x":1},"method":"ping"}'))['error']['code']);
        $this->assertSame(-32602, $this->decode($protocol->reply('{"jsonrpc":"2.0","id":1,"method":"tools/list","params":"x"}'))['error']['code']);
        $this->assertSame(['code' => -32601, 'message' => 'Method not found: resources/list'], $this->decode($protocol->reply('{"jsonrpc":"2.0","id":"a","method":"resources/list"}'))['error']);
        $this->assertNull($protocol->reply('{"jsonrpc":"2.0","method":"notifications/cancelled","params":{"requestId":1}}'));
        $this->assertSame('{"jsonrpc":"2.0","error":{"code":-32600,"message":"Invalid Request: a message is limited to 1 MiB."}}', $protocol->oversized());
    }

    #[Test]
    public function keepsTheEndOfALongOutputAndLeavesOutAnOversizedReport(): void
    {
        $protocol = $this->protocol();
        $this->send($protocol, 'initialize', ['protocolVersion' => '2025-11-25']);

        $this->next = new ToolResult('kcode', 1, str_repeat('a', CallOutcome::OUTPUT_LIMIT) . 'TAIL', '', 1.0);
        $long = $this->send($protocol, 'tools/call', ['name' => 'secret_scan'])['result']['structuredContent'];
        $this->assertTrue($long['truncated']);
        $this->assertStringStartsWith("[4 bytes omitted]\n", $long['output']);
        $this->assertStringEndsWith('TAIL', $long['output']);

        $this->next = new ToolResult('kcode', 0, '{"padding":"' . str_repeat('b', CallOutcome::REPORT_LIMIT) . '"}', '', 1.0);
        $oversized = $this->send($protocol, 'tools/call', ['name' => 'docs_lint'])['result']['structuredContent'];
        $this->assertArrayNotHasKey('report', $oversized);
        $this->assertTrue($oversized['truncated']);
    }

    /** @return array<string, mixed> The metadata of a stateless request; json_encode() would write an empty array as [] */
    private static function stateless(): array
    {
        return ['io.modelcontextprotocol/protocolVersion' => '2026-07-28', 'io.modelcontextprotocol/clientCapabilities' => new stdClass()];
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
