<?php

declare(strict_types=1);

use function pcov\collect;

use const pcov\inclusive;

use function pcov\start;
use function pcov\stop;
use function pcov\waiting;

/**
 * Prepended by ChildCoverage to a launcher process that a test starts while PHPUnit collects coverage. It
 * collects the line coverage of the process with PCOV and writes it to the file KCODE_TEST_COVERAGE names,
 * and prints nothing: what the process prints is what the test checks.
 */
(static function (): void {
    $file = getenv('KCODE_TEST_COVERAGE');
    if (false === $file || '' === $file || ! function_exists('pcov\start')) {
        return;
    }
    start();
    // A shutdown function registered by another one runs after all those the launcher registers.
    register_shutdown_function(static function () use ($file): void {
        register_shutdown_function(static function () use ($file): void {
            stop();

            try {
                file_put_contents($file, json_encode(collect(inclusive, waiting()), JSON_THROW_ON_ERROR));
            } catch (Throwable) {
                // The test then finds no coverage for this process; nothing may reach its output.
            }
        });
    });
})();
