<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Integration\Support;

use RuntimeException;

/**
 * Carries the same Infection-generated bootstrap into the launcher of a
 * mutation test. Ordinary test runs do not load a mutation bootstrap.
 * The exact file must already be loaded by the current PHPUnit worker.
 */
final readonly class MutationChild
{
    private function __construct(private string $bootstrap) {}

    public static function current(): ?self
    {
        if ('1' !== getenv('INFECTION')) {
            return null;
        }

        $directory = \dirname(__DIR__, 3) . '/build/infection/tmp/infection/';
        foreach (get_included_files() as $file) {
            if (str_starts_with($file, $directory) && 1 === preg_match('/\Ainterceptor\.autoload\.[a-f0-9]+\.infection\.php\z/', basename($file))) {
                return new self($file);
            }
        }

        throw new RuntimeException('The mutation worker did not load its expected Infection bootstrap.');
    }

    /** @return list<string> */
    public function options(): array
    {
        return ['-d', 'auto_prepend_file=' . $this->bootstrap];
    }

    /** @return list<string> Test instrumentation files needed by an otherwise restricted child. */
    public function readablePaths(): array
    {
        return [
            \dirname($this->bootstrap),
            \dirname(__DIR__, 3) . '/.kcode/vendor/infection/include-interceptor/src',
        ];
    }
}
