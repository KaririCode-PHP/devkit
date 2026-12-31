<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

/**
 * Names a finding of the performance audit that a reviewer accepted, as an entry of the audit baseline does: by the key
 * of the finding. A value always holds the key of a finding, and the file that the key names.
 *
 * @internal
 */
final readonly class AcceptedFinding
{
    /** A key: rule, file, line and occurrence; the file is the first group. */
    private const string KEY = '/\AKC-PERF-\d{3}:(.+):[1-9]\d*:[1-9]\d*\z/s';

    private function __construct(
        public string $key,
        public string $subject,
    ) {}

    /** The entry a baseline writes; null when the key names no finding or the reason for accepting it is blank. */
    public static function tryFrom(string $key, string $reason): ?self
    {
        return '' !== trim($reason) && 1 === preg_match(self::KEY, $key, $match) ? new self($key, $match[1]) : null;
    }
}
