<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use KaririCode\Devkit\Core\Decoded;

/**
 * Classifies three exact, independently verified public Valkey provenance
 * values after the scanner report has been validated (ADR-041).
 * No project-supplied ignore, general digest pattern or other rule applies.
 *
 * @internal
 */
final readonly class PublicValkeyProvenance
{
    /** The rule of the scanner that takes these values for keys. */
    private const string RULE = 'generic-api-key';

    /** The largest source file that is looked into: 8 MiB. */
    private const int SOURCE_BYTES = 8_388_608;

    private const int MANIFEST_BYTES = 65_536;

    /** The deepest nesting that is decoded. */
    private const int MAX_DEPTH = 16;

    /** The one project that holds the values. */
    private const string PROJECT = 'kariricode/redis';

    /** @param PublicProvenanceRecord|null $record Null when there is no verified record: no value is public then */
    public function __construct(private ?PublicProvenanceRecord $record) {}

    /** The provenance this DevKit release ships. */
    public static function shipped(): self
    {
        return new self(PublicProvenanceReader::read());
    }

    /** Whether the finding is one of the public values, in the project that `$root` holds. */
    public function contains(string $root, SecurityFinding $finding): bool
    {
        return self::RULE === $finding->rule && $this->record instanceof PublicProvenanceRecord && self::isRedis($root, $this->record->manifestSha256)
            && array_any($this->record->occurrences, static fn(PublicOccurrence $occurrence): bool => self::matches($root, $finding, $occurrence));
    }

    /** Whether the finding is this occurrence, in the exact file and on the exact line it was verified in. */
    private static function matches(string $root, SecurityFinding $finding, PublicOccurrence $expected): bool
    {
        if ($finding->subject !== $expected->path || $finding->line !== $expected->line || $finding->occurrence !== $expected->position) {
            return false;
        }
        $source = self::read($root . '/' . $expected->path, self::SOURCE_BYTES);

        return null !== $source && self::hasDigest($source, $expected->sourceSha256) && $expected->text === self::lineAt($source, $expected->line);
    }

    private static function lineAt(string $source, int $number): ?string
    {
        $start = 0;
        for ($line = 1; $line < $number; ++$line) {
            $next = strpos($source, "\n", $start);
            if (false === $next) {
                return null;
            }
            $start = $next + 1;
        }

        $end = strpos($source, "\n", $start);

        return false === $end ? substr($source, $start) : substr($source, $start, $end - $start);
    }

    private static function isRedis(string $root, string $digest): bool
    {
        $bytes = self::read($root . '/composer.json', self::MANIFEST_BYTES);
        if (null === $bytes || ! self::hasDigest($bytes, $digest)) {
            return false;
        }

        return self::PROJECT === (Decoded::object(json_decode($bytes, false, self::MAX_DEPTH))->name ?? null);
    }

    private static function hasDigest(string $bytes, string $digest): bool
    {
        return hash_equals($digest, hash('sha256', $bytes));
    }

    /** @param int<1, 8388608> $maximum */
    private static function read(string $path, int $maximum): ?string
    {
        if (! is_file($path) || is_link($path) || realpath($path) !== $path) {
            return null;
        }

        $bytes = @file_get_contents($path, length: $maximum + 1);

        return false !== $bytes && \strlen($bytes) <= $maximum ? $bytes : null;
    }
}
