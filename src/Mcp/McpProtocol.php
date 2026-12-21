<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Mcp;

use Closure;
use InvalidArgumentException;

use const JSON_INVALID_UTF8_SUBSTITUTE;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

use JsonException;
use KaririCode\Devkit\Command\ToolReport;
use KaririCode\Devkit\Core\Decoded;
use KaririCode\Devkit\Exception\InvalidMcpToolCallException;
use KaririCode\Devkit\ValueObject\ToolResult;
use stdClass;

/**
 * The Model Context Protocol, tools only, for one stdio connection. It serves the stateless revision
 * 2026-07-28, whose requests carry their protocol version in `_meta`, and the handshake of the stateful
 * revisions up to 2025-11-25, which an `initialize` request selects for the rest of the process.
 *
 * @phpstan-type Response array{jsonrpc: '2.0', id: int|string|null, result?: mixed, error?: array{code: int, message: string, data?: mixed}}
 */
final class McpProtocol
{
    /** The stateless revision, served without a handshake. */
    public const string REVISION = '2026-07-28';

    /** The stateful revisions an `initialize` request may ask for, newest first. */
    public const array HANDSHAKE_REVISIONS = ['2025-11-25', '2025-06-18', '2025-03-26'];

    /** The text of a tool result keeps at most its last 64 KiB. */
    public const int OUTPUT_LIMIT = 65_536;

    /** A JSON report larger than this is left out of a tool result. */
    public const int REPORT_LIMIT = 524_288;

    private const string META_VERSION = 'io.modelcontextprotocol/protocolVersion';

    private const string META_CAPABILITIES = 'io.modelcontextprotocol/clientCapabilities';

    private const string META_SERVER = 'io.modelcontextprotocol/serverInfo';

    /** How long a client may keep the tool list: it does not change while the server runs. */
    private const int LIST_TTL_MS = 3_600_000;

    private const int ENCODING = JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE;

    private bool $initialized = false;

    /**
     * @param Closure(list<string>): ToolResult $run Runs one kcode command line and returns its result
     * @param string $version The version of kcode, reported as the server version
     * @param string $instructions What the server tells the client about using its tools
     */
    public function __construct(
        private readonly ToolCatalog $catalog,
        private readonly Closure $run,
        private readonly string $version,
        private readonly string $instructions,
    ) {}

    /** The encoded response to one line of the client, or null when the line asks for none. */
    public function reply(string $line): ?string
    {
        try {
            $message = Decoded::array(json_decode($line, true, 64, JSON_THROW_ON_ERROR));
        } catch (JsonException) {
            return $this->encode($this->error(null, -32700, 'Parse error.'));
        }

        $response = $this->handle($message);

        return null === $response ? null : $this->encode($response);
    }

    /** The encoded response to a line longer than the server reads. */
    public function oversized(): string
    {
        return $this->encode($this->error(null, -32600, 'Invalid Request: a message is limited to 1 MiB.'));
    }

    /**
     * @param array<array-key, mixed>|null $message The decoded line, when it is an array
     * @return Response|null
     */
    private function handle(?array $message): ?array
    {
        if (null === $message || array_is_list($message)) {
            return $this->error(null, -32600, 'Invalid Request: send one JSON-RPC object per line; batches are not supported.');
        }

        // A notification is never answered, whatever its method.
        return \array_key_exists('id', $message) ? $this->answer($message) : null;
    }

    /**
     * @param array<array-key, mixed> $message A request: a message with an id
     * @return Response
     */
    private function answer(array $message): array
    {
        $id = \is_int($message['id']) || \is_string($message['id']) ? $message['id'] : null;
        $method = Decoded::string($message['method'] ?? null);
        $params = Decoded::array($message['params'] ?? []);

        if (null === $id || '2.0' !== ($message['jsonrpc'] ?? null) || null === $method) {
            return $this->error($id, -32600, 'Invalid Request.');
        }

        return null !== $params
            ? $this->request($method, $params, $id)
            : $this->error($id, -32602, 'Invalid params: params must be an object.');
    }

    /**
     * @param array<array-key, mixed> $params
     * @return Response
     */
    private function request(string $method, array $params, int|string $id): array
    {
        return match ($method) {
            'initialize' => $this->initialize($params, $id),
            'ping' => $this->result($id, new stdClass()),
            'server/discover' => $this->result($id, $this->discover()),
            'tools/list', 'tools/call' => $this->tools($method, $params, $id),
            default => $this->error($id, -32601, "Method not found: {$method}"),
        };
    }

    /**
     * @param array<array-key, mixed> $params
     * @return Response
     */
    private function initialize(array $params, int|string $id): array
    {
        $requested = Decoded::string($params['protocolVersion'] ?? null);
        $this->initialized = true;

        return $this->result($id, [
            'protocolVersion' => \in_array($requested, self::HANDSHAKE_REVISIONS, true) ? $requested : self::HANDSHAKE_REVISIONS[0],
            'capabilities' => ['tools' => ['listChanged' => false]],
            'serverInfo' => $this->serverInfo(),
            'instructions' => $this->instructions,
        ]);
    }

    /** @return array<string, mixed> */
    private function discover(): array
    {
        return [
            'resultType' => 'complete',
            'supportedVersions' => [self::REVISION],
            'capabilities' => ['tools' => ['listChanged' => false]],
            'instructions' => $this->instructions,
            'ttlMs' => self::LIST_TTL_MS,
            'cacheScope' => 'public',
            '_meta' => [self::META_SERVER => $this->serverInfo()],
        ];
    }

    /**
     * @param array<array-key, mixed> $params
     * @return Response
     */
    private function tools(string $method, array $params, int|string $id): array
    {
        $stateless = $this->isStateless($params);
        $problem = $this->problem($method, $params, $id, $stateless);

        if (null !== $problem) {
            return $problem;
        }

        $result = 'tools/list' === $method ? ['tools' => $this->catalog->tools()] : $this->call($params);

        return $this->result($id, $stateless ? $this->decorate($method, $result) : $result);
    }

    /**
     * The error that answers a tools request this server cannot serve, or null.
     *
     * @param array<array-key, mixed> $params
     * @return Response|null
     */
    private function problem(string $method, array $params, int|string $id, bool $stateless): ?array
    {
        $refusal = $stateless ? $this->refusal($params, $id) : null;

        if (null !== $refusal) {
            return $refusal;
        }

        if (! $stateless && ! $this->initialized) {
            return $this->error($id, -32602, 'Invalid params: send initialize first, or the _meta of protocol version ' . self::REVISION . '.');
        }

        $name = Decoded::string($params['name'] ?? null);
        $known = null !== $name && $this->catalog->has($name);

        return 'tools/list' === $method || $known ? null : $this->error($id, -32602, 'Unknown tool: ' . (null === $name ? 'no name' : InvalidMcpToolCallException::identifier($name)));
    }

    /**
     * The error for a stateless request this server does not accept, or null.
     *
     * @param array<array-key, mixed> $params
     * @return Response|null
     */
    private function refusal(array $params, int|string $id): ?array
    {
        $meta = Decoded::array($params['_meta'] ?? null) ?? [];

        if (self::REVISION !== ($meta[self::META_VERSION] ?? null)) {
            return $this->error($id, -32022, 'Unsupported protocol version', ['supported' => [self::REVISION], 'requested' => $meta[self::META_VERSION] ?? null]);
        }

        return \is_array($meta[self::META_CAPABILITIES] ?? null)
            ? null
            : $this->error($id, -32602, 'Invalid params: _meta must carry ' . self::META_CAPABILITIES . '.');
    }

    /**
     * @param array<string, mixed> $result
     * @return array<string, mixed>
     */
    private function decorate(string $method, array $result): array
    {
        $cache = 'tools/list' === $method ? ['ttlMs' => self::LIST_TTL_MS, 'cacheScope' => 'public'] : [];

        return ['resultType' => 'complete', ...$result, ...$cache, '_meta' => [self::META_SERVER => $this->serverInfo()]];
    }

    /**
     * @param array<array-key, mixed> $params A tools/call request whose tool is known
     * @return array<string, mixed>
     */
    private function call(array $params): array
    {
        $name = Decoded::string($params['name'] ?? null) ?? '';

        try {
            $command = $this->catalog->command($name, Decoded::array($params['arguments'] ?? []) ?? throw InvalidMcpToolCallException::argumentsNotObject());
        } catch (InvalidArgumentException $exception) {
            return ['content' => [['type' => 'text', 'text' => $exception->getMessage()]], 'isError' => true];
        }

        $structured = $this->structured($name, ($this->run)($command));

        return ['content' => [['type' => 'text', 'text' => $this->encode($structured)]], 'structuredContent' => $structured, 'isError' => false];
    }

    /** @return array<string, mixed> */
    private function structured(string $name, ToolResult $result): array
    {
        $report = $this->catalog->printsJson($name) ? Decoded::array(json_decode($result->stdout, true)) : null;
        $keep = null !== $report && \strlen($result->stdout) <= self::REPORT_LIMIT;
        [$output, $truncated] = $this->bounded(trim(ToolReport::plain($keep ? $result->stderr : $result->stdout . "\n" . $result->stderr)));
        $structured = ['exit_code' => $result->exitCode, 'passed' => $result->success, 'output' => $output, 'truncated' => $truncated];

        return $keep ? [...$structured, 'report' => $report] : $structured;
    }

    /** @param array<array-key, mixed> $params */
    private function isStateless(array $params): bool
    {
        return \array_key_exists(self::META_VERSION, Decoded::array($params['_meta'] ?? null) ?? []);
    }

    /** @return array{name: string, title: string, version: string} */
    private function serverInfo(): array
    {
        return ['name' => 'kcode', 'title' => 'KaririCode Devkit', 'version' => $this->version];
    }

    private function encode(mixed $value): string
    {
        return json_encode($value, self::ENCODING);
    }

    /** @return array{string, bool} The text, keeping its end when it is too long, and whether it was cut */
    private function bounded(string $text): array
    {
        if (\strlen($text) <= self::OUTPUT_LIMIT) {
            return [$text, false];
        }

        return [\sprintf("[%d bytes omitted]\n", \strlen($text) - self::OUTPUT_LIMIT) . substr($text, -self::OUTPUT_LIMIT), true];
    }

    /** @return Response */
    private function result(int|string $id, mixed $result): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'result' => $result];
    }

    /** @return Response */
    private function error(int|string|null $id, int $code, string $message, mixed $data = null): array
    {
        $error = null === $data ? ['code' => $code, 'message' => $message] : ['code' => $code, 'message' => $message, 'data' => $data];

        return ['jsonrpc' => '2.0', 'id' => $id, 'error' => $error];
    }
}
