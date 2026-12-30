<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * Names the GitHub repository of a KaririCode component, such as `KaririCode-PHP/devkit`, so that a check can ask
 * whether a project is the component its caller expects, without trusting what the project says about itself.
 *
 * @internal
 */
final readonly class ComponentRepository
{
    /** The Composer vendor the components are published under. */
    public const string VENDOR = 'kariricode';

    /** GitHub compares the names of repositories without their case. */
    private const string PATTERN = '~\AKaririCode-PHP/([a-z][a-z0-9-]*)\z~i';

    /**
     * @param string $name    The repository as its caller wrote it, `owner/name`
     * @param string $package The package it publishes
     */
    private function __construct(
        public string $name,
        private string $package,
    ) {}

    /** The repository a text names; null when the text is not the repository of a component. */
    public static function tryFrom(string $text): ?self
    {
        return 1 === preg_match(self::PATTERN, $text, $match)
            ? new self($text, self::VENDOR . '/' . strtolower($match[1]))
            : null;
    }

    /** Whether the name a composer.json gives its package is the one this repository publishes. */
    public function publishes(string $package): bool
    {
        return $this->package === $package;
    }
}
