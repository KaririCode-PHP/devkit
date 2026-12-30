<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

use KaririCode\Devkit\Core\DigestFormat;
use KaririCode\Devkit\Exception\InvalidPerformanceFindingException;

/**
 * One finding of `kcode perf:audit` (schema 1.0): the rule, the file relative to the project root,
 * the line and the occurrence of the rule on that line. It carries no excerpt of the source.
 *
 * @internal
 */
final readonly class PerformanceFinding
{
    public function __construct(
        public PerformanceRule $rule,
        public string $subject,
        public int $line,
        public int $occurrence,
        public string $providerVersion,
        public string $providerSha256,
    ) {
        self::subject($subject);
        self::positive($line);
        self::positive($occurrence);
        self::text($providerVersion, '/\A[A-Za-z0-9][A-Za-z0-9._+-]{0,63}\z/');
        self::text($providerSha256, DigestFormat::SHA256);
    }

    /** The key of the finding in a baseline: rule, file, line and occurrence. */
    public function baselineKey(): string
    {
        return \sprintf('%s:%s:%d:%d', $this->rule->value, $this->subject, $this->line, $this->occurrence);
    }

    /** The file as a relative URI reference, each segment percent-encoded, as SARIF locates an artifact. */
    public function uri(): string
    {
        return implode('/', array_map(rawurlencode(...), explode('/', $this->subject)));
    }

    /** The SHA-256 of the finding's identity, which a new version of the scanner does not change. */
    public function fingerprint(): string
    {
        return hash('sha256', $this->baselineKey());
    }

    /** A path relative to the project root: UTF-8 without a control character, and no segment that is empty, `.` or `..`. */
    private static function subject(string $path): void
    {
        if (\strlen($path) > PerformanceSettings::MAX_PATH_BYTES || 1 !== preg_match('/\A\P{Cc}+\z/u', $path) || [] !== array_intersect(explode('/', $path), ['', '.', '..'])) {
            throw InvalidPerformanceFindingException::invalidFile();
        }
    }

    private static function positive(int $value): void
    {
        if ($value < 1) {
            throw InvalidPerformanceFindingException::invalidPosition();
        }
    }

    /** @param non-empty-string $pattern */
    private static function text(string $value, string $pattern): void
    {
        if (1 !== preg_match($pattern, $value)) {
            throw InvalidPerformanceFindingException::invalidField();
        }
    }
}
