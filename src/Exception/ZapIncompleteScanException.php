<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Runtime;

/**
 * ZAP did not finish the authorized scan.
 *
 * @internal
 */
final class ZapIncompleteScanException extends InvalidArgumentException implements Runtime
{
    private function __construct()
    {
        parent::__construct('ZAP did not complete its plan.', 9652);
    }

    public static function planDidNotComplete(): self
    {
        return new self();
    }
}
