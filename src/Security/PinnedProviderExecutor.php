<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/** No fallback to PATH or implicit installation when admission fails. */
final readonly class PinnedProviderExecutor
{
    public function __construct(
        private ExecutableVerifier $verifier = new ExecutableVerifier(),
        private ProviderProcessExecutor $executor = new BoundedExecutor(),
    ) {
    }

    /**
     * @param list<string> $arguments
     * @param array<string, string> $environment
     * @return ExecutableAdmission|BoundedResult Denial reason or operational result; never a policy verdict
     */
    public function execute(string $path, string $sha256, array $arguments, string $directory, array $environment, int $timeoutMs, int $outputBytes): ExecutableAdmission|BoundedResult
    {
        $admission = $this->verifier->verify($path, $sha256);
        if (ExecutableAdmission::Verified !== $admission) {
            return $admission;
        }

        return $this->executor->execute([$path, ...$arguments], $directory, $environment, $timeoutMs, $outputBytes);
    }
}
