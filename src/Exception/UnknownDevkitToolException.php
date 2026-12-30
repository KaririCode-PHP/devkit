<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use KaririCode\Contract\Exception\Configuration;
use KaririCode\Devkit\ValueObject\QualityTool;

/**
 * No tool of the devkit has the requested name.
 *
 * @internal
 */
final class UnknownDevkitToolException extends DevkitException implements Configuration
{
    private function __construct(public readonly QualityTool $tool)
    {
        parent::__construct('Unknown DevKit tool. Run kcode --help for the available tools.', 9914);
    }

    public static function notRegistered(QualityTool $tool): self
    {
        return new self($tool);
    }
}
