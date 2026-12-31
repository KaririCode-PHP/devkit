<?php

declare(strict_types=1);

use function pcov\collect;

use const pcov\inclusive;

use function pcov\start;
use function pcov\stop;
use function pcov\waiting;

/**
 * Prepended by ChildCoverage to a launcher process that a test starts while PHPUnit collects coverage. It
 * collects PCOV line coverage or Xdebug line, branch and path coverage and writes it to KCODE_TEST_COVERAGE,
 * and prints nothing: what the process prints is what the test checks.
 */
(static function (): void {
    $file = getenv('KCODE_TEST_COVERAGE');
    if (false === $file || '' === $file) {
        return;
    }
    if ('1' === getenv('KCODE_TEST_BRANCH_COVERAGE')) {
        xdebug_set_filter(XDEBUG_FILTER_CODE_COVERAGE, XDEBUG_PATH_INCLUDE, [dirname(__DIR__, 3) . '/src/']);
        xdebug_start_code_coverage(XDEBUG_CC_UNUSED | XDEBUG_CC_DEAD_CODE | XDEBUG_CC_BRANCH_CHECK);
        register_shutdown_function(static function () use ($file): void {
            register_shutdown_function(static function () use ($file): void {
                file_put_contents($file, json_encode(xdebug_get_code_coverage(), JSON_THROW_ON_ERROR));
                xdebug_stop_code_coverage();
            });
        });

        return;
    }
    if (! function_exists('pcov\start')) {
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
