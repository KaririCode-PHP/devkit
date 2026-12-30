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
use KaririCode\Devkit\Core\SpecificationReport;
use KaririCode\Devkit\Core\SpecificationReportRecord;
use KaririCode\Devkit\Core\SpecificationResult;
use KaririCode\Devkit\Core\SpecificationStatus;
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
 */
final class SpecificationCheckCommand extends AbstractCommand
{
    /** The exit status when the bundled specification cannot be read, and with it the statuses it gives. */
    private const int UNREADABLE = 2;

    private const string REPOSITORY = '--repository=';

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
        $request = $this->request($arguments);
        if (! $request instanceof SpecificationCheckRequest) {
            $this->error('Usage: ' . $this->usage());

            return 2;
        }

        try {
            $specification = Specification::bundled();
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::UNREADABLE;
        }

        $report = new SpecificationReport($specification, $request->repository, $this->results($devkit, $specification, $request->repository));
        $request->json ? $this->document($report) : $this->summary($report);

        return $report->exitCode();
    }

    /** @param list<string> $arguments */
    private function request(array $arguments): ?SpecificationCheckRequest
    {
        $json = false;
        $repository = null;
        foreach ($arguments as $argument) {
            if ('--json' === $argument && ! $json) {
                $json = true;
            } elseif (str_starts_with($argument, self::REPOSITORY) && null === $repository) {
                $repository = substr($argument, \strlen(self::REPOSITORY));
                if (null === SpecificationAsvsMinimums::repositoryComponent($repository)) {
                    return null;
                }
            } else {
                return null;
            }
        }

        return new SpecificationCheckRequest($json, $repository);
    }

    /** @return list<SpecificationResult> */
    private function results(Devkit $devkit, Specification $specification, ?string $repository): array
    {
        try {
            $context = $devkit->context();
            $composer = $this->composer($context->projectRoot);
        } catch (DevkitException $exception) {
            return [SpecificationResult::incomplete('composer.json', $exception->getMessage())];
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

    private function summary(SpecificationReport $report): void
    {
        $specification = $report->specification;
        $this->line(\sprintf(
            'KaririCode Specification %s (%s), ARFA %s, from %s',
            $specification->version,
            $specification->status,
            $specification->arfaVersion,
            $specification->source(),
        ));
        $this->line();
        if (null !== $report->expectedRepository) {
            $this->line('Expected repository: ' . $report->expectedRepository);
        }
        foreach ($report->results as $result) {
            $this->line(\sprintf('%s %s: %s', $this->mark($result->status), $result->check, $result->message));
        }
        $this->line();
        $this->line(\sprintf(
            'spec:check: %s (%d passed, %d warning(s), %d failed, %d incomplete)',
            $report->outcome()->value,
            $report->count(SpecificationStatus::Passed),
            $report->count(SpecificationStatus::Warning),
            $report->count(SpecificationStatus::Failed),
            $report->count(SpecificationStatus::Incomplete),
        ));
    }

    private function mark(SpecificationStatus $status): string
    {
        return match ($status) {
            SpecificationStatus::Passed => "\033[32m✓\033[0m",
            SpecificationStatus::Warning => "\033[33m⚠\033[0m",
            SpecificationStatus::Failed => "\033[31m✗\033[0m",
            SpecificationStatus::Incomplete => "\033[33m?\033[0m",
        };
    }

    private function document(SpecificationReport $report): void
    {
        $this->line(json_encode(SpecificationReportRecord::fields($report), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    }
}
