<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Mcp;

use Closure;
use KaririCode\Devkit\Exception\InvalidMcpToolCallException;
use KaririCode\Devkit\ValueObject\ToolResult;
use stdClass;

/**
 * The Model Context Protocol, tools only, for one stdio connection. It serves the stateless revision
 * 2026-07-28, whose requests carry their protocol version in `_meta`, and the handshake of the stateful
 * revisions up to 2025-11-25, which an `initialize` request selects for the rest of the process. The
 * metadata of a request decides which of the two answers it.
 *
 * @internal
 */
final class McpProtocol
{
    /** The stateless revision, served without a handshake. */
    public const string REVISION = '2026-07-28';

    /** The stateful revisions an `initialize` request may ask for, newest first. */
    public const array HANDSHAKE_REVISIONS = ['2025-11-25', '2025-06-18', '2025-03-26'];

    private readonly ServerRecord $server;
    private bool $initialized = false;

    /**
     * @param Closure(list<string>): ToolResult $run Runs one kcode command line and returns its result
     * @param string $version The version of kcode, reported as the server version
     * @param string $instructions What the server tells the client about using its tools
     */
    public function __construct(
        private readonly ToolCatalog $catalog,
        private readonly Closure $run,
        string $version,
        string $instructions,
    ) {
        $this->server = new ServerRecord($version, $instructions);
    }

    /** The encoded response to one line of the client, or null when the line asks for none. */
    public function reply(string $line): ?string
    {
        $request = RequestReader::read($line);
        $response = $request instanceof Request ? $this->answer($request) : $request;

        return $response instanceof Response ? $this->encode($response) : null;
    }

    /** The encoded response to a line longer than the server reads. */
    public function oversized(): string
    {
        return $this->encode(Response::error(null, ErrorCode::InvalidRequest, 'Invalid Request: a message is limited to 1 MiB.'));
    }

    private function answer(Request $request): Response
    {
        return match (true) {
            RequestMethod::Initialize === $request->method => $this->initialize($request),
            // Only the stateless revision has a discovery, so a discovery needs its metadata.
            $request->metadata->isStateless, RequestMethod::Discover === $request->method => $this->refusal($request) ?? $this->stateless($request),
            default => $this->stateful($request),
        };
    }

    /** A request of the stateless revision, whose metadata was accepted. */
    private function stateless(Request $request): Response
    {
        return match ($request->method) {
            RequestMethod::Discover => Response::result($request->id, $this->server->discovery()),
            RequestMethod::ListTools => Response::result($request->id, $this->server->lasting($this->list())),
            RequestMethod::CallTool => $this->call($request),
            default => $this->unknownMethod($request),
        };
    }

    /** A request of the handshake revisions, after the handshake. A `ping` may come before it. */
    private function stateful(Request $request): Response
    {
        return match ($request->method) {
            RequestMethod::Ping => Response::result($request->id, new stdClass()),
            RequestMethod::ListTools => $this->missingHandshake($request) ?? Response::result($request->id, $this->list()),
            RequestMethod::CallTool => $this->missingHandshake($request) ?? $this->call($request),
            default => $this->unknownMethod($request),
        };
    }

    private function initialize(Request $request): Response
    {
        $this->initialized = true;
        $revision = \in_array($request->protocolVersion, self::HANDSHAKE_REVISIONS, true) ? $request->protocolVersion : self::HANDSHAKE_REVISIONS[0];

        return Response::result($request->id, $this->server->handshake($revision));
    }

    private function call(Request $request): Response
    {
        try {
            $tool = $this->catalog->tool($request->tool);
        } catch (InvalidMcpToolCallException $exception) {
            return Response::error($request->id, ErrorCode::InvalidParams, $exception->getMessage());
        }

        $result = $this->result($tool, $request);

        return Response::result($request->id, $request->metadata->isStateless ? $this->server->complete($result) : $result);
    }

    /**
     * Arguments the tool does not accept are a result the agent can correct, not an error of the protocol.
     *
     * @return array<string, mixed>
     */
    private function result(Tool $tool, Request $request): array
    {
        try {
            $command = $tool->commandLine($request->arguments ?? throw InvalidMcpToolCallException::argumentsNotObject());
        } catch (InvalidMcpToolCallException $exception) {
            return CallRecord::refused($exception->getMessage());
        }

        return CallRecord::fields(CallOutcome::of($tool, ($this->run)($command)));
    }

    /** @return array<string, mixed> */
    private function list(): array
    {
        return ['tools' => array_map(ToolRecord::fields(...), $this->catalog->tools())];
    }

    private function unknownMethod(Request $request): Response
    {
        return Response::error($request->id, ErrorCode::MethodNotFound, "Method not found: {$request->methodName}");
    }

    /** The error for a request that came before the handshake, or null. */
    private function missingHandshake(Request $request): ?Response
    {
        return $this->initialized
            ? null
            : Response::error($request->id, ErrorCode::InvalidParams, 'Invalid params: send initialize first, or the _meta of protocol version ' . self::REVISION . '.');
    }

    /** The error for a stateless request whose metadata this server does not accept, or null. */
    private function refusal(Request $request): ?Response
    {
        $metadata = $request->metadata;

        return match (true) {
            null === $metadata->version => Response::error($request->id, ErrorCode::InvalidParams, 'Invalid params: _meta must carry ' . RequestMetadata::VERSION . ', a string.'),
            self::REVISION !== $metadata->version => Response::error($request->id, ErrorCode::UnsupportedProtocolVersion, 'Unsupported protocol version', $metadata->version),
            ! $metadata->declaresCapabilities => Response::error($request->id, ErrorCode::InvalidParams, 'Invalid params: _meta must carry ' . RequestMetadata::CAPABILITIES . ', an object.'),
            default => null,
        };
    }

    private function encode(Response $response): string
    {
        return json_encode(ResponseRecord::fields($response, $this->initialized), ResponseRecord::ENCODING);
    }
}
