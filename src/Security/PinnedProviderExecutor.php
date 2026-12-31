<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * Runs a provider once its executable is the pinned one. There is no other way to run it: when admission fails, no
 * other executable is searched for on the PATH, and none is installed.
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
