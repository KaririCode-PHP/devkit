<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use InvalidArgumentException;
use RuntimeException;

/** Resource containment for trusted tools in a protected delegated cgroup v2 subtree. Not a sandbox. */
final readonly class CgroupV2Executor implements ProviderProcessExecutor
{
    // The launcher joins the leaf before executing the provider. Exit 125 is reserved.
    private const string LAUNCHER = <<<'CODE'
        if (!function_exists('pcntl_exec') || @file_put_contents($argv[1], '0') !== 1) { exit(125); }
        @pcntl_exec($argv[2], array_slice($argv, 3), []);
        exit(125);
        CODE;

    public function __construct(
        private string $root,
        private CgroupLimits $limits,
        private string $launcherPath,
        private string $launcherDigest,
        private BoundedExecutor $executor = new BoundedExecutor(),
    ) {
    }

    /**
     * @param non-empty-list<string> $command
     * @param array<string, string> $environment
     */
    #[\Override]
    public function execute(array $command, string $directory, array $environment, int $timeoutMs, int $outputBytes): BoundedResult
    {
        if ([] !== $environment || ! str_starts_with($command[0], '/')) {
            throw new InvalidArgumentException('Contained execution requires an absolute executable and empty environment.');
        }
        if (! $this->available()) {
            return self::failure(ExecutionOutcome::IsolationUnavailable);
        }
        $group = $this->root . '/kcode-' . bin2hex(random_bytes(16));
        if (! @mkdir($group, 0o700)) {
            return self::failure(ExecutionOutcome::IsolationUnavailable);
        }

        try {
            if (! $this->configure($group)) {
                return self::failure(ExecutionOutcome::IsolationUnavailable);
            }
            $result = $this->executor->execute(
                [$this->launcherPath, '-n', '-r', self::LAUNCHER, '--', $group . '/cgroup.procs', ...$command],
                $directory,
                [],
                $timeoutMs,
                $outputBytes,
            );
            if (ExecutionOutcome::Completed === $result->outcome) {
                if (125 === $result->exitCode) {
                    return self::failure(ExecutionOutcome::IsolationUnavailable);
                }
                if (! self::empty($group)) {
                    return self::failure(ExecutionOutcome::ContainmentError);
                }
            }

            return $result;
        } finally {
            self::release($group);
        }
    }

    private function available(): bool
    {
        return 'Linux' === PHP_OS_FAMILY
            && str_starts_with($this->root, '/sys/fs/cgroup/')
            && realpath($this->root) === $this->root
            && is_file($this->root . '/cgroup.controllers')
            && is_writable($this->root)
            && ExecutableAdmission::Verified === new ExecutableVerifier()->verify($this->launcherPath, $this->launcherDigest);
    }

    private function configure(string $group): bool
    {
        if (! is_writable($group . '/cgroup.kill') || ! is_writable($group . '/cgroup.procs')) {
            return false;
        }
        foreach ($this->limits->controls() as $name => $value) {
            $path = $group . '/' . $name;
            if (! is_file($path) || @file_put_contents($path, $value) !== \strlen($value)) {
                return false;
            }
            $read = @file_get_contents($path);
            if (false === $read || trim($read) !== $value) {
                return false;
            }
        }

        return true;
    }

    private static function empty(string $group): bool
    {
        $events = @file_get_contents($group . '/cgroup.events');

        return false !== $events && 1 === preg_match('/^populated 0$/m', $events);
    }

    private static function release(string $group): void
    {
        if (@rmdir($group)) {
            return;
        }
        if (1 !== @file_put_contents($group . '/cgroup.kill', '1')) {
            throw new RuntimeException('Cgroup cleanup could not terminate remaining processes.');
        }
        $deadline = hrtime(true) + 2_000_000_000;
        do {
            if (self::empty($group) && @rmdir($group)) {
                return;
            }
            usleep(10_000);
        } while (hrtime(true) < $deadline);

        throw new RuntimeException('Cgroup cleanup did not finish.');
    }

    private static function failure(ExecutionOutcome $outcome): BoundedResult
    {
        return new BoundedResult($outcome, null, '', '');
    }
}
