<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Mcp;

use InvalidArgumentException;
use KaririCode\Devkit\Exception\InvalidMcpToolCallException;

/**
 * The kcode commands the MCP server exposes, as MCP tools. Each tool is one existing command; none of them
 * changes project source files, runs an arbitrary program, manages containers or attacks an application.
 *
 * @internal
 *
 * @phpstan-type Annotations array{readOnlyHint: bool, destructiveHint: bool, idempotentHint: bool, openWorldHint: bool}
 * @phpstan-type Definition array{0: string, 1: string, 2: list<string>, 3: list<string>, 4: Annotations, 5: bool}
 */
final class ToolCatalog
{
    /** Reads the project, may write reports and caches under .kcode/, and reaches no network. */
    private const array INSPECTS = ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];

    /** As INSPECTS, and also reaches the advisory sources of Composer. */
    private const array INSPECTS_ONLINE = ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => true];

    /** Runs the project's tests, which may write files of their own. */
    private const array RUNS_TESTS = ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];

    /** As RUNS_TESTS, and may also reach the advisory sources of Composer. */
    private const array RUNS_TESTS_ONLINE = ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => true];

    /**
     * Name => title, description, kcode arguments, accepted arguments, annotations, and whether standard
     * output is a JSON document.
     *
     * @var array<string, Definition>
     */
    private const array TOOLS = [
        'quality' => ['Quality pipeline', 'Run the code style check, PHPStan, Psalm, the check of declared configuration and PHPUnit (kcode quality). The report gives each tool its status, exit code and output; exit code 1 when any tool fails.', ['quality', '--json'], [], self::RUNS_TESTS, true],
        'test' => ['Tests', 'Run the PHPUnit tests (kcode test). Narrow them with filter or suite. The report gives the exit code and the PHPUnit output.', ['test', '--json'], ['filter', 'suite'], self::RUNS_TESTS, true],
        'analyse' => ['Static analysis', 'Run PHPStan and Psalm (kcode analyse). The report gives each analyser its status and output, which names file and line.', ['analyse', '--json'], [], self::INSPECTS, true],
        'cs_check' => ['Code style check', 'Report code style violations with PHP-CS-Fixer without changing any file (kcode cs:fix --check).', ['cs:fix', '--check', '--json'], [], self::INSPECTS, true],
        'rector_preview' => ['Refactoring preview', 'Show the changes Rector would make, without changing any file (kcode rector).', ['rector', '--json'], [], self::INSPECTS, true],
        'assure_plan' => ['Assurance plan', 'Show the controls the assurance profile selects, with their commands, without running them (kcode assure --plan).', ['assure', '--plan'], ['profile'], self::INSPECTS, false],
        'assure' => ['Assurance run', 'Run the controls of the assurance profile as one decision (kcode assure): exit code 0 passed, 1 findings, 2 incomplete.', ['assure'], ['profile'], self::RUNS_TESTS_ONLINE, false],
        'dependency_audit' => ['Dependency audit', 'Audit the Composer dependencies for known security advisories (kcode security, composer audit).', ['security'], [], self::INSPECTS_ONLINE, false],
        'secret_scan' => ['Secret scan', 'Search the project files for credential patterns (kcode secret:scan).', ['secret:scan'], [], self::INSPECTS, false],
        'complexity' => ['Complexity budgets', 'Check the complexity budgets of the methods and classes under src/ (kcode complexity).', ['complexity'], [], self::INSPECTS, false],
        'perf_audit' => ['Performance audit', 'Report the loops of the source whose cost grows with the square of their array, by rules each proved by measurement (kcode perf:audit --json). Exit code 0 passed, 1 findings, 2 incomplete.', ['perf:audit', '--json'], [], self::INSPECTS, true],
        'docs_lint' => ['Documentation lint', 'Check the Markdown structure and the local links of the documentation (kcode docs:lint).', ['docs:lint'], [], self::INSPECTS, true],
        'docs_verify' => ['Documentation structure', 'Check the minimum documentation structure of the package (kcode docs:verify).', ['docs:verify'], [], self::INSPECTS, true],
        'docs_references' => ['Documentation anchors', 'Check the local Markdown anchors of the documentation (kcode docs:references).', ['docs:references'], [], self::INSPECTS, true],
        'docs_examples' => ['Documentation examples', 'Run the PHP examples of the README, of docs/ and of the docblocks, each in a fresh PHP process (kcode docs:examples:run). The report gives each example its file, line, status and output; exit code 1 when one fails, 2 when they cannot run.', ['docs:examples:run', '--json'], [], self::RUNS_TESTS, true],
        'docs_architecture' => ['Declaration architecture', 'Index declaration dependencies, coupling and cycles of the PHP source (kcode docs:architecture).', ['docs:architecture'], [], self::INSPECTS, true],
        'commands' => ['Command list', 'List every kcode command of this version, including those this server does not expose (kcode --help --json).', ['--help', '--json'], [], self::INSPECTS, true],
    ];

    /** Accepted argument => its JSON Schema and the kcode option it becomes. */
    private const array ARGUMENTS = [
        'filter' => [['type' => 'string', 'minLength' => 1, 'maxLength' => 256, 'description' => 'Run only the tests whose name matches this PHPUnit filter'], '--filter='],
        'suite' => [['type' => 'string', 'pattern' => '^[A-Za-z0-9_.-]{1,64}$', 'description' => 'Run only this PHPUnit test suite'], '--suite='],
        'profile' => [['type' => 'string', 'enum' => ['fast', 'standard'], 'description' => 'The assurance profile; the project default when absent'], '--profile='],
    ];

    /** A filter value: no control character. */
    private const string TEXT = '/\A[^\x00-\x1f\x7f]{1,256}\z/u';

    public function has(string $name): bool
    {
        return isset(self::TOOLS[$name]);
    }

    /** Whether the standard output of the tool's command is a JSON document. */
    public function printsJson(string $name): bool
    {
        return self::TOOLS[$name][5] ?? false;
    }

    /**
     * The MCP Tool objects, in a fixed order.
     *
     * @return list<array<string, mixed>>
     */
    public function tools(): array
    {
        $tools = [];

        foreach (self::TOOLS as $name => [$title, $description, , $accepted, $annotations]) {
            $tools[] = [
                'name' => $name,
                'title' => $title,
                'description' => $description,
                'inputSchema' => $this->inputSchema($accepted),
                'outputSchema' => self::outputSchema(),
                'annotations' => ['title' => $title, ...$annotations],
            ];
        }

        return $tools;
    }

    /**
     * The kcode arguments of a call, with the values the caller gave.
     *
     * @param array<array-key, mixed> $arguments The `arguments` of the MCP call
     * @return list<string>
     * @throws InvalidArgumentException With a message that names the argument that is not accepted
     */
    public function command(string $name, array $arguments): array
    {
        $definition = self::TOOLS[$name] ?? throw InvalidMcpToolCallException::unknownTool($name);
        $command = $definition[2];

        foreach (array_keys($arguments) as $argument) {
            $key = (string) $argument;

            if (! \in_array($key, $definition[3], true)) {
                throw InvalidMcpToolCallException::unknownArgument($name, $key);
            }

            $command[] = self::ARGUMENTS[$key][1] . $this->value($key, $arguments[$argument]);
        }

        return $command;
    }

    /** @return array<string, mixed> */
    public static function outputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'exit_code' => ['type' => 'integer', 'description' => 'The exit code of the kcode command'],
                'passed' => ['type' => 'boolean', 'description' => 'Whether the exit code is 0'],
                'output' => ['type' => 'string', 'description' => 'The text the command printed, without terminal colour codes; for a JSON command, its standard error only'],
                'truncated' => ['type' => 'boolean', 'description' => 'Whether the beginning of the output was left out to respect the size limit'],
                'report' => ['description' => 'The JSON document the command printed, when it prints one'],
            ],
            'required' => ['exit_code', 'passed', 'output', 'truncated'],
        ];
    }

    /**
     * @param list<string> $accepted
     * @return array<string, mixed>
     */
    private function inputSchema(array $accepted): array
    {
        $properties = [];

        foreach ($accepted as $argument) {
            $properties[$argument] = self::ARGUMENTS[$argument][0];
        }

        return ['type' => 'object', 'properties' => (object) $properties, 'additionalProperties' => false];
    }

    /** @throws InvalidArgumentException */
    private function value(string $argument, mixed $value): string
    {
        $valid = \is_string($value) && match ($argument) {
            'suite' => 1 === preg_match('/\A[A-Za-z0-9_.-]{1,64}\z/', $value),
            'profile' => \in_array($value, ['fast', 'standard'], true),
            default => 1 === preg_match(self::TEXT, $value),
        };

        if (! $valid) {
            throw match ($argument) {
                'suite' => InvalidMcpToolCallException::suiteInvalid(),
                'profile' => InvalidMcpToolCallException::profileInvalid(),
                default => InvalidMcpToolCallException::filterInvalid(),
            };
        }

        return $value;
    }
}
