<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use InvalidArgumentException;
use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Core\DocumentationQuality;
use Override;

final class DocumentationQualityCommand extends AbstractCommand
{
    public function __construct(private readonly bool $examples)
    {
    }

    #[Override]
    public function name(): string
    {
        return $this->examples ? 'docs:examples:verify' : 'docs:coverage';
    }

    #[Override]
    public function description(): string
    {
        return $this->examples
            ? 'Gate PHP example tokenizer syntax without execution (host, JSON)'
            : 'Measure direct API candidate PHPDoc presence (host, JSON)';
    }

    #[Override]
    public function execute(Devkit $devkit, array $arguments): int
    {
        if (['--help'] === $arguments || ['-h'] === $arguments) {
            $this->line('Usage: kcode ' . $this->name() . ($this->examples ? ' [--require-complete]' : ' [--min=0..100]'));

            return 0;
        }

        $root = $devkit->context()->projectRoot;
        $quality = new DocumentationQuality();
        if ($this->examples) {
            if ([] !== $arguments && ['--require-complete'] !== $arguments) {
                throw new InvalidArgumentException('Expected --require-complete or no arguments.');
            }
            $report = $quality->verifyExamples($root, [] !== $arguments);
        } else {
            $minimum = null;
            if ([] !== $arguments) {
                if (1 !== \count($arguments) || 1 !== preg_match('/^--min=(100|[1-9]?[0-9])$/D', $arguments[0], $match)) {
                    throw new InvalidArgumentException('Expected --min=0..100 or no arguments.');
                }
                $minimum = (int) $match[1];
            }
            $report = $quality->coverage($root, $minimum);
        }

        $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return [] === $report['issues'] ? 0 : 1;
    }
}
