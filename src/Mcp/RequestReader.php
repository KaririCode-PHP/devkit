<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Mcp;

use const JSON_THROW_ON_ERROR;

use JsonException;
use KaririCode\Devkit\Core\Decoded;

/**
 * Reads one line of a client as a request of JSON-RPC 2.0.
 *
 * @internal
 */
final readonly class RequestReader
{
    /** The version of JSON-RPC each message names. */
    public const string JSON_RPC = '2.0';

    /** The deepest message read. */
    public const int MAX_DEPTH = 64;

    /** The request, the refusal of a line that holds none, or null for a notification, which is never answered. */
    public static function read(string $line): Request|Response|null
    {
        try {
            $message = Decoded::array(json_decode($line, true, self::MAX_DEPTH, JSON_THROW_ON_ERROR));
        } catch (JsonException) {
            return Response::error(null, ErrorCode::ParseError, 'Parse error.');
        }

        if (null === $message || array_is_list($message)) {
            return Response::error(null, ErrorCode::InvalidRequest, 'Invalid Request: send one JSON-RPC object per line; batches are not supported.');
        }

        return \array_key_exists('id', $message) ? self::request($message, RequestMetadata::of($line)) : null;
    }

    /** @param array<array-key, mixed> $message A message with an id */
    private static function request(array $message, RequestMetadata $metadata): Request|Response
    {
        $id = \is_int($message['id']) || \is_string($message['id']) ? $message['id'] : null;
        $method = Decoded::string($message['method'] ?? null);
        $params = Decoded::array($message['params'] ?? []);

        if (null === $id || self::JSON_RPC !== ($message['jsonrpc'] ?? null) || null === $method) {
            return Response::error($id, ErrorCode::InvalidRequest, 'Invalid Request.');
        }

        return null === $params
            ? Response::error($id, ErrorCode::InvalidParams, 'Invalid params: params must be an object.')
            : self::parameters($id, $method, $params, $metadata);
    }

    /** @param array<array-key, mixed> $params */
    private static function parameters(int|string $id, string $method, array $params, RequestMetadata $metadata): Request
    {
        return new Request(
            id: $id,
            methodName: $method,
            protocolVersion: Decoded::string($params['protocolVersion'] ?? null),
            tool: Decoded::string($params['name'] ?? null),
            arguments: Decoded::array($params['arguments'] ?? []),
            metadata: $metadata,
        );
    }
}
