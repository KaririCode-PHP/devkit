<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Support;

/** Collects the warnings of PHP that a user of kcode would see: those the code did not silence. */
trait SeesWarnings
{
    /** @return list<string> */
    private function warningsOf(callable $call): array
    {
        $warnings = [];
        set_error_handler(static function (int $level, string $message) use (&$warnings): bool {
            if (0 !== ($level & error_reporting())) {
                $warnings[] = $message;
            }

            return true;
        });

        try {
            $call();
        } finally {
            restore_error_handler();
        }

        return $warnings;
    }
}
