<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use KaririCode\Devkit\Core\Devkit;
use Override;

/**
 * Accepts an explicit JSON request for commands whose native documentation report is already JSON.
 *
 * @internal
 */
abstract class AbstractDocumentationCommand extends AbstractCommand
{
    #[Override]
    final public function supportsJson(): bool
    {
        return true;
    }

    #[Override]
    final public function execute(Devkit $devkit, array $arguments): int
    {
        $status = $this->document($devkit, $this->passthrough($arguments, ['--json']));

        return 2 === $status ? $this->failed($arguments, $status) : $status;
    }

    #[Override]
    final public function failed(array $arguments, int $status): int
    {
        return $this->hasFlag($arguments, '--json')
            ? $this->printToolReport($this->name(), 2, [], [$this->name() => 'Check could not complete. See standard error.'])
            : 2;
    }

    /** @param list<string> $arguments */
    abstract protected function document(Devkit $devkit, array $arguments): int;
}
