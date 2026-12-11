<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

/**
 * Raised when an instruction count cannot be trusted: Valgrind or the workload failed, the run
 * left no runtime record, or PHP did not run in the mode it was asked for. Commands exit 2.
 */
final class PerformanceMeasurementException extends DevkitException {}
