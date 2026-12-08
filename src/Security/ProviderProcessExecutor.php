<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

interface ProviderProcessExecutor
{
    /**
     * @param non-empty-list<string> $command
     * @param array<string, string> $environment
     */
    public function execute(array $command, string $directory, array $environment, int $timeoutMs, int $outputBytes): BoundedResult;
}
