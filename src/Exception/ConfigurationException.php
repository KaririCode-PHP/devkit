<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

/**
 * Lets a caller catch every mistake in the configuration of Devkit, whatever setting holds it.
 *
 * @internal
 */
abstract class ConfigurationException extends DevkitException {}
