<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use KaririCode\Contract\Exception\Configuration;
use KaririCode\Devkit\ValueObject\ConfigurationValueShape;

/**
 * Raised when devkit.php overrides or generated configs are invalid.
 *
 * @since 1.0.0
 */
final class ConfigurationException extends DevkitException implements Configuration
{
    private function __construct(string $message)
    {
        parent::__construct($message, 9913);
    }

    /** @deprecated Use the factory for the specific invalid setting. */
    public static function invalidOverride(string $key, string $reason): self
    {
        return new self(\sprintf('Invalid devkit.php key "%s": %s', $key, $reason));
    }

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

    public static function requiresShape(string $key, ConfigurationValueShape $expected): self
    {
        return new self(\sprintf('Invalid devkit.php key "%s": Expected %s.', $key, $expected->value));
    }

    public static function typeMismatch(string $key, ConfigurationValueShape $expected, mixed $actual): self
    {
        return new self(\sprintf('Invalid devkit.php key "%s": Expected %s, got %s.', $key, $expected->value, \gettype($actual)));
    }
}
