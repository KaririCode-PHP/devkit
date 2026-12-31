<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use const E_NOTICE;
use const STDERR;
use const STDOUT;

/**
 * Decides whether kcode may go on, before the autoloader or a file of the project is loaded: untrusted mode refuses
 * every command but `security:doctor`.
 *
 * Untrusted mode is a refusal boundary, not a sandbox or scanner. This file must have no dependencies or
 * project-dependent initialization.
 *
 * @internal
 */
final readonly class StartupTrust
{
    /** How the notice of fwrite() names a pipe whose reader is gone (EPIPE). */
    private const string BROKEN_PIPE = 'errno=32 ';

    /** @param list<string> $argv */
    public static function intercept(array $argv, string|false $environment): ?int
    {
        if (! \in_array($environment, [false, '', '0', '1'], true)) {
            fwrite(STDERR, "Invalid KCODE_UNTRUSTED; expected 0 or 1.\n");

            return 2;
        }

        $untrusted = '1' === $environment;
        $arguments = [];
        $parsing = true;

        foreach (\array_slice($argv, 1) as $argument) {
            if ($parsing && '--' === $argument) {
                $parsing = false;
            }

            if ($parsing && '--untrusted' === $argument) {
                $untrusted = true;

                continue;
            }

            $arguments[] = $argument;
        }

        if (['security:doctor'] === $arguments) {
            $mode = $untrusted ? 'untrusted' : 'legacy-trusted';
            // TerminalOutput does this for every other command, and no other file is loaded yet.
            set_error_handler(static fn(int $level, string $message): bool => str_contains($message, self::BROKEN_PIPE), E_NOTICE);
            fwrite(STDOUT, \sprintf(
                "Trust mode: %s\nProject execution: not performed\nSecurity checks: not performed\n",
                $mode,
            ));
            restore_error_handler();

            return 0;
        }

        if ($untrusted) {
            fwrite(STDERR, "Untrusted mode refuses project commands. Only security:doctor is available.\n");

            return 2;
        }

        return null;
    }
}
