<?php

declare(strict_types=1);

namespace KaririCode\Devkit\ValueObject;

/**
 * Says why DevKit does not do what it was asked, in one fixed sentence that a command prints. It repeats nothing a
 * tool, a file or an exception wrote.
 *
 * @internal
 */
final readonly class Refusal
{
    public function __construct(public string $reason) {}
}
