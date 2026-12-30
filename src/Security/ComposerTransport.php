<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use KaririCode\Devkit\Core\Decoded;
use KaririCode\Devkit\Exception\InvalidSecurityConfigurationException;
use stdClass;

/**
 * Says how a Composer audit reaches the advisories: directly, or through the one proxy the owner names (configuration
 * 1.1). The endpoint is checked by its form alone; no host name is resolved.
 *
 * @internal
 */
final readonly class ComposerTransport
{
    /** The modes of the document: without a proxy, and through the one that its endpoint names. */
    public const string DIRECT = 'direct';
    public const string PROXY = 'proxy';

    private const int MAX_ENDPOINT_BYTES = 320;

    /** The longest name DNS allows. */
    private const int MAX_NAME_BYTES = 253;

    private function __construct(public ?string $endpoint) {}

    public static function fromDecoded(mixed $value): self
    {
        if (! $value instanceof stdClass) {
            throw InvalidSecurityConfigurationException::invalidProperty();
        }
        $mode = Decoded::string($value->mode ?? null);
        if (self::DIRECT === $mode && 1 === \count(get_object_vars($value))) {
            return new self(null);
        }
        $endpoint = Decoded::string($value->endpoint ?? null);
        if (self::PROXY !== $mode || 2 !== \count(get_object_vars($value)) || null === $endpoint || ! self::validEndpoint($endpoint)) {
            throw InvalidSecurityConfigurationException::invalidProperty();
        }

        return new self($endpoint);
    }

    /** @return array<string, string> */
    public function environment(): array
    {
        return null === $this->endpoint ? [] : ['http_proxy' => $this->endpoint, 'https_proxy' => $this->endpoint];
    }

    private static function validEndpoint(string $value): bool
    {
        if (\strlen($value) > self::MAX_ENDPOINT_BYTES || 1 !== preg_match('~\Ahttps?://([a-z0-9.-]+|\[[0-9a-f:]+\]):([1-9][0-9]{0,4})\z~', $value, $parts)) {
            return false;
        }

        return (int) $parts[2] <= LoopbackTarget::MAX_PORT && self::validHost($parts[1]);
    }

    private static function validHost(string $host): bool
    {
        if (str_starts_with($host, '[')) {
            $address = substr($host, 1, -1);
            $packed = inet_pton($address);

            return false !== $packed && inet_ntop($packed) === $address;
        }
        if (false !== filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $packed = inet_pton($host);

            return false !== $packed && inet_ntop($packed) === $host;
        }

        return self::validDnsName($host);
    }

    private static function validDnsName(string $host): bool
    {
        if (\strlen($host) > self::MAX_NAME_BYTES) {
            return false;
        }
        $labels = explode('.', $host);
        $last = $labels[\count($labels) - 1];
        // A numeric or hexadecimal final label may be interpreted as a noncanonical IP address.
        if (1 === preg_match('/\A(?:[0-9]+|0x[0-9a-f]+)\z/', $last)) {
            return false;
        }

        return array_all($labels, static fn(string $label): bool => 1 === preg_match('/\A[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\z/', $label));
    }
}
