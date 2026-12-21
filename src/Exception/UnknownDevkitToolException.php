<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use KaririCode\Contract\Exception\Configuration;

final class UnknownDevkitToolException extends DevkitException implements Configuration
{
    private function __construct(public readonly string $tool)
    {
        parent::__construct('Unknown DevKit tool. Run kcode --help for the available tools.', 9914);
    }

    public static function notRegistered(string $tool): self
    {
        return new self($tool);
    }
}
