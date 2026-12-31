<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Mcp;

/**
 * Writes what the server says about itself: its answer to a handshake, its answer to a discovery, and what
 * the stateless revision adds to each result.
 *
 * @internal
 */
final readonly class ServerRecord
{
    /** The member of `_meta` that names the server in each result of the stateless revision. */
    private const string IDENTITY = 'io.modelcontextprotocol/serverInfo';

    /** The server offers tools, and their list does not change while it runs. */
    private const array CAPABILITIES = ['tools' => ['listChanged' => false]];

    /** How long a client may keep what does not change while the server runs: one hour. */
    private const int KEPT_FOR_MS = 3_600_000;

    /**
     * @param string $version The version of kcode
     * @param string $instructions What the server tells the client about using its tools
     */
    public function __construct(private string $version, private string $instructions) {}

    /**
     * The answer to `initialize`.
     *
     * @param string $revision The revision that serves the client until the process ends
     * @return array<string, mixed>
     */
    public function handshake(string $revision): array
    {
        return [
            'protocolVersion' => $revision,
            'capabilities' => self::CAPABILITIES,
            'serverInfo' => $this->identity(),
            'instructions' => $this->instructions,
        ];
    }

    /**
     * The answer to `server/discover`.
     *
     * @return array<string, mixed>
     */
    public function discovery(): array
    {
        return $this->lasting([
            'supportedVersions' => [McpProtocol::REVISION],
            'capabilities' => self::CAPABILITIES,
            'instructions' => $this->instructions,
        ]);
    }

    /**
     * A result of the stateless revision that stays the same while the server runs.
     *
     * @param array<string, mixed> $result
     * @return array<string, mixed>
     */
    public function lasting(array $result): array
    {
        return $this->complete([...$result, 'ttlMs' => self::KEPT_FOR_MS, 'cacheScope' => 'public']);
    }

    /**
     * A result of the stateless revision.
     *
     * @param array<string, mixed> $result
     * @return array<string, mixed>
     */
    public function complete(array $result): array
    {
        return ['resultType' => 'complete', ...$result, '_meta' => [self::IDENTITY => $this->identity()]];
    }

    /** @return array<string, string> */
    private function identity(): array
    {
        return ['name' => 'kcode', 'title' => 'KaririCode Devkit', 'version' => $this->version];
    }
}
