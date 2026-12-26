<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use KaririCode\Devkit\Exception\InvalidTrustedPolicyException;

/** Resolves only declared paths. Does not inventory files or verify admission evidence. */
final readonly class PortalScope
{
    private function __construct(
        public PortalPolicy $policy,
        public string $ownerDigest,
        public string $checkout,
        public string $root,
        public string $manifest,
        public string $lock,
        public string $output,
    ) {}

    /**
     * The repository identity and canonical checkout path are supplied by the trusted caller,
     * not inferred from the candidate's manifest, configuration or absence of composer.json.
     */
    public static function resolve(string $bytes, string $expectedDigest, string $checkout, string $repository): self
    {
        $policy = TrustedPolicyLoader::portal($bytes, $expectedDigest);
        clearstatcache(true);
        if ($repository !== $policy->repository || ! is_dir($checkout) || realpath($checkout) !== $checkout) {
            throw InvalidTrustedPolicyException::invalidProperty();
        }
        $root = '.' === $policy->projectRoot ? $checkout : $checkout . '/' . $policy->projectRoot;
        if (! is_dir($root) || realpath($root) !== $root) {
            throw InvalidTrustedPolicyException::invalidProperty();
        }

        return new self(
            policy: $policy,
            ownerDigest: $expectedDigest,
            checkout: $checkout,
            root: $root,
            manifest: self::file($root, $policy->manifest),
            lock: self::file($root, $policy->lock),
            output: self::outputPath($root, $policy->output),
        );
    }

    private static function file(string $root, string $relative): string
    {
        $path = $root . '/' . $relative;
        $status = @lstat($path);
        if (false === $status || 0o100000 !== ($status['mode'] & 0o170000) || 1 !== $status['nlink']
            || realpath($path) !== $path || ! is_readable($path)) {
            throw InvalidTrustedPolicyException::invalidProperty();
        }

        return $path;
    }

    private static function outputPath(string $root, string $relative): string
    {
        $path = $root;
        foreach (explode('/', $relative) as $segment) {
            $path .= '/' . $segment;
            if (is_link($path) || (file_exists($path) && (! is_dir($path) || realpath($path) !== $path))) {
                throw InvalidTrustedPolicyException::invalidProperty();
            }
        }

        return $path;
    }
}
