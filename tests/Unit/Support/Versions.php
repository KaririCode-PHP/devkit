<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Support;

use KaririCode\Devkit\ValueObject\ToolVersion;
use LogicException;

/** Gives a test the version that a text names. */
final class Versions
{
    public static function of(string $text): ToolVersion
    {
        return ToolVersion::tryFrom($text) ?? throw new LogicException('Not a version: ' . $text);
    }
}
