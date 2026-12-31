<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use KaririCode\Devkit\ValueObject\Sha256;

/**
 * The one application an active scan was asked for: an HTTP origin on the loopback interface of this host.
 * Nothing else can be selected, so no option value and no name resolution can point a scan at another machine.
 *
 * @internal
 */
final readonly class LoopbackTarget
{
    public const int MAX_PORT = 65_535;

    /** The first port that a process without privileges may listen on. */
    private const int MIN_PORT = 1024;

    /** The highest value of each part of an IPv4 address. */
    private const int MAX_OCTET = 255;

    /** `http://127.x.y.z:<port>`: decimal octets and port without leading zeros; no path, query or user. */
    private const string ORIGIN = '~\Ahttp://127((?:\.(?:0|[1-9][0-9]{0,2})){3}):([1-9][0-9]{3,4})\z~';

    /**
     * @param string $origin The origin as it was given, such as `http://127.0.0.1:8080`
     * @param int<1024, 65535> $port Its port
     * @param Sha256 $sha256 Digest of the origin, which the evidence of its scan is bound to
     */
    private function __construct(public string $origin, public int $port, public Sha256 $sha256) {}

    /**
     * Null when the value is not the origin of a loopback address with an explicit port from 1024 to 65535.
     * A lower port is refused with the rest: a scanner writes the default port 80 in another form, and a
     * disposable application needs no privileged port.
     */
    public static function fromOrigin(string $origin): ?self
    {
        if (1 !== preg_match(self::ORIGIN, $origin, $match)) {
            return null;
        }
        $port = (int) $match[2];
        if ($port < self::MIN_PORT || $port > self::MAX_PORT) {
            return null;
        }
        foreach (explode('.', substr($match[1], 1)) as $octet) {
            if ((int) $octet > self::MAX_OCTET) {
                return null;
            }
        }

        return new self($origin, $port, Sha256::of($origin));
    }

    /** Whether a URL belongs to this origin: the origin itself, or a path or a query under it. */
    public function holds(string $url): bool
    {
        return $url === $this->origin || str_starts_with($url, $this->origin . '/') || str_starts_with($url, $this->origin . '?');
    }

    /**
     * The path of a URL of this origin, without its query: `/` for the origin itself.
     * Null when the URL belongs to another origin.
     */
    public function path(string $url): ?string
    {
        if (! $this->holds($url)) {
            return null;
        }
        $path = substr($url, \strlen($this->origin));
        $path = substr($path, 0, strcspn($path, '?#'));

        return '' === $path ? '/' : $path;
    }
}
