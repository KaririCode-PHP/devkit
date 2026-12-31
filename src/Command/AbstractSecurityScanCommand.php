<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Exception\ConfigurationException;
use KaririCode\Devkit\Exception\DevkitException;
use KaririCode\Devkit\Exception\UnreadableProjectFileException;
use KaririCode\Devkit\Security\DocumentFile;
use KaririCode\Devkit\Security\DocumentWrite;
use KaririCode\Devkit\Security\PolicyOutcome;
use KaririCode\Devkit\Security\ScanResult;
use KaririCode\Devkit\Security\SecurityReport;

/**
 * Runs pinned security providers on the trusted host for `security:scan`, `security:image` and `security:dast`, and
 * reports the run: a summary on standard output, and the evidence JSON and the SARIF in the files the options name.
 *
 * @internal
 */
abstract class AbstractSecurityScanCommand extends AbstractCommand
{
    /**
     * The options, each given once as --name=value in the format its pattern declares; null when an argument
     * is no such option or a required option is missing.
     *
     * @param list<string> $arguments
     * @param array<string, non-empty-string> $required The pattern of each required option, by name
     * @param array<string, non-empty-string> $optional The pattern of each optional option, by name
     * @return array<string, string>|null
     */
    protected function parse(array $arguments, array $required, array $optional): ?array
    {
        $options = [];
        foreach ($arguments as $argument) {
            if (1 !== preg_match('/\A--([a-z0-9-]+)=(.*)\z/s', $argument, $match)) {
                return null;
            }
            [, $key, $value] = $match;
            $pattern = $required[$key] ?? $optional[$key] ?? null;
            if (null === $pattern || isset($options[$key]) || 1 !== preg_match($pattern, $value)) {
                return null;
            }
            $options[$key] = $value;
        }

        return [] === array_diff_key($required, $options) ? $options : null;
    }

    /**
     * Why the command cannot run: outside a Composer project, with a composer.json it cannot read, with a wrong setting
     * in devkit.php, in the container, or with a report file it cannot write; null when it can.
     *
     * @param array<string, string> $options
     */
    protected function refusal(Devkit $devkit, array $options): ?string
    {
        try {
            $devkit->context();

            return $devkit->executor()->isContainerized() ? $this->name() . ' runs on the trusted host only; pass --no-docker.' : $this->unwritable($options);
        } catch (ConfigurationException|UnreadableProjectFileException $refusal) {
            return $refusal->getMessage();
        } catch (DevkitException) {
            return 'No Composer project found: run inside a directory tree that has a valid composer.json.';
        }
    }

    /**
     * Write the evidence JSON and the SARIF of a run to the files the options name, and give the exit status
     * of its decision: 0 passed, 1 failed, 2 incomplete or not recorded.
     *
     * @param array<string, string> $options
     * @param array<string, string> $artifacts Project-relative file that declares the packages a provider reports on, by provider id
     */
    protected function record(array $options, ScanResult $scan, array $artifacts = []): int
    {
        $written = (! isset($options['json']) || DocumentWrite::Done === DocumentFile::write($options['json'], $scan->evidence))
            && (! isset($options['sarif']) || DocumentWrite::Done === DocumentFile::write($options['sarif'], SecurityReport::sarif($scan, $artifacts)));
        if (! $written) {
            $this->error('A report file could not be written; the result above is not recorded.');

            return 2;
        }

        return match ($scan->decision->outcome()) {
            PolicyOutcome::Passed => 0,
            PolicyOutcome::Failed => 1,
            PolicyOutcome::Incomplete => 2,
        };
    }

    /**
     * @param array<string, string> $options
     * @return string|null Fixed reason a report file cannot be written; null when both can
     */
    private function unwritable(array $options): ?string
    {
        foreach (['json', 'sarif'] as $name) {
            $path = $options[$name] ?? null;
            if (null !== $path && ! DocumentFile::writable($path)) {
                return \sprintf('--%s must name a file in an existing directory, not a directory or a symbolic link.', $name);
            }
        }

        return isset($options['json'], $options['sarif']) && $options['json'] === $options['sarif'] ? '--json and --sarif must name different files.' : null;
    }
}
