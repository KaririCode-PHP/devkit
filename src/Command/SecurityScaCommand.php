<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use JsonException;
use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Exception\DevkitException;
use KaririCode\Devkit\Security\ComposerAuditAdapter;
use KaririCode\Devkit\Security\SecurityConfiguration;
use KaririCode\Devkit\Security\SecurityOrchestrator;
use KaririCode\Devkit\Security\SecurityPolicy;
use Override;
use stdClass;
use Throwable;

/** Messages are fixed text: nothing read from the project, the tool or an exception is printed. */
final class SecurityScaCommand extends AbstractCommand
{
    private const array OPTIONS = [
        'composer' => '~\A/[^\x00]{1,4095}\z~',
        'composer-version' => '/\A[0-9][0-9.]{0,31}\z/',
        'composer-sha256' => '/\A[0-9a-f]{64}\z/',
        'composer-home' => '~\A/[^\x00]{1,4095}\z~',
        'revision' => '/\A(?:[0-9a-f]{40}|[0-9a-f]{64})\z/',
        'source-sha256' => '/\A[0-9a-f]{64}\z/',
        'state' => '/\A(?:clean|dirty)\z/',
    ];

    private const array INCOMPLETE = [
        'unavailable' => 'The Composer executable was not admitted: it is missing, not a canonical protected path, or its SHA-256 differs.',
        'timeout' => 'Composer audit timed out.',
        'error' => 'Composer audit gave no admissible report: check advisory access, the lock file and the declared Composer version.',
    ];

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
        if ($this->hasFlag($arguments, '--help', '-h')) {
            $this->help();

            return 0;
        }
        $options = $this->options($arguments);
        if (null === $options) {
            $this->error('Invalid arguments; see kcode security:sca --help.');

            return 2;
        }
        $root = '';

        try {
            $root = $devkit->context()->projectRoot;
            $refusal = $devkit->executor()->isContainerized()
                ? 'security:sca runs on the trusted host only; pass --no-docker.'
                : $this->refusal($root, $options);
        } catch (DevkitException) {
            $refusal = 'No Composer project found: run inside a directory tree that has composer.json.';
        }
        if (null !== $refusal) {
            $this->error($refusal);

            return 2;
        }

        try {
            $configuration = SecurityConfiguration::fromJson(json_encode([
                'schema_version' => '1.0', 'required' => ['composer-audit'], 'providers' => [[
                    'id' => 'composer-audit', 'version' => $options['composer-version'], 'path' => $options['composer'],
                    'sha256' => $options['composer-sha256'], 'timeout_ms' => 120_000, 'output_bytes' => 4_194_304,
                ]],
            ], JSON_THROW_ON_ERROR));
            $policy = SecurityPolicy::fromArray(['schema_version' => '1.0', 'minimum_blocking_severity' => 'info']);
            $result = new SecurityOrchestrator()->run(
                $configuration,
                $policy,
                $root,
                $options['revision'],
                $options['source-sha256'],
                'dirty' === $options['state'],
                [new ComposerAuditAdapter($options['composer-version'], $options['composer-sha256'])],
                // Explicit child environment: the PHP runtime for the launcher, no git lookup of the root version.
                ['PATH' => \dirname(PHP_BINARY), 'COMPOSER_HOME' => $options['composer-home'], 'COMPOSER_ROOT_VERSION' => '1.0.0'],
            );
        } catch (Throwable) {
            $this->error('Composer audit could not be started; verify the project root and the supplied values.');

            return 2;
        }
        $this->line($result['evidence']);
        $exitCode = $result['decision']['passed'] ? 0 : 1;
        foreach ($result['decision']['reasons'] as $reason) {
            if (! str_starts_with($reason, 'blocking_finding:')) {
                $status = substr($reason, (int) strrpos($reason, ':') + 1);
                $this->error(self::INCOMPLETE[$status] ?? 'Composer audit is incomplete.');
                $exitCode = 2;
            }
        }

        return $exitCode;
    }

    /**
     * @param list<string> $arguments
     * @return array<string, string>|null Every option exactly once, in its declared format
     */
    private function options(array $arguments): ?array
    {
        $options = [];
        foreach ($arguments as $argument) {
            if (1 !== preg_match('/\A--([a-z0-9-]+)=(.*)\z/s', $argument, $match)) {
                return null;
            }
            [, $key, $value] = $match;
            if (! isset(self::OPTIONS[$key]) || isset($options[$key]) || 1 !== preg_match(self::OPTIONS[$key], $value)) {
                return null;
            }
            $options[$key] = $value;
        }

        return \count($options) === \count(self::OPTIONS) ? $options : null;
    }

    /** @param array<string, string> $options */
    private function refusal(string $root, array $options): ?string
    {
        if (! ComposerAuditAdapter::supports($options['composer-version'])) {
            return 'Unsupported Composer version: a stable 2.x release, 2.8.0 or newer, is required.';
        }
        $home = $options['composer-home'];
        if (realpath($home) !== $home || ! is_dir($home)) {
            return 'The Composer home must be an existing directory given by its canonical path.';
        }
        foreach (['config.json', 'auth.json', 'composer.json'] as $name) {
            if (file_exists($home . '/' . $name) || is_link($home . '/' . $name)) {
                return 'The Composer home must not contain config.json, auth.json or composer.json.';
            }
        }
        $manifest = @file_get_contents($root . '/composer.json', false, null, 0, 1_048_577);
        if (false === $manifest || \strlen($manifest) > 1_048_576 || ! is_file($root . '/composer.lock')) {
            return 'A composer.json of at most 1 MiB and a composer.lock are required in the project root.';
        }

        try {
            $project = json_decode($manifest, false, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return 'composer.json is not a valid JSON object.';
        }
        if (! $project instanceof stdClass) {
            return 'composer.json is not a valid JSON object.';
        }
        $config = $project->config ?? new stdClass();
        if (! $config instanceof stdClass || property_exists($config, 'audit') || property_exists($config, 'policy')) {
            return 'composer.json sets config.audit or config.policy; custom audit policies are not supported.';
        }
        if (self::disablesPackagist($project->repositories ?? null)) {
            return 'composer.json disables packagist.org; advisory coverage cannot be established.';
        }

        return null;
    }

    /** Composer accepts `"packagist.org": false` as a map entry or as a one-key list entry; `packagist` is the legacy name. */
    private static function disablesPackagist(mixed $repositories): bool
    {
        if (! $repositories instanceof stdClass && ! \is_array($repositories)) {
            return false;
        }
        foreach ((array) $repositories as $name => $repository) {
            $entry = $repository instanceof stdClass ? (array) $repository : [$name => $repository];
            foreach ($entry as $key => $value) {
                if (false === $value && \in_array($key, ['packagist.org', 'packagist'], true)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function help(): void
    {
        $this->line(<<<'TEXT'
            Usage: kcode [--no-docker] security:sca --composer=<path> --composer-version=<x.y.z> --composer-sha256=<sha256>
                     --composer-home=<dir> --revision=<commit> --source-sha256=<sha256> --state=<clean|dirty>

            Audits composer.lock with an independently approved Composer executable and prints canonical evidence JSON.
            Every option is required and is given once, as --name=value.

              --composer          Canonical absolute path of the Composer executable (no symbolic link).
              --composer-version  Its version: a stable 2.x release, 2.8.0 or newer.
              --composer-sha256   Its SHA-256, taken from a source you trust.
              --composer-home     Dedicated Composer home, without config.json, auth.json or composer.json.
              --revision          Source revision the evidence is bound to: 40 or 64 lowercase hexadecimal characters.
              --source-sha256     Source digest the evidence is bound to, measured by the caller.
              --state             Whether that source had uncommitted changes: clean or dirty.

            Exit codes: 0 audit complete, no finding; 1 audit complete with findings (advisories or abandoned packages);
            2 audit incomplete, tool unavailable or invalid input.
            TEXT);
    }
}
