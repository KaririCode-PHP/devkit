<?php

declare(strict_types=1);

namespace KaririCode\Devkit\ValueObject;

/**
 * Says why DevKit does not do what it was asked, in one line that a command prints. It repeats neither what a tool
 * wrote nor what a file holds.
 *
 * @internal
 */
final readonly class Refusal
{
    /** A path of at most 512 characters, each of which a terminal shows, on one line. */
    private const string SHOWABLE = '/\A[^\p{C}\p{Zl}\p{Zp}]{1,512}\z/u';

    public function __construct(public string $reason) {}

    /** The reason, followed by the path it is about when a terminal can show that path. */
    public static function about(string $reason, ?string $path): self
    {
        return new self(null !== $path && 1 === preg_match(self::SHOWABLE, $path) ? rtrim($reason, '.') . ': ' . $path : $reason);
    }
}
