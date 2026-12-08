<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Security\ComposerAuditAdapter;
use KaririCode\Devkit\Security\SecurityConfiguration;
use KaririCode\Devkit\Security\SecurityOrchestrator;
use KaririCode\Devkit\Security\SecurityPolicy;
use Override;
use stdClass;
use Throwable;

final class SecurityScaCommand extends AbstractCommand
{
    #[Override]
    public function name(): string
    {
        return 'security:sca';
    }

    #[Override]
    public function description(): string
    {
        return 'Audit the project lock with a pinned Composer executable (trusted Linux host)';
    }

    #[Override]
    public function execute(Devkit $devkit, array $arguments): int
    {
        if (['--help'] === $arguments) {
            $this->line('Usage: kcode --no-docker security:sca <composer-path> <version> <sha256> <composer-home> <revision> <source-sha256> <clean|dirty>');

            return 0;
        }
        if (7 !== \count($arguments) || ! \in_array($arguments[6], ['clean', 'dirty'], true)) {
            $this->error('Invalid arguments; see security:sca --help.');

            return 2;
        }
        [$path, $version, $digest, $home, $revision, $source, $state] = $arguments;

        try {
            if ($devkit->executor()->isContainerized() || realpath($home) !== $home || ! is_dir($home) || ! str_starts_with($home, '/')) {
                throw new \InvalidArgumentException('Trusted host and dedicated Composer home required.');
            }
            foreach (['config.json', 'auth.json', 'composer.json'] as $name) {
                if (file_exists($home . '/' . $name) || is_link($home . '/' . $name)) {
                    throw new \InvalidArgumentException('Dedicated Composer home must not contain global configuration.');
                }
            }
            $root = $devkit->context()->projectRoot;
            $manifest = file_get_contents($root . '/composer.json', false, null, 0, 1_048_577);
            if (false === $manifest || \strlen($manifest) > 1_048_576 || ! is_file($root . '/composer.lock')) {
                throw new \InvalidArgumentException('Project manifest and lock required.');
            }
            $project = json_decode($manifest, false, 32, JSON_THROW_ON_ERROR);
            if (! $project instanceof stdClass || (isset($project->config) && (! $project->config instanceof stdClass || property_exists($project->config, 'audit') || property_exists($project->config, 'policy')))) {
                throw new \InvalidArgumentException('Custom Composer audit policies are not supported by this command.');
            }
            $configuration = SecurityConfiguration::fromJson(json_encode([
                'schema_version' => '1.0', 'required' => ['composer-audit'], 'providers' => [[
                    'id' => 'composer-audit', 'version' => $version, 'path' => $path, 'sha256' => $digest,
                    'timeout_ms' => 120_000, 'output_bytes' => 4_194_304,
                ]],
            ], JSON_THROW_ON_ERROR));
            $policy = SecurityPolicy::fromArray(['schema_version' => '1.0', 'minimum_blocking_severity' => 'info']);
            $result = new SecurityOrchestrator()->run($configuration, $policy, $root, $revision, $source, 'dirty' === $state, [new ComposerAuditAdapter($version, $digest)], ['COMPOSER_HOME' => $home]);
            $this->line($result['evidence']);
            if ($result['decision']['passed']) {
                return 0;
            }
            foreach ($result['decision']['reasons'] as $reason) {
                if (! str_starts_with($reason, 'blocking_finding:')) {
                    $this->error('Composer audit incomplete; inspect tool availability, project lock and advisory access.');

                    return 2;
                }
            }

            return 1;
        } catch (Throwable) {
            $this->error('Composer audit could not be completed; verify the trusted inputs and configuration.');

            return 2;
        }
    }
}
