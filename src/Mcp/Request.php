<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Mcp;

/**
 * Holds one request of a client, with the parameters that this server reads.
 *
 * @internal
 */
final readonly class Request
{
    /** The method, or null when this server has none of its name. */
    public ?RequestMethod $method;

    /**
     * @param string $methodName The method as the client wrote it
     * @param string|null $protocolVersion The revision an `initialize` asks for, or null when it names none
     * @param string|null $tool The tool a `tools/call` names, or null when it names none
     * @param array<array-key, mixed>|null $arguments What the call gives the tool, by the name of the argument; null when it is no object
     */
    public function __construct(
        public int|string $id,
        public string $methodName,
        public ?string $protocolVersion,
        public ?string $tool,
        public ?array $arguments,
        public RequestMetadata $metadata,
    ) {
        $this->method = RequestMethod::tryFrom($methodName);
    }
}
