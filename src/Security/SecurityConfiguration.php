<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use KaririCode\Devkit\Core\Decoded;
use KaririCode\Devkit\Exception\InvalidProviderSpecificationException;
use KaririCode\Devkit\Exception\InvalidSecurityConfigurationException;
use stdClass;

/**
 * Owner-supplied declarative configuration; no checkout discovery or merging.
 *
 * @internal
 */
final readonly class SecurityConfiguration
{
    /**
     * The path of a provider executable: absolute, at most 4,096 bytes, without a control character, an
     * empty segment or a `.` or `..` segment. The commands that take one check their option with it.
     */
    public const string EXECUTABLE_PATH = '~\A(?=[^\x00-\x1f\x7f]{1,4096}\z)(?:/(?!\.\.?(?:/|\z))[^/\x00-\x1f\x7f]+)+\z~';

    /**
     * @param list<string> $required
     * @param array<string, array{version: string, path: string, sha256: string, timeout_ms: int, output_bytes: int}> $providers
     */
    private function __construct(
        public array $required,
        public array $providers,
        public ?ComposerTransport $composerTransport,
    ) {}

    public static function fromJson(string $json): self
    {
        [$ids, $entries, $transport] = self::lists(self::decode($json));
        $providers = self::providers($entries);
        $required = self::required($ids, $providers);
        sort($required, SORT_STRING);
        ksort($providers, SORT_STRING);

        return new self($required, $providers, $transport);
    }

    /** The decoded document, once its size, its syntax and the uniqueness of its member names are checked. */
    private static function decode(string $json): mixed
    {
        if (\strlen($json) > 65_536) {
            throw InvalidSecurityConfigurationException::sizeExceeded();
        }

        if (! json_validate($json, 16)) {
            throw InvalidSecurityConfigurationException::invalidJson();
        }

        self::rejectDuplicateKeys($json);

        return json_decode($json, false, 16, JSON_THROW_ON_ERROR);
    }

    /**
     * The required ids and the provider entries of a supported envelope, not checked yet.
     * @return array{non-empty-array<mixed>, array<mixed>, ?ComposerTransport}
     */
    private static function lists(mixed $root): array
    {
        if (! $root instanceof stdClass) {
            throw InvalidSecurityConfigurationException::invalidEnvelope();
        }
        $transport = self::transport($root);
        if (! \is_array($root->required) || [] === $root->required || ! \is_array($root->providers) || \count($root->providers) > 64) {
            throw InvalidSecurityConfigurationException::invalidRequiredOrProviderList();
        }

        return [$root->required, $root->providers, $transport];
    }

    private static function transport(stdClass $root): ?ComposerTransport
    {
        $base = ['schema_version', 'required', 'providers'];
        $version = Decoded::string($root->schema_version ?? null);
        if ('1.0' === $version && self::hasKeys($root, $base)) {
            return null;
        }
        if ('1.1' === $version && self::hasKeys($root, [...$base, 'composer_transport'])) {
            return ComposerTransport::fromDecoded($root->composer_transport);
        }

        throw InvalidSecurityConfigurationException::invalidEnvelope();
    }

    /**
     * @param array<mixed> $entries
     * @return array<string, array{version: string, path: string, sha256: string, timeout_ms: int, output_bytes: int}> By provider id
     */
    private static function providers(array $entries): array
    {
        $providers = [];
        foreach (array_keys($entries) as $position) {
            [$id, $provider] = self::parseProvider($entries[$position]);
            if (isset($providers[$id])) {
                throw InvalidProviderSpecificationException::duplicateProvider();
            }
            $providers[$id] = $provider;
        }

        return $providers;
    }

    /**
     * @param array<mixed> $ids
     * @param array<string, mixed> $providers
     * @return list<string>
     */
    private static function required(array $ids, array $providers): array
    {
        $required = [];
        $seen = [];
        foreach ($ids as $id) {
            if (! \is_string($id) || ! isset($providers[$id]) || isset($seen[$id])) {
                throw InvalidSecurityConfigurationException::invalidRequiredProvider();
            }
            $seen[$id] = true;
            $required[] = $id;
        }

        return $required;
    }

    /**
     * @return array{string, array{version: string, path: string, sha256: string, timeout_ms: int, output_bytes: int}}
     */
    private static function parseProvider(mixed $entry): array
    {
        if (! $entry instanceof stdClass || ! self::hasKeys($entry, ['id', 'version', 'path', 'sha256', 'timeout_ms', 'output_bytes'])) {
            throw InvalidProviderSpecificationException::invalidProviderFields();
        }

        return [self::text($entry->id, '/\A[a-z][a-z0-9-]{0,63}\z/'), [
            'version' => self::text($entry->version, '/\A[A-Za-z0-9][A-Za-z0-9.+_-]{0,63}\z/'),
            'path' => self::executablePath($entry->path),
            'sha256' => self::text($entry->sha256, '/\A[0-9a-f]{64}\z/'),
            'timeout_ms' => self::limit($entry->timeout_ms, 300_000),
            'output_bytes' => self::limit($entry->output_bytes, 16_777_216),
        ]];
    }

    /**
     * A provider value that is text of the pattern.
     * @param non-empty-string $pattern
     */
    private static function text(mixed $value, string $pattern): string
    {
        if (! \is_string($value) || 1 !== preg_match($pattern, $value)) {
            throw InvalidProviderSpecificationException::invalidProviderText();
        }

        return $value;
    }

    /** A provider path: absolute, of at most 4096 bytes, without control characters or `.` and `..` segments. */
    private static function executablePath(mixed $value): string
    {
        if (! \is_string($value) || 1 !== preg_match(self::EXECUTABLE_PATH, $value)) {
            throw InvalidProviderSpecificationException::invalidExecutablePath();
        }

        return $value;
    }

    /** A provider limit: an integer from 1 to the maximum. */
    private static function limit(mixed $value, int $maximum): int
    {
        if (! \is_int($value) || $value < 1 || $value > $maximum) {
            throw InvalidProviderSpecificationException::invalidProviderLimit();
        }

        return $value;
    }

    /** @param list<string> $expected */
    private static function hasKeys(stdClass $object, array $expected): bool
    {
        $keys = array_keys(get_object_vars($object));
        sort($keys, SORT_STRING);
        sort($expected, SORT_STRING);

        return $keys === $expected;
    }

    /** JSON syntax has already been validated; reject duplicate decoded object names. */
    private static function rejectDuplicateKeys(string $json): void
    {
        $stack = [];
        $length = \strlen($json);
        for ($i = 0; $i < $length; ++$i) {
            $char = $json[$i];
            if ('{' === $char || '[' === $char) {
                $stack[] = [];
            } elseif ('}' === $char || ']' === $char) {
                array_pop($stack);
            } elseif ('"' === $char) {
                $start = $i;
                $i = self::closingQuote($json, $start);
                self::remember($stack, self::memberName($json, $start, $i));
            }
        }
    }

    /** Position of the quote that ends the string token opening at `$start`. */
    private static function closingQuote(string $json, int $start): int
    {
        $i = $start + 1;
        while ('"' !== $json[$i]) {
            if ('\\' === $json[$i]) {
                ++$i;
            }
            ++$i;
        }

        return $i;
    }

    /** The decoded name, marked with a colon, when the string token is a member name; null when it is a value. */
    private static function memberName(string $json, int $start, int $end): ?string
    {
        $next = $end + 1 + strspn($json, " \t\r\n", $end + 1);
        if (':' !== ($json[$next] ?? '')) {
            return null;
        }
        $decoded = json_decode(substr($json, $start, $end - $start + 1), false, 16, JSON_THROW_ON_ERROR);
        // The document was validated first, and a string token of valid JSON decodes to a string: this only narrows the type.
        if (! \is_string($decoded)) {
            throw InvalidSecurityConfigurationException::invalidProperty();
        }

        return ':' . $decoded;
    }

    /**
     * Records a member name in the innermost open object; a name it already holds is a duplicate.
     * @param array<int, array<string, true>> $stack The names of each open object or array, innermost last
     */
    private static function remember(array &$stack, ?string $name): void
    {
        if (null === $name) {
            return;
        }
        $index = \count($stack) - 1;
        if (isset($stack[$index][$name])) {
            throw InvalidSecurityConfigurationException::duplicateProperty();
        }
        $stack[$index][$name] = true;
    }
}
