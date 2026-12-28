<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use KaririCode\Contract\Exception\Configuration;
use KaririCode\Devkit\ValueObject\ConfigurationValueShape;
use Override;

/**
 * Raised when an override of devkit.php, an on/off environment variable or a generated config is invalid.
 *
 * @since 1.0.0
 */
final class InvalidDevkitConfigurationException extends ConfigurationException implements Configuration
{
    private function __construct(string $message)
    {
        parent::__construct($message, 9913);
    }

    #[Override]
    public static function fileNotReadable(string $path): self
    {
        return new self(\sprintf('Configuration file not readable: %s', $path));
    }

    public static function configurationMustReturnArray(): self
    {
        return new self('Invalid devkit.php key "devkit.php": Must return an array.');
    }

    public static function expectedQualityProfile(): self
    {
        return new self('Invalid devkit.php key "quality_profile": Expected generic or kariricode.');
    }

    /** An on/off environment variable that holds neither. The message never repeats the value. */
    public static function expectedSwitch(string $variable): self
    {
        return new self(\sprintf('Invalid %s: Expected 1, true, yes, on, 0, false, no or off.', $variable));
    }

    public static function requiresShape(string $key, ConfigurationValueShape $expected): self
    {
        return new self(\sprintf('Invalid devkit.php key "%s": Expected %s.', $key, $expected->value));
    }

    public static function typeMismatch(string $key, ConfigurationValueShape $expected, mixed $actual): self
    {
        return new self(\sprintf('Invalid devkit.php key "%s": Expected %s, got %s.', $key, $expected->value, \gettype($actual)));
    }
}
