<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use KaririCode\Devkit\Core\Decoded;
use KaririCode\Devkit\Exception\InvalidProviderSpecificationException;
use KaririCode\Devkit\Exception\InvalidSecurityConfigurationException;
use KaririCode\Devkit\ValueObject\Sha256;
use KaririCode\Devkit\ValueObject\ToolVersion;
use stdClass;

/**
 * Holds the providers an owner approves for the scans of a project, each with its pin, and the ones a scan requires. It
 * is read from the one document the owner gives: nothing in the scanned project adds to it or changes it.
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

    /** The version of a configuration, and the one of a configuration that also says how a Composer audit reaches the advisories. */
    public const string VERSION = '1.0';
    public const string VERSION_WITH_TRANSPORT = '1.1';

    /** The most providers one scan may have, which is also the most reports its evidence may hold. */
    public const int MAX_PROVIDERS = 64;

    /** The deepest nesting that is decoded; the schema needs three levels. */
    private const int DEPTH = 16;

    /**
     * @param list<string> $required The ids of the providers that have to complete, in byte order
     * @param array<string, ConfiguredProvider> $providers By id, in byte order
     */
    private function __construct(
        public array $required,
        public array $providers,
        public ?ComposerTransport $composerTransport,
    ) {}

    public static function fromJson(string $json): self
    {
        $root = self::decode($json);
        $transport = self::transport($root);
        if (! \is_array($root->required) || [] === $root->required || ! \is_array($root->providers) || \count($root->providers) > self::MAX_PROVIDERS) {
            throw InvalidSecurityConfigurationException::invalidRequiredOrProviderList();
        }
        $providers = self::providers($root->providers);
        $required = self::required($root->required, $providers);
        sort($required, SORT_STRING);
        ksort($providers, SORT_STRING);

        return new self($required, $providers, $transport);
    }

    /** The decoded document, once its size, its syntax, the uniqueness of its member names and its type are checked. */
    private static function decode(string $json): stdClass
    {
        if (\strlen($json) > TrustedPolicyLoader::MAX_BYTES) {
            throw InvalidSecurityConfigurationException::sizeExceeded();
        }

        if (! json_validate($json, self::DEPTH)) {
            throw InvalidSecurityConfigurationException::invalidJson();
        }

        self::rejectDuplicateKeys($json);

        return Decoded::object(json_decode($json, false, self::DEPTH, JSON_THROW_ON_ERROR)) ?? throw InvalidSecurityConfigurationException::invalidEnvelope();
    }

    /** The transport of configuration 1.1, null in 1.0; any other version or set of members is refused. */
    private static function transport(stdClass $root): ?ComposerTransport
    {
        $base = ['schema_version', 'required', 'providers'];
        $version = Decoded::string($root->schema_version ?? null);
        if (self::VERSION === $version && self::hasKeys($root, $base)) {
            return null;
        }
        if (self::VERSION_WITH_TRANSPORT === $version && self::hasKeys($root, [...$base, 'composer_transport'])) {
            return ComposerTransport::fromDecoded($root->composer_transport);
        }

        throw InvalidSecurityConfigurationException::invalidEnvelope();
    }

    /**
     * @param array<mixed> $entries
     * @return array<string, ConfiguredProvider> By provider id
     */
    private static function providers(array $entries): array
    {
        $providers = [];
        foreach (array_keys($entries) as $position) {
            $provider = self::provider($entries[$position]);
            if (isset($providers[$provider->id])) {
                throw InvalidProviderSpecificationException::duplicateProvider();
            }
            $providers[$provider->id] = $provider;
        }

        return $providers;
    }

    /**
     * @param array<mixed> $ids
     * @param array<string, ConfiguredProvider> $providers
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

    private static function provider(mixed $entry): ConfiguredProvider
    {
        if (! $entry instanceof stdClass || ! self::hasKeys($entry, ['id', 'version', 'path', 'sha256', 'timeout_ms', 'output_bytes'])) {
            throw InvalidProviderSpecificationException::invalidProviderFields();
        }

        return new ConfiguredProvider(
            self::id($entry->id),
            self::version($entry->version),
            new ProviderPin(
                self::executablePath($entry->path),
                self::digest($entry->sha256),
                new ExecutionBudget(self::limit($entry->timeout_ms, ExecutionBudget::MAX_TIMEOUT_MS), self::limit($entry->output_bytes, ExecutionBudget::MAX_OUTPUT_BYTES)),
            ),
        );
    }

    private static function id(mixed $value): string
    {
        if (! \is_string($value) || 1 !== preg_match(ConfiguredProvider::ID, $value)) {
            throw InvalidProviderSpecificationException::invalidProviderText();
        }

        return $value;
    }

    private static function version(mixed $value): ToolVersion
    {
        return (\is_string($value) ? ToolVersion::tryFrom($value) : null) ?? throw InvalidProviderSpecificationException::invalidProviderText();
    }

    private static function digest(mixed $value): Sha256
    {
        return (\is_string($value) ? Sha256::tryFrom($value) : null) ?? throw InvalidProviderSpecificationException::invalidProviderText();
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
        $decoded = json_decode(substr($json, $start, $end - $start + 1), false, self::DEPTH, JSON_THROW_ON_ERROR);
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
