<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

/**
 * Lets a caller catch every instruction measurement that could not complete.
 *
 * @internal
 */
abstract class PerformanceMeasurementException extends DevkitException {}
