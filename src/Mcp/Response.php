<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Mcp;

use stdClass;

/**
 * Carries the answer to one message of a client: the result of its method, or an error.
 *
 * @internal
 */
final readonly class Response
{
    /**
     * @param int|string|null $id The id of the request, or null when the message has none that can be read
     * @param array<string, mixed>|stdClass $result The document the method answers with; it has no member beside an error
     */
    private function __construct(
        public int|string|null $id,
        public array|stdClass $result,
        public ?ResponseError $error,
    ) {}

    /** @param array<string, mixed>|stdClass $result The document the method answers with */
    public static function result(int|string $id, array|stdClass $result): self
    {
        return new self($id, $result, null);
    }

    public static function error(int|string|null $id, ErrorCode $code, string $message, ?string $refusedVersion = null): self
    {
        return new self($id, new stdClass(), new ResponseError($code, $message, $refusedVersion));
    }
}
