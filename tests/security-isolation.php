<?php

declare(strict_types=1);

use KaririCode\Devkit\Security\BoundedExecutor;
use KaririCode\Devkit\Security\BoundedResult;
use KaririCode\Devkit\Security\CgroupLimits;
use KaririCode\Devkit\Security\CgroupV2Executor;
use KaririCode\Devkit\Security\ExecutionOutcome;
use KaririCode\Devkit\Security\PinnedProviderExecutor;
use KaririCode\Devkit\Security\SecurityConfiguration;
use KaririCode\Devkit\Security\SecurityOrchestrator;
use KaririCode\Devkit\Security\SecurityPolicy;
use KaririCode\Devkit\Security\SecurityProviderAdapter;

spl_autoload_register(static function (string $class): void {
    $prefix = 'KaririCode\\Devkit\\Security\\';
    if (str_starts_with($class, $prefix)) {
        require dirname(__DIR__) . '/src/Security/' . substr($class, strlen($prefix)) . '.php';
    }
});

(static function (): void {
    $checks = 0;
    $check = static function (bool $condition, string $label) use (&$checks): void {
        if (! $condition) {
            throw new RuntimeException('Isolation regression failed: ' . $label);
        }
        ++$checks;
        fwrite(STDOUT, 'PASS ' . $label . PHP_EOL);
    };
    $path = realpath(PHP_BINARY);
    if (false === $path || false === ($digest = hash_file('sha256', $path))) {
        throw new RuntimeException('Cannot resolve fixture PHP executable.');
    }
    $limits = new CgroupLimits(134_217_728, 16, 50_000);
    $check($limits->controls() === [
        'memory.max' => '134217728', 'memory.swap.max' => '0', 'memory.oom.group' => '1',
        'pids.max' => '16', 'cpu.max' => '50000 100000', 'cgroup.max.descendants' => '0',
    ], 'exact resource control values');
    foreach ([[1, 16, 50000], [134217728, 0, 50000], [134217728, 513, 50000], [134217728, 16, 999], [134217728, 16, 800001], [8589934593, 16, 50000]] as $input) {
        try {
            new CgroupLimits(...$input);
            $check(false, 'invalid resource budget');
        } catch (InvalidArgumentException) {
            $check(true, 'invalid resource budget rejected');
        }
    }
    $marker = sys_get_temp_dir() . '/kcode-isolation-' . bin2hex(random_bytes(16));
    $command = [$path, '-n', '-r', 'file_put_contents($argv[1], "ran"); echo "ran";', '--', $marker];
    $cancelled = new BoundedExecutor(static fn (): bool => true)->execute($command, __DIR__, [], 1000, 1024);
    $check(ExecutionOutcome::Cancelled === $cancelled->outcome && ! is_file($marker), 'pre-spawn cancellation prevents execution');
    $start = hrtime(true);
    $active = new BoundedExecutor(static fn (): bool => hrtime(true) - $start > 100_000_000)->execute([$path, '-n', '-r', 'echo "partial"; usleep(2000000);'], __DIR__, [], 5000, 1024);
    $check(ExecutionOutcome::Cancelled === $active->outcome, 'in-flight cancellation');
    $check(null === $active->exitCode && '' === $active->stdout && '' === $active->stderr, 'cancelled output discarded');
    $unavailable = new CgroupV2Executor('/not-a-delegated-cgroup', $limits, $path, $digest);
    $result = new PinnedProviderExecutor(executor: $unavailable)->execute($path, $digest, array_slice($command, 1), __DIR__, [], 1000, 1024);
    $check($result instanceof BoundedResult && ExecutionOutcome::IsolationUnavailable === $result->outcome && ! is_file($marker), 'unavailable isolation never falls back');
    $check($result instanceof BoundedResult && null === $result->exitCode && '' === $result->stdout && '' === $result->stderr, 'unavailable isolation returns no evidence');

    try {
        $unavailable->execute($command, __DIR__, ['TEST' => 'value'], 1000, 1024);
        $check(false, 'unexpected environment admitted');
    } catch (InvalidArgumentException) {
        $check(true, 'nonempty launcher environment rejected');
    }
    $config = SecurityConfiguration::fromJson(json_encode([
        'schema_version' => '1.0', 'required' => ['fixture'], 'providers' => [[
            'id' => 'fixture', 'version' => '1.0', 'path' => $path, 'sha256' => $digest,
            'timeout_ms' => 1000, 'output_bytes' => 1024,
        ]],
    ], JSON_THROW_ON_ERROR));
    $policy = SecurityPolicy::fromArray(['schema_version' => '1.0', 'minimum_blocking_severity' => 'high']);
    $adapter = new class () implements SecurityProviderAdapter {
        public function id(): string
        {
            return 'fixture';
        }

        public function arguments(): array
        {
            return ['-n', '-r', 'echo "[]";'];
        }

        public function normalize(BoundedResult $result): array
        {
            return [];
        }
    };
    $orchestrator = new SecurityOrchestrator(new PinnedProviderExecutor(executor: $unavailable));
    $run = $orchestrator->run($config, $policy, __DIR__, str_repeat('a', 40), str_repeat('b', 64), false, [$adapter]);
    $check(! $run['decision']['passed'] && in_array('incomplete:fixture:unavailable', $run['decision']['reasons'], true), 'unavailable kernel backend blocks required policy');
    $root = getenv('KCODE_TEST_CGROUP_ROOT');
    if (false === $root || '' === $root) {
        fwrite(STDOUT, "SKIP kernel containment: no explicitly delegated KCODE_TEST_CGROUP_ROOT.\n");
    } else {
        $before = glob($root . '/kcode-*');
        $backend = new CgroupV2Executor($root, $limits, $path, $digest);
        $clean = $backend->execute([$path, '-n', '-r', 'echo "ok";'], __DIR__, [], 5000, 1024);
        $check(ExecutionOutcome::Completed === $clean->outcome && 0 === $clean->exitCode && 'ok' === $clean->stdout, 'kernel contained execution');
        $quota = $backend->execute([$path, '-n', '-r', '$relative=trim(substr(file_get_contents("/proc/self/cgroup"),3)); $root="/sys/fs/cgroup".$relative; echo trim(file_get_contents($root."/memory.max"))."|".trim(file_get_contents($root."/pids.max"))."|".trim(file_get_contents($root."/cpu.max"));'], __DIR__, [], 5000, 1024);
        $check(ExecutionOutcome::Completed === $quota->outcome && '134217728|16|50000 100000' === $quota->stdout, 'kernel resource controls visible to provider');
        $leaked = $backend->execute([$path, '-n', '-r', '$pid=pcntl_fork(); if ($pid<0) exit(126); if ($pid===0) { fclose(STDIN); fclose(STDOUT); fclose(STDERR); sleep(30); exit(0); }'], __DIR__, [], 5000, 1024);
        $check(ExecutionOutcome::ContainmentError === $leaked->outcome, 'descendant surviving provider exit blocks approval');
        $timeout = $backend->execute([$path, '-n', '-r', '$pid=pcntl_fork(); if ($pid<0) exit(126); sleep(30);'], __DIR__, [], 200, 1024);
        $check(ExecutionOutcome::Timeout === $timeout->outcome, 'timeout cleans process tree');
        $check($before === glob($root . '/kcode-*'), 'all dedicated cgroups removed');
    }
    fwrite(STDOUT, sprintf("Security isolation preflight: %d checks passed (%s).\n", $checks, PHP_VERSION));
})();
