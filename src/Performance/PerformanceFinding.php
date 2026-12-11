<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

use InvalidArgumentException;

/**
 * One finding of `kcode perf:audit` (schema 1.0): the rule, the file relative to the project root,
 * the line and the occurrence of the rule on that line. It carries no excerpt of the source.
 */
final readonly class PerformanceFinding
{
    private const array KEYS = ['line', 'occurrence', 'provider', 'provider_sha256', 'provider_version', 'rule', 'schema_version', 'subject'];

    private function __construct(
        public PerformanceRule $rule,
        public string $subject,
        public int $line,
        public int $occurrence,
        public string $providerVersion,
        public string $providerSha256,
    ) {}

    /** @param array<array-key, mixed> $input A record the scanner printed */
    public static function fromArray(array $input): self
    {
        ksort($input, SORT_STRING);
        if (array_keys($input) !== self::KEYS || '1.0' !== $input['schema_version'] || 'devkit-perf-audit' !== $input['provider']) {
            throw new InvalidArgumentException('Invalid performance finding envelope.');
        }

        return new self(
            PerformanceRule::tryFrom(\is_string($input['rule']) ? $input['rule'] : '') ?? throw new InvalidArgumentException('Unknown performance rule.'),
            self::subject($input['subject']),
            self::positive($input['line']),
            self::positive($input['occurrence']),
            self::text($input['provider_version'], '/\A[A-Za-z0-9][A-Za-z0-9._+-]{0,63}\z/'),
            self::text($input['provider_sha256'], '/\A[0-9a-f]{64}\z/'),
        );
    }

    /** @return array{schema_version: string, provider: string, provider_version: string, provider_sha256: string, rule: string, subject: string, line: int, occurrence: int} */
    public function toArray(): array
    {
        return [
            'schema_version' => '1.0',
            'provider' => 'devkit-perf-audit',
            'provider_version' => $this->providerVersion,
            'provider_sha256' => $this->providerSha256,
            'rule' => $this->rule->value,
            'subject' => $this->subject,
            'line' => $this->line,
            'occurrence' => $this->occurrence,
        ];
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
    private static function subject(mixed $subject): string
    {
        $path = \is_string($subject) ? $subject : '';
        if (\strlen($path) > 1024 || 1 !== preg_match('/\A\P{Cc}+\z/u', $path) || [] !== array_intersect(explode('/', $path), ['', '.', '..'])) {
            throw new InvalidArgumentException('Invalid performance finding file.');
        }

        return $path;
    }

    private static function positive(mixed $value): int
    {
        return \is_int($value) && $value >= 1 ? $value : throw new InvalidArgumentException('Invalid performance finding position.');
    }

    /** @param non-empty-string $pattern */
    private static function text(mixed $value, string $pattern): string
    {
        return \is_string($value) && 1 === preg_match($pattern, $value) ? $value : throw new InvalidArgumentException('Invalid performance finding field.');
    }
}
