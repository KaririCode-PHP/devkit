<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Mcp;

use KaririCode\Devkit\Core\Decoded;
use stdClass;

/**
 * Reads what a request says about itself in `params._meta`, where the stateless revision carries the protocol version
 * and the capabilities of the client on every request.
 *
 * @internal
 */
final readonly class RequestMetadata
{
    /** The member that makes a request one of the stateless revision. */
    public const string VERSION = 'io.modelcontextprotocol/protocolVersion';

    public const string CAPABILITIES = 'io.modelcontextprotocol/clientCapabilities';

    /**
     * @param bool $isStateless Whether the request names a protocol version, whatever its type
     * @param string|null $version The version, or null when it is missing or is not a string
     * @param bool $declaresCapabilities Whether the capabilities are there and are a JSON object
     */
    private function __construct(
        public bool $isStateless,
        public ?string $version,
        public bool $declaresCapabilities,
    ) {}

    /** Reads a line that holds one JSON object. It decodes objects as objects, because as arrays {} and [] are the same. */
    public static function of(string $line): self
    {
        $request = self::members(json_decode($line, false, RequestReader::MAX_DEPTH));
        $parameters = self::members($request['params'] ?? null);
        $members = self::members($parameters['_meta'] ?? null);

        return new self(
            isStateless: \array_key_exists(self::VERSION, $members),
            version: Decoded::string($members[self::VERSION] ?? null),
            declaresCapabilities: ($members[self::CAPABILITIES] ?? null) instanceof stdClass,
        );
    }

    /** @return array<array-key, mixed> The members of a JSON object; any other value has none */
    private static function members(mixed $value): array
    {
        return $value instanceof stdClass ? get_object_vars($value) : [];
    }
}
