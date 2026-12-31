<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * Records how one check of a project against the specification ended, with the message that says why.
 *
 * @internal
 */
final readonly class SpecificationResult
{
    private function __construct(
        public string $check,
        public SpecificationStatus $status,
        public string $message,
    ) {}

    public static function passed(string $check, string $message): self
    {
        return new self($check, SpecificationStatus::Passed, $message);
    }

    public static function warning(string $check, string $message): self
    {
        return new self($check, SpecificationStatus::Warning, $message);
    }

    public static function failed(string $check, string $message): self
    {
        return new self($check, SpecificationStatus::Failed, $message);
    }

    public static function incomplete(string $check, string $message): self
    {
        return new self($check, SpecificationStatus::Incomplete, $message);
    }
}
