<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Quality;

use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;
use RuntimeException;

/**
 * A method of the signed exceptions, where it is and the score it keeps.
 *
 * @internal
 */
final readonly class TransportedMethod
{
    public function __construct(public string $path, public int $score) {}
}

/**
 * E-100: transport of the existing four signed Parser exceptions only.
 * No score or fingerprint originates from component configuration.
 *
 * @internal
 */
final readonly class LegacyCognitiveTransport
{
    public const string BASELINE = 'tools/complexity-baseline.json';

    /** The deepest nesting that is decoded. */
    private const int MAX_DEPTH = 64;

    /** The tolerance of the benchmark that the exceptions were signed with. */
    private const float SIGNED_TOLERANCE = 0.01;

    /** @param array<string, TransportedMethod> $accepted */
    private function __construct(private array $accepted) {}

    public static function load(string $root, string $manifest, string $lanes): self
    {
        $file = $root . '/' . self::BASELINE;
        if (! is_file($file)) {
            return new self([]);
        }
        $raw = self::bytes($file);
        $baseline = self::document($raw);
        if (! \array_key_exists('cognitive', $baseline)) {
            return new self([]);
        }

        self::exactPath($root, self::BASELINE);
        self::assertCanonical($raw);
        $entries = self::entries($baseline['cognitive']);
        if ($entries === []) {
            return new self([]);
        }

        $transport = self::transport(self::document(self::bytes($manifest)));
        self::assertProject($root, $transport, self::document(self::bytes($lanes)));

        return new self(self::validateEntries($root, $entries, $transport));
    }

    public function accepts(string $path, string $method, int $score): bool
    {
        $entry = $this->accepted[$method] ?? null;

        return null !== $entry && $score === $entry->score && realpath($path) === $entry->path;
    }

    /** @return list<string> */
    public function methods(): array
    {
        return array_keys($this->accepted);
    }

    private static function bytes(string $file): string
    {
        $bytes = @file_get_contents($file);
        if (false === $bytes) {
            throw new RuntimeException('E-100: required document unavailable.');
        }

        return $bytes;
    }

    /** @return array<array-key, mixed> */
    private static function document(string $bytes): array
    {
        return self::map(json_decode($bytes, true, self::MAX_DEPTH, JSON_THROW_ON_ERROR));
    }

    /** @return array<array-key, mixed> */
    private static function map(mixed $value): array
    {
        if (! \is_array($value)) {
            throw new RuntimeException('E-100: invalid document.');
        }

        return $value;
    }

    private static function assertCanonical(string $raw): void
    {
        // The committed JSON may be indented, but must use canonical string
        // escaping. A duplicate object key cannot survive this round trip.
        $compact = preg_replace('~"(?:[^"\\\\]|\\\\.)*"(*SKIP)(*F)|\\s+~s', '', $raw);
        $encoded = json_encode(json_decode($raw, false, self::MAX_DEPTH, JSON_THROW_ON_ERROR), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($compact !== $encoded) {
            throw new RuntimeException('E-100: baseline has duplicate keys or noncanonical JSON encoding.');
        }
    }

    /** @return list<array<array-key, mixed>> */
    private static function entries(mixed $value): array
    {
        $entries = self::map($value);
        if (! array_is_list($entries)) {
            throw new RuntimeException('E-100: cognitive entries must be a list.');
        }

        return array_map(self::map(...), $entries);
    }

    /** @param array<array-key, mixed> $manifest
     * @return array<array-key, mixed>
     */
    private static function transport(array $manifest): array
    {
        $rules = self::map($manifest['rules'] ?? null);
        $complexity = self::map($rules['complexity'] ?? null);

        return self::map($complexity['legacyCognitiveTransport'] ?? null);
    }

    /** @param array<array-key, mixed> $transport
     * @param array<array-key, mixed> $lanes
     */
    private static function assertProject(string $root, array $transport, array $lanes): void
    {
        $composerRaw = self::bytes(self::exactPath($root, 'composer.json'));
        $composer = self::document($composerRaw);
        if (($composer['name'] ?? null) !== 'kariricode/parser' || ($transport['package'] ?? null) !== 'kariricode/parser') {
            throw new RuntimeException('E-100: transport belongs exclusively to kariricode/parser.');
        }
        self::assertLane($transport, $lanes);
        self::assertDigest($root, $transport['workload'] ?? null, $transport['workloadSha256'] ?? null);
        self::assertDigest($root, $transport['baseline'] ?? null, $transport['baselineSha256'] ?? null);
        self::exactPath($root, 'docs/ADR/ADR-021-performance-locks.md');
    }

    /** @param array<array-key, mixed> $transport
     * @param array<array-key, mixed> $lanes
     */
    private static function assertLane(array $transport, array $lanes): void
    {
        $expected = [
            'script' => $transport['workload'] ?? null,
            'arguments' => [],
            'warmup' => 1,
            'reference' => null,
            'baseline' => $transport['baseline'] ?? null,
            'tolerance' => self::SIGNED_TOLERANCE,
        ];
        if (($lanes['legacy'] ?? null) !== $expected || ! \array_key_exists('problem', $lanes) || $lanes['problem'] !== null) {
            throw new RuntimeException('E-100: historical benchmark configuration changed.');
        }
        if (! \in_array('parser-nikic/opcache', self::map($lanes['lanes'] ?? null), true)) {
            throw new RuntimeException('E-100: historical benchmark lane is missing.');
        }
    }

    private static function assertDigest(string $root, mixed $relative, mixed $digest): void
    {
        if (! \is_string($relative) || ! \is_string($digest)) {
            throw new RuntimeException('E-100: invalid historical provenance.');
        }
        $path = self::exactPath($root, $relative);
        if (@hash_file('sha256', $path) !== $digest) {
            throw new RuntimeException('E-100: historical artifact changed.');
        }
    }

    private static function exactPath(string $root, string $relative): string
    {
        $path = $root . '/' . $relative;
        if (realpath($path) !== $path || ! is_file($path)) {
            throw new RuntimeException('E-100: historical path missing or ambiguous.');
        }

        return $path;
    }

    /** @param list<array<array-key, mixed>> $entries
     * @param array<array-key, mixed> $transport
     * @return array<string, TransportedMethod>
     */
    private static function validateEntries(string $root, array $entries, array $transport): array
    {
        $methods = self::map($transport['methods'] ?? null);
        $accepted = [];
        foreach ($entries as $entry) {
            $method = self::method($entry, $transport);
            if (isset($accepted[$method]) || ! isset($methods[$method])) {
                throw new RuntimeException('E-100: duplicate or unknown method.');
            }
            $accepted[$method] = self::validateMethod($root, $method, self::map($methods[$method]));
        }

        return $accepted;
    }

    /** @param array<array-key, mixed> $entry
     * @param array<array-key, mixed> $transport
     */
    private static function method(array $entry, array $transport): string
    {
        $expected = ['method', 'count', 'reason', 'adr', 'rationale'];
        $keys = array_keys($entry);
        sort($expected);
        sort($keys);
        if ($keys !== $expected || $entry['count'] !== ($transport['count'] ?? null) || $entry['reason'] !== ($transport['reason'] ?? null)) {
            throw new RuntimeException('E-100: invalid activation row.');
        }
        if ($entry['adr'] !== 'ADR-021' || ! \is_string($entry['rationale']) || trim($entry['rationale']) === '') {
            throw new RuntimeException('E-100: historical rationale is required.');
        }

        return \is_string($entry['method']) ? $entry['method'] : throw new RuntimeException('E-100: invalid method identity.');
    }

    /** @param array<array-key, mixed> $reference */
    private static function validateMethod(string $root, string $identity, array $reference): TransportedMethod
    {
        $relative = $reference['path'] ?? null;
        $ceiling = $reference['referenceCeiling'] ?? null;
        if (! \is_string($relative) || ! \is_int($ceiling) || $ceiling <= CognitiveComplexity::LIMIT) {
            throw new RuntimeException('E-100: invalid reference row.');
        }
        $path = self::exactPath($root, $relative);
        $bytes = self::bytes($path);
        $method = self::findMethod($bytes, $identity);
        $fingerprint = hash('sha256', substr($bytes, $method->getStartFilePos(), $method->getEndFilePos() - $method->getStartFilePos() + 1));
        $score = new CognitiveComplexity()->score($method);
        if ($fingerprint !== ($reference['methodSha256'] ?? null) || $score !== $ceiling) {
            throw new RuntimeException('E-100: method fingerprint or reference score changed: ' . $identity);
        }

        return new TransportedMethod($path, $score);
    }

    private static function findMethod(string $bytes, string $identity): ClassMethod
    {
        $ast = new ParserFactory()->createForHostVersion()->parse($bytes) ?? [];
        $ast = new NodeTraverser(new NameResolver())->traverse($ast);
        $found = [];
        foreach (new NodeFinder()->findInstanceOf($ast, ClassLike::class) as $type) {
            foreach ($type->getMethods() as $method) {
                if (isset($type->namespacedName) && $type->namespacedName->toString() . '::' . $method->name->toString() === $identity) {
                    $found[] = $method;
                }
            }
        }
        if (\count($found) !== 1) {
            throw new RuntimeException('E-100: method absent or ambiguous: ' . $identity);
        }

        return $found[0];
    }
}
