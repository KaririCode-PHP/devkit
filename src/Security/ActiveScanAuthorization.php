<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use InvalidArgumentException;
use JsonException;
use KaririCode\Devkit\Core\Decoded;
use KaririCode\Devkit\Exception\InvalidActiveScanAuthorizationException;

/**
 * Owner authorization of an active scan: the application origins that may be attacked. An active scan sends
 * requests built to break the application, so its target is named twice: on the command line, and in this
 * document, whose SHA-256 comes from a channel the scanned project cannot change.
 *
 * @internal
 */
final readonly class ActiveScanAuthorization
{
    private const string VERSION = '1.0';

    private const int MAX_TARGETS = 16;

    /** The deepest nesting that is decoded. */
    private const int MAX_DEPTH = 4;

    /** @param non-empty-list<string> $targets Authorized origins, in ascending order */
    private function __construct(public array $targets) {}

    /**
     * Reads `{"authorized_targets":["http://127.0.0.1:8080"],"schema_version":"1.0"}`: one to sixteen
     * loopback origins in ascending order, as canonical JSON without spaces or a final line break.
     * @throws InvalidArgumentException When the document is anything else
     */
    public static function fromJson(string $json): self
    {
        try {
            $listed = self::listedTargets(json_decode($json, true, self::MAX_DEPTH, JSON_THROW_ON_ERROR));
        } catch (JsonException $failure) {
            throw InvalidActiveScanAuthorizationException::invalidJson($failure);
        }
        $targets = Decoded::strings($listed);
        if ([] === $targets || \count($targets) !== \count($listed)) {
            throw InvalidActiveScanAuthorizationException::invalidTarget();
        }
        $authorized = [];
        foreach ($targets as $target) {
            if (! LoopbackTarget::fromOrigin($target) instanceof LoopbackTarget || ([] !== $authorized && strcmp($authorized[array_key_last($authorized)], $target) >= 0)) {
                throw InvalidActiveScanAuthorizationException::invalidTarget();
            }
            $authorized[] = $target;
        }
        // Exact canonical representation rejects another property, duplicate names and noncanonical input.
        $canonical = json_encode(['authorized_targets' => $authorized, 'schema_version' => self::VERSION], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        if (! hash_equals($canonical, $json)) {
            throw InvalidActiveScanAuthorizationException::nonCanonicalDocument();
        }

        return new self($authorized);
    }

    /**
     * The targets a document of schema 1.0 lists, not checked yet: one to sixteen values.
     * @return non-empty-list<mixed>
     * @throws InvalidArgumentException When the document has another schema or no such list
     */
    private static function listedTargets(mixed $data): array
    {
        $document = Decoded::array($data);
        $targets = Decoded::array($document['authorized_targets'] ?? null);
        if (null === $document || self::VERSION !== ($document['schema_version'] ?? null)
            || null === $targets || ! array_is_list($targets) || [] === $targets || \count($targets) > self::MAX_TARGETS) {
            throw InvalidActiveScanAuthorizationException::invalidDocument();
        }

        return $targets;
    }

    public function allows(LoopbackTarget $target): bool
    {
        return \in_array($target->origin, $this->targets, true);
    }
}
