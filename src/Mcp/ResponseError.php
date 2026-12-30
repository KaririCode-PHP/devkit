<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Mcp;

/**
 * Tells the client why the server refuses its message.
 *
 * @internal
 */
final readonly class ResponseError
{
    /** @param string|null $refusedVersion The protocol version the client asked for, when it is what the server refuses */
    public function __construct(
        public ErrorCode $code,
        public string $message,
        public ?string $refusedVersion = null,
    ) {}
}
