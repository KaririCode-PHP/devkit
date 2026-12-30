<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

use KaririCode\Devkit\Exception\InvalidPerformanceFindingException;
use KaririCode\Devkit\ValueObject\Sha256;

/**
 * Tells where the performance scanner found a loop that a rule flags: the file relative to the project root, the line
 * and the occurrence of the rule on that line. It carries no excerpt of the source.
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
        public Sha256 $providerSha256,
    ) {
        self::subject($subject);
        self::positive($line);
        self::positive($occurrence);
        self::version($providerVersion);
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

    /** The digest of the finding's identity, which a new version of the scanner does not change. */
    public function fingerprint(): Sha256
    {
        return Sha256::of($this->baselineKey());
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

    private static function version(string $value): void
    {
        if (1 !== preg_match('/\A[A-Za-z0-9][A-Za-z0-9._+-]{0,63}\z/', $value)) {
            throw InvalidPerformanceFindingException::invalidField();
        }
    }
}
