<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Mcp;

use const JSON_INVALID_UTF8_SUBSTITUTE;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

/**
 * Writes a response as the JSON-RPC 2.0 message the client reads.
 *
 * @internal
 */
final readonly class ResponseRecord
{
    /** How each document the client reads becomes text. */
    public const int ENCODING = JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE;

    /**
     * An error without an id is about a message whose id cannot be read. MCP leaves such an id out; a client
     * that chose a handshake revision keeps the null of JSON-RPC 2.0.
     *
     * @return array<string, mixed>
     */
    public static function fields(Response $response, bool $keepsNullId): array
    {
        $id = null === $response->id && ! $keepsNullId ? [] : ['id' => $response->id];

        return [
            'jsonrpc' => RequestReader::JSON_RPC,
            ...$id,
            ...($response->error instanceof ResponseError ? ['error' => self::error($response->error)] : ['result' => $response->result]),
        ];
    }

    /** @return array<string, mixed> */
    private static function error(ResponseError $error): array
    {
        $fields = ['code' => $error->code->value, 'message' => $error->message];

        return null === $error->refusedVersion
            ? $fields
            : [...$fields, 'data' => ['supported' => [McpProtocol::REVISION], 'requested' => $error->refusedVersion]];
    }
}
