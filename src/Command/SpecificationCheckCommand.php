<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use const DIRECTORY_SEPARATOR;
use const JSON_PRETTY_PRINT;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

use KaririCode\Devkit\Core\Decoded;
use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Core\Specification;
use KaririCode\Devkit\Core\SpecificationAsvsMinimums;
use KaririCode\Devkit\Core\SpecificationDeclarations;
use KaririCode\Devkit\Core\SpecificationQualityGate;
use KaririCode\Devkit\Exception\DevkitException;
use KaririCode\Devkit\Exception\InvalidProjectManifestException;
use Override;
use RuntimeException;

/**
 * `kcode spec:check`: a project against the KaririCode Specification that kcode bundles. It reads the
 * declarations of composer.json and the configuration committed at the root, runs no tool and writes no
 * file. The verdict is passed, failed or incomplete, with the exit status the specification gives each;
 * a warning does not fail, and incomplete wins over failed.
 *
 * @internal
 *
 * @phpstan-import-type Result from SpecificationDeclarations
 */
final class SpecificationCheckCommand extends AbstractCommand
{
    /** The exit status when the bundled specification cannot be read, and with it the statuses it gives. */
    private const int UNREADABLE = 2;

    private const array MARKS = [
        'passed' => "\033[32m✓\033[0m",
        'warning' => "\033[33m⚠\033[0m",
        'failed' => "\033[31m✗\033[0m",
        'incomplete' => "\033[33m?\033[0m",
    ];

    #[Override]
    public function name(): string
    {
        return 'spec:check';
    }

    #[Override]
    public function description(): string
    {
        return 'Check the declarations and the committed quality gate against the KaririCode Specification';
    }

    #[Override]
    protected function usage(): string
    {
        return 'kcode spec:check [--json] [--repository=<owner>/<name>]';
    }

    #[Override]
    public function supportsJson(): bool
    {
        return true;
    }

    #[Override]
    public function execute(Devkit $devkit, array $arguments): int
    {
        $options = $this->options($arguments);
        if (null === $options) {
            $this->error('Usage: ' . $this->usage());

            return 2;
        }

        try {
            $specification = Specification::bundled();
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::UNREADABLE;
        }

        $results = $this->results($devkit, $specification, $options['repository']);
        $verdict = $this->verdict($results);
        $options['json'] ? $this->document($specification, $verdict, $results, $options['repository']) : $this->report($specification, $verdict, $results, $options['repository']);

        return $specification->exitStatus[$verdict];
    }

    /** @param list<string> $arguments
     * @return array{json: bool, repository: ?string}|null
     */
    private function options(array $arguments): ?array
    {
        $json = false;
        $repository = null;
        foreach ($arguments as $argument) {
            if ('--json' === $argument && ! $json) {
                $json = true;
            } elseif (str_starts_with($argument, '--repository=') && null === $repository) {
                $repository = substr($argument, 13);
                if (null === SpecificationAsvsMinimums::repositoryComponent($repository)) {
                    return null;
                }
            } else {
                return null;
            }
        }

        return ['json' => $json, 'repository' => $repository];
    }

    /** @return list<Result> */
    private function results(Devkit $devkit, Specification $specification, ?string $repository): array
    {
        try {
            $context = $devkit->context();
            $composer = $this->composer($context->projectRoot);
        } catch (DevkitException $exception) {
            return [['check' => 'composer.json', 'status' => 'incomplete', 'message' => $exception->getMessage()]];
        }

        return [
            ...new SpecificationDeclarations($specification)->check($composer, $repository),
            ...new SpecificationQualityGate($specification)->check($context),
        ];
    }

    /**
     * The decoded composer.json of the project.
     *
     * @return array<array-key, mixed>
     */
    private function composer(string $root): array
    {
        $raw = file_get_contents($root . DIRECTORY_SEPARATOR . 'composer.json');

        return (false === $raw ? null : Decoded::array(json_decode($raw, true))) ?? throw InvalidProjectManifestException::atPath($root);
    }

    /**
     * @param list<Result> $results
     *
     * @return 'passed'|'failed'|'incomplete'
     */
    private function verdict(array $results): string
    {
        $statuses = array_column($results, 'status');

        return match (true) {
            \in_array('incomplete', $statuses, true) => 'incomplete',
            \in_array('failed', $statuses, true) => 'failed',
            default => 'passed',
        };
    }

    /**
     * @param 'passed'|'failed'|'incomplete' $verdict
     * @param list<Result>                   $results
     */
    private function report(Specification $specification, string $verdict, array $results, ?string $repository): void
    {
        $this->line(\sprintf(
            'KaririCode Specification %s (%s), ARFA %s, from %s',
            $specification->version,
            $specification->status,
            $specification->arfaVersion,
            $specification->source(),
        ));
        $this->line();
        if (null !== $repository) {
            $this->line('Expected repository: ' . $repository);
        }
        foreach ($results as $result) {
            $this->line(\sprintf('%s %s: %s', self::MARKS[$result['status']], $result['check'], $result['message']));
        }
        $counts = array_count_values(array_column($results, 'status'));
        $this->line();
        $this->line(\sprintf(
            'spec:check: %s (%d passed, %d warning(s), %d failed, %d incomplete)',
            $verdict,
            $counts['passed'] ?? 0,
            $counts['warning'] ?? 0,
            $counts['failed'] ?? 0,
            $counts['incomplete'] ?? 0,
        ));
    }

    /**
     * @param 'passed'|'failed'|'incomplete' $verdict
     * @param list<Result>                   $results
     */
    private function document(Specification $specification, string $verdict, array $results, ?string $repository): void
    {
        $this->line(json_encode([
            'schema_version' => '1.0',
            'command' => $this->name(),
            'specification' => [
                'repository' => $specification->repository,
                'revision' => $specification->revision,
                'version' => $specification->version,
                'status' => $specification->status,
                'arfa' => $specification->arfaVersion,
            ],
            ...(null === $repository ? [] : ['expected_repository' => $repository]),
            'status' => $verdict,
            'exit_code' => $specification->exitStatus[$verdict],
            'checks' => $results,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    }
}
