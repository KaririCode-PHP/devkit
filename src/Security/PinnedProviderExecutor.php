<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * No fallback to PATH or implicit installation when admission fails.
 *
 * @internal
 */
final readonly class PinnedProviderExecutor
{
    public function __construct(
        private ExecutableVerifier $verifier = new ExecutableVerifier(),
        private BoundedExecutor $executor = new BoundedExecutor(),
    ) {}

    /**
     * @param list<string> $arguments
     * @param array<string, string> $environment
     * @return ExecutableAdmission|BoundedResult Denial reason or operational result; never a policy verdict
     */
    public function execute(ProviderPin $pin, array $arguments, string $directory, array $environment): ExecutableAdmission|BoundedResult
    {
        $admission = $this->verifier->verify($pin->path, $pin->sha256);
        if (ExecutableAdmission::Verified !== $admission) {
            return $admission;
        }

        return $this->executor->execute([$pin->path, ...$arguments], $directory, $environment, $pin->budget);
    }
}
