<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use KaririCode\Devkit\Core\BundledFiles;
use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Core\ProcessExecutor;
use KaririCode\Devkit\Core\Specification;
use KaririCode\Devkit\Performance\ComplexityLaneContext;
use Override;

/**
 * Runs one of the quality scripts that kcode bundles, as a command of its own.
 *
 * A script that applies rules of the KaririCode Specification, such as the complexity budgets, gets the bundled
 * specification manifest as its first argument, once the manifest matches its pin. The complexity script also gets the
 * lanes of the instruction gate that devkit.php declares, against which it checks a baseline entry kept for a hot path
 * (§13.5).
 *
 * @internal
 */
final class QualityScriptCommand extends AbstractCommand
{
    public function __construct(private readonly QualityScript $script) {}

    #[Override]
    public function name(): string
    {
        return $this->script->command;
    }

    #[Override]
    public function description(): string
    {
        return $this->script->description;
    }

    #[Override]
    protected function usage(): string
    {
        return 'kcode ' . $this->script->command . ' ' . $this->script->synopsis;
    }

    #[Override]
    public function requiresToolchain(): bool
    {
        return $this->script->needsToolchain;
    }

    #[Override]
    public function requiresContainer(): bool
    {
        return true;
    }

    #[Override]
    public function supportsJson(): bool
    {
        return $this->script->reports;
    }

    /**
     * The status of a script that did not run: 1 would say that it ran and found something.
     *
     * @param list<string> $arguments
     */
    public function incomplete(array $arguments): int
    {
        return $this->supportsJson() && \in_array('--json', $arguments, true)
            ? $this->printToolReport($this->script->command, 2, [], [$this->script->command => 'Check could not complete. See standard error.'])
            : 2;
    }

    #[Override]
    public function execute(Devkit $devkit, array $arguments): int
    {
        $executor = $devkit->executor();
        $context = $devkit->context();
        // The specification manifest and the lanes, for the scripts that read them.
        $contents = [BundledFiles::script($this->script->file)];
        if ($this->script->readsSpecification) {
            $contents[] = Specification::bundled()->manifest;
        }
        if ($this->script->readsLanes) {
            $contents[] = ComplexityLaneContext::document($context);
        }
        array_push($contents, ...array_map(BundledFiles::script(...), $this->script->libraries));

        return new BundledFiles($executor, $context)->with($contents, fn(array $files): int => $this->runScript($executor, [...$files, ...$arguments]));
    }

    /** @param list<string> $arguments */
    private function runScript(ProcessExecutor $executor, array $arguments): int
    {
        $json = $this->supportsJson() ? array_search('--json', $arguments, true) : false;
        if (false === $json) {
            $status = $executor->passthru(['php', ...$arguments]);

            return $this->supportsJson() ? self::checkStatus($status) : $status;
        }

        unset($arguments[$json]);
        $result = $executor->execute($this->script->command, ['php', ...array_values($arguments)]);

        return $this->printToolReport($this->script->command, self::checkStatus($result->exitCode), [$result]);
    }

    private static function checkStatus(int $status): int
    {
        return \in_array($status, [0, 1], true) ? $status : 2;
    }
}
