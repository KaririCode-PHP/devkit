<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use JsonException;
use KaririCode\Devkit\Core\Decoded;
use KaririCode\Devkit\Exception\InvalidTrustedPolicyException;

/** The profile declaration, not a verdict on the portal's evidence. */
final readonly class PortalPolicy
{
    public const string PROFILE = 'documentation-portal';
    public const array CONTROLS = ['scope', 'content', 'examples', 'dependencies', 'security', 'build', 'browser', 'publication'];
    private const array FORMATS = ['astro', 'css', 'html', 'js', 'json', 'md', 'mdx', 'mjs', 'php', 'svg', 'ts', 'yaml', 'yml'];

    /**
     * @param list<string> $sourceFormats
     * @param array<string, string> $toolchain
     * @param list<string> $required
     */
    private function __construct(
        public string $repository,
        public string $projectRoot,
        public string $manifest,
        public string $lock,
        public array $sourceFormats,
        public string $output,
        public array $toolchain,
        public array $required,
    ) {}

    /** Parse only after the caller has checked the independent owner's digest. */
    public static function fromJson(string $bytes): self
    {
        try {
            $data = Decoded::map(json_decode($bytes, true, 16, JSON_THROW_ON_ERROR));
        } catch (JsonException $failure) {
            throw InvalidTrustedPolicyException::invalidJson($failure);
        }
        if (null === $data || '1.0' !== ($data['schema_version'] ?? null) || self::PROFILE !== ($data['profile'] ?? null)) {
            throw InvalidTrustedPolicyException::invalidDocument();
        }
        $policy = self::read($data);
        if (! hash_equals($policy->canonical(), $bytes)) {
            throw InvalidTrustedPolicyException::nonCanonicalDocument();
        }

        return $policy;
    }

    /** @param array<string, mixed> $data */
    private static function read(array $data): self
    {
        return new self(
            repository: self::repositoryName($data['repository'] ?? null),
            projectRoot: self::relative($data['project_root'] ?? null, true),
            manifest: self::relative($data['manifest'] ?? null),
            lock: self::relative($data['lock'] ?? null),
            sourceFormats: self::formats($data['source_formats'] ?? null),
            output: self::relative($data['output'] ?? null),
            toolchain: self::tools($data['toolchain'] ?? null),
            required: self::controls($data['required'] ?? null),
        )->consistent();
    }

    private static function repositoryName(mixed $value): string
    {
        $name = Decoded::string($value);
        if (null === $name || 1 !== preg_match('~\A[A-Za-z0-9_-][A-Za-z0-9_.-]{0,99}/[A-Za-z0-9_-][A-Za-z0-9_.-]{0,99}\z~', $name)) {
            throw InvalidTrustedPolicyException::invalidProperty();
        }

        return $name;
    }

    private static function relative(mixed $value, bool $root = false): string
    {
        $path = Decoded::string($value);
        if ($root && '.' === $path) {
            return $path;
        }
        if (null === $path || \strlen($path) > 4096 || 1 !== preg_match('~\A(?:[A-Za-z0-9._+@-]+/)*[A-Za-z0-9._+@-]+\z~', $path)
            || [] !== array_intersect(['.', '..', '.git'], explode('/', $path)) || str_starts_with($path, '-')) {
            throw InvalidTrustedPolicyException::invalidProperty();
        }

        return $path;
    }

    /** @return list<string> */
    private static function formats(mixed $value): array
    {
        $formats = self::uniqueList($value);
        if ([] !== array_diff($formats, self::FORMATS)) {
            throw InvalidTrustedPolicyException::invalidProperty();
        }

        return $formats;
    }

    /** @return list<string> */
    private static function controls(mixed $value): array
    {
        $controls = self::uniqueList($value);
        if ([] !== array_diff(self::CONTROLS, $controls)) {
            throw InvalidTrustedPolicyException::invalidProperty();
        }
        foreach ($controls as $control) {
            if (1 !== preg_match('/\A[a-z][a-z0-9-]{0,63}\z/', $control)) {
                throw InvalidTrustedPolicyException::invalidProperty();
            }
        }

        return $controls;
    }

    /** @return list<string> */
    private static function uniqueList(mixed $value): array
    {
        $list = Decoded::stringList($value);
        if (null === $list || [] === $list || \count($list) !== \count(array_unique($list))) {
            throw InvalidTrustedPolicyException::invalidProperty();
        }

        return $list;
    }

    /** @return array<string, string> */
    private static function tools(mixed $value): array
    {
        $tools = Decoded::stringMap($value);
        if (null === $tools || [] === $tools) {
            throw InvalidTrustedPolicyException::invalidProperty();
        }
        foreach ($tools as $id => $digest) {
            if (1 !== preg_match('/\A[a-z][a-z0-9-]{0,63}\z/', $id) || 1 !== preg_match('/\A[0-9a-f]{64}\z/', $digest)) {
                throw InvalidTrustedPolicyException::invalidProperty();
            }
        }

        return $tools;
    }

    private function consistent(): self
    {
        if (self::overlaps($this->manifest, $this->lock)
            || self::overlaps($this->manifest, $this->output)
            || self::overlaps($this->lock, $this->output)) {
            throw InvalidTrustedPolicyException::invalidProperty();
        }

        return $this;
    }

    private static function overlaps(string $first, string $second): bool
    {
        return $first === $second || str_starts_with($first, $second . '/') || str_starts_with($second, $first . '/');
    }

    private function canonical(): string
    {
        return json_encode([
            'schema_version' => '1.0',
            'profile' => self::PROFILE,
            'repository' => $this->repository,
            'project_root' => $this->projectRoot,
            'manifest' => $this->manifest,
            'lock' => $this->lock,
            'source_formats' => $this->sourceFormats,
            'output' => $this->output,
            'toolchain' => $this->toolchain,
            'required' => $this->required,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }
}
