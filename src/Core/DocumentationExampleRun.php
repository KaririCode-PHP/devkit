<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\ValueObject\ToolResult;

/**
 * Runs the examples of a project's documentation (KaririCode Specification §17.3). Each example runs in a
 * fresh PHP process, after the Composer autoloader and, when the project has one,
 * tests/Documentation/prelude.php (the fixtures its examples share), with assertions on and every notice,
 * warning and deprecation turned into an error. It passes when it exits 0. A sketch (`// illustrative`) is
 * not run, and is reported as skipped.
 *
 * This runs the project's own code, as its tests do: run it on a checkout you trust.
 *
 * @internal
 *
 * @phpstan-import-type Example from DocumentationExampleCollection
 * @phpstan-type Outcome array{path: string, line: int, status: 'passed'|'failed'|'timeout'|'incomplete'|'skipped',
 *     exitCode: int|null, elapsedSeconds: float, output: string}
 * @phpstan-type Report array{schemaVersion: string, status: 'passed'|'failed'|'incomplete', message: string,
 *     timeoutSeconds: int, summary: array{examples: int, run: int, skipped: int, passed: int, failed: int},
 *     examples: list<Outcome>}
 */
final readonly class DocumentationExampleRun
{
    public const string PRELUDE = 'tests/Documentation/prelude.php';

    /** The longest output an outcome keeps, from its end. */
    private const int OUTPUT_LIMIT = 4000;

    /**
     * @param string       $php            The PHP binary: PHP_BINARY on the host, `php` in the project container
     * @param positive-int $timeoutSeconds The time each example may take
     */
    public function __construct(
        private ProcessExecutor $executor,
        private string $php,
        private int $timeoutSeconds = 30,
        private DocumentationExampleCollection $collection = new DocumentationExampleCollection(),
    ) {}

    /**
     * Runs every example of the project, writing the programs into a directory the caller owns and removes.
     *
     * @return Report
     */
    public function run(string $root, string $workDirectory): array
    {
        if (! is_file($root . '/vendor/autoload.php')) {
            return $this->report([], 'vendor/autoload.php is missing: install the project dependencies (composer install).');
        }

        if (! is_dir($workDirectory) || ! is_writable($workDirectory)) {
            return $this->report([], 'Cannot write the examples to ' . $workDirectory . '.');
        }

        $bootstrap = $workDirectory . '/bootstrap.php';
        file_put_contents($bootstrap, $this->bootstrap($root));
        $outcomes = [];
        foreach ($this->collection->collect($root) as $index => $example) {
            if (! $example['runs']) {
                $outcomes[] = ['path' => $example['path'], 'line' => $example['line'], 'status' => 'skipped', 'exitCode' => null, 'elapsedSeconds' => 0.0, 'output' => ''];

                continue;
            }

            $file = $workDirectory . '/example-' . ($index + 1) . '.php';
            [$program, $offset] = $this->program($example['code']);
            file_put_contents($file, $program);
            $outcomes[] = $this->outcome($example, $this->execute($file, $bootstrap), $file, $offset);
        }

        return $this->report($outcomes, '');
    }

    /**
     * What runs before every example: the error handler, the autoloader and the prelude.
     */
    private function bootstrap(string $root): string
    {
        $lines = [
            '<?php',
            '',
            '// Written by kcode docs:examples:run. A notice, a warning or a deprecation fails the example.',
            'error_reporting(E_ALL);',
            'set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {',
            '    if (0 === (error_reporting() & $severity)) {',
            '        return false;',
            '    }',
            '    throw new ErrorException($message, 0, $severity, $file, $line);',
            '});',
            'require ' . var_export($root . '/vendor/autoload.php', true) . ';',
        ];
        if (is_file($root . '/' . self::PRELUDE)) {
            $lines[] = 'require ' . var_export($root . '/' . self::PRELUDE, true) . ';';
        }

        return implode("\n", $lines) . "\n";
    }

    /**
     * The program of an example, and the number of lines written before its code. Code that does not open
     * PHP is preceded by `<?php` and, unless it declares them, by strict types, as KaririCode code is.
     *
     * @return array{string, int}
     */
    private function program(string $code): array
    {
        if (str_starts_with(ltrim($code), '<?php')) {
            return [$code . "\n", 0];
        }

        $header = "<?php\n\n" . (str_contains($code, 'strict_types') ? '' : "declare(strict_types=1);\n\n");

        return [$header . $code . "\n", substr_count($header, "\n")];
    }

    private function execute(string $file, string $bootstrap): ToolResult
    {
        $command = [$this->php, '-d', 'zend.assertions=1', '-d', 'assert.exception=1', '-d', 'display_errors=stderr', '-d', 'log_errors=0', '-d', 'auto_prepend_file=' . $bootstrap, $file];

        return $this->executor->execute('php', $command, true, $this->timeoutSeconds);
    }

    /**
     * @param Example $example
     * @return Outcome
     */
    private function outcome(array $example, ToolResult $result, string $file, int $offset): array
    {
        $status = match (true) {
            $result->timedOut => 'timeout',
            127 === $result->exitCode => 'incomplete',
            $result->success => 'passed',
            default => 'failed',
        };
        $output = 'passed' === $status ? '' : $this->relocate(trim($result->stdout . "\n" . $result->stderr), $file, $example, $offset);

        return [
            'path' => $example['path'],
            'line' => $example['line'],
            'status' => $status,
            'exitCode' => $result->exitCode,
            'elapsedSeconds' => $result->elapsedSeconds,
            'output' => \strlen($output) > self::OUTPUT_LIMIT ? '…' . substr($output, -self::OUTPUT_LIMIT) : $output,
        ];
    }

    /**
     * The output with the program's path and lines replaced by the example's source and lines, so a message
     * points at the line to change.
     *
     * @param Example $example
     */
    private function relocate(string $output, string $file, array $example, int $offset): string
    {
        // "file:12", "file on line 12" and the "file(12)" of a stack trace.
        $pattern = '~' . preg_quote($file, '~') . '(?::(\d+)| on line (\d+)|\((\d+)\))?~';
        $output = preg_replace_callback($pattern, static function (array $match) use ($example, $offset): string {
            $form = match (true) {
                '' !== ($match[1] ?? '') => [':%d', $match[1]],
                '' !== ($match[2] ?? '') => [' on line %d', $match[2]],
                '' !== ($match[3] ?? '') => ['(%d)', $match[3]],
                default => null,
            };

            return $example['path'] . (null === $form ? '' : \sprintf($form[0], $example['line'] + max(0, (int) $form[1] - 1 - $offset)));
        }, $output) ?? $output;

        return str_replace(\dirname($file) . '/bootstrap.php', 'kcode-bootstrap.php', $output);
    }

    /**
     * @param list<Outcome> $outcomes
     * @return Report
     */
    private function report(array $outcomes, string $message): array
    {
        $statuses = array_column($outcomes, 'status');
        $passed = \count(array_keys($statuses, 'passed', true));
        $skipped = \count(array_keys($statuses, 'skipped', true));
        $failed = \count($outcomes) - $passed - $skipped;

        return [
            'schemaVersion' => '1.0',
            'status' => match (true) {
                '' !== $message, \in_array('incomplete', $statuses, true) => 'incomplete',
                $failed > 0 => 'failed',
                default => 'passed',
            },
            'message' => $message,
            'timeoutSeconds' => $this->timeoutSeconds,
            'summary' => [
                'examples' => \count($outcomes),
                'run' => \count($outcomes) - $skipped,
                'skipped' => $skipped,
                'passed' => $passed,
                'failed' => $failed,
            ],
            'examples' => $outcomes,
        ];
    }
}
