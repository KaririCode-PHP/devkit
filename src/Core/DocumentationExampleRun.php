<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Documentation\CodeExample;
use KaririCode\Devkit\Documentation\ExampleOutcome;
use KaririCode\Devkit\Documentation\ExampleProgram;
use KaririCode\Devkit\Documentation\ExampleRunReport;
use KaririCode\Devkit\Documentation\ExampleStatus;
use KaririCode\Devkit\Exception\DevkitDirectoryNotWritableException;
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
 */
final readonly class DocumentationExampleRun
{
    public const string PRELUDE = 'tests/Documentation/prelude.php';

    /** The time an example may take when the caller sets none. */
    public const int DEFAULT_TIMEOUT_SECONDS = 30;

    /** The longest output an outcome keeps, from its end. */
    private const int OUTPUT_LIMIT = 4000;

    /**
     * @param string       $php            The PHP binary: PHP_BINARY on the host, `php` in the project container
     * @param positive-int $timeoutSeconds The time each example may take
     */
    public function __construct(
        private ProcessExecutor $executor,
        private string $php,
        private int $timeoutSeconds = self::DEFAULT_TIMEOUT_SECONDS,
        private DocumentationExampleCollection $collection = new DocumentationExampleCollection(),
    ) {}

    /** Runs every example of the project, writing the programs into a directory the caller owns and removes. */
    public function run(string $root, string $workDirectory): ExampleRunReport
    {
        if (! is_file($root . '/vendor/autoload.php')) {
            return new ExampleRunReport([], $this->timeoutSeconds, 'vendor/autoload.php is missing: install the project dependencies (composer install).');
        }

        try {
            return new ExampleRunReport($this->outcomes($root, $workDirectory), $this->timeoutSeconds);
        } catch (DevkitDirectoryNotWritableException) {
            return new ExampleRunReport([], $this->timeoutSeconds, 'Cannot write the examples to ' . $workDirectory . '.');
        }
    }

    /** @return list<ExampleOutcome> */
    private function outcomes(string $root, string $workDirectory): array
    {
        $bootstrap = $workDirectory . '/bootstrap.php';
        ProjectFiles::write($bootstrap, $this->bootstrap($root));
        $outcomes = [];
        foreach ($this->collection->collect($root) as $index => $example) {
            if (! $example->runs) {
                $outcomes[] = new ExampleOutcome($example, ExampleStatus::Skipped);

                continue;
            }

            $file = $workDirectory . '/example-' . ($index + 1) . '.php';
            $program = $this->program($example->code);
            ProjectFiles::write($file, $program->code);
            $outcomes[] = $this->outcome($example, $this->execute($file, $bootstrap), $file, $program->offset);
        }

        return $outcomes;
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
     * The program of an example. Code that does not open PHP is preceded by `<?php` and, unless it declares
     * them, by strict types, as KaririCode code is.
     */
    private function program(string $code): ExampleProgram
    {
        if (str_starts_with(ltrim($code), '<?php')) {
            return new ExampleProgram($code . "\n", 0);
        }

        $header = "<?php\n\n" . (str_contains($code, 'strict_types') ? '' : "declare(strict_types=1);\n\n");

        return new ExampleProgram($header . $code . "\n", substr_count($header, "\n"));
    }

    private function execute(string $file, string $bootstrap): ToolResult
    {
        $command = [$this->php, '-d', 'zend.assertions=1', '-d', 'assert.exception=1', '-d', 'display_errors=stderr', '-d', 'log_errors=0', '-d', 'auto_prepend_file=' . $bootstrap, $file];

        return $this->executor->execute('php', $command, true, $this->timeoutSeconds);
    }

    private function outcome(CodeExample $example, ToolResult $result, string $file, int $offset): ExampleOutcome
    {
        $status = match (true) {
            $result->timedOut => ExampleStatus::Timeout,
            ProcessExecutor::NOT_FOUND === $result->exitCode => ExampleStatus::Incomplete,
            $result->success => ExampleStatus::Passed,
            default => ExampleStatus::Failed,
        };
        $output = ExampleStatus::Passed === $status ? '' : $this->relocate(trim($result->stdout . "\n" . $result->stderr), $file, $example, $offset);

        return new ExampleOutcome(
            $example,
            $status,
            $result->exitCode,
            $result->elapsedSeconds,
            \strlen($output) > self::OUTPUT_LIMIT ? '…' . substr($output, -self::OUTPUT_LIMIT) : $output,
        );
    }

    /**
     * The output with the program's path and lines replaced by the example's source and lines, so a message
     * points at the line to change.
     */
    private function relocate(string $output, string $file, CodeExample $example, int $offset): string
    {
        // "file:12", "file on line 12" and the "file(12)" of a stack trace.
        $pattern = '~' . preg_quote($file, '~') . '(?:(?<before>:| on line |\((?=\d+\)))(?<line>\d+))?~';
        $output = preg_replace_callback($pattern, static function (array $match) use ($example, $offset): string {
            $before = $match['before'] ?? '';

            return $example->path . ('' === $before ? '' : \sprintf('%s%d', $before, $example->line + max(0, (int) ($match['line'] ?? '') - 1 - $offset)));
        }, $output) ?? $output;

        return str_replace(\dirname($file) . '/bootstrap.php', 'kcode-bootstrap.php', $output);
    }
}
