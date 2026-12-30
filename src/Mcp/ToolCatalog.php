<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Mcp;

use KaririCode\Devkit\Exception\InvalidMcpToolCallException;

/**
 * The kcode commands the MCP server exposes, as MCP tools. Each tool is one existing command; none of them
 * changes project source files, runs an arbitrary program, manages containers or attacks an application.
 *
 * @internal
 */
final readonly class ToolCatalog
{
    /**
     * @param string|null $name The name a call gives, or null when it gives none
     * @throws InvalidMcpToolCallException When no tool has the name
     */
    public function tool(?string $name): Tool
    {
        foreach ($this->tools() as $tool) {
            if ($name === $tool->name) {
                return $tool;
            }
        }

        throw InvalidMcpToolCallException::unknownTool($name);
    }

    /**
     * Every tool, in a fixed order.
     *
     * @return list<Tool>
     */
    public function tools(): array
    {
        return [
            new Tool(
                name: 'quality',
                title: 'Quality pipeline',
                description: 'Run the code style check, PHPStan, Psalm, the check of declared configuration and PHPUnit (kcode quality). The report gives each tool its status, exit code and output; exit code 1 when any tool fails.',
                command: ['quality', '--json'],
                effect: ToolEffect::RunsTests,
                printsJson: true,
            ),
            new Tool(
                name: 'test',
                title: 'Tests',
                description: 'Run the PHPUnit tests (kcode test). Narrow them with filter or suite. The report gives the exit code and the PHPUnit output.',
                command: ['test', '--json'],
                effect: ToolEffect::RunsTests,
                arguments: [ToolArgument::Filter, ToolArgument::Suite],
                printsJson: true,
            ),
            new Tool(
                name: 'analyse',
                title: 'Static analysis',
                description: 'Run PHPStan and Psalm (kcode analyse). The report gives each analyser its status and output, which names file and line.',
                command: ['analyse', '--json'],
                effect: ToolEffect::Inspects,
                printsJson: true,
            ),
            new Tool(
                name: 'cs_check',
                title: 'Code style check',
                description: 'Report code style violations with PHP-CS-Fixer without changing any file (kcode cs:fix --check).',
                command: ['cs:fix', '--check', '--json'],
                effect: ToolEffect::Inspects,
                printsJson: true,
            ),
            new Tool(
                name: 'rector_preview',
                title: 'Refactoring preview',
                description: 'Show the changes Rector would make, without changing any file (kcode rector).',
                command: ['rector', '--json'],
                effect: ToolEffect::Inspects,
                printsJson: true,
            ),
            new Tool(
                name: 'assure_plan',
                title: 'Assurance plan',
                description: 'Show the controls the assurance profile selects, with their commands, without running them (kcode assure --plan).',
                command: ['assure', '--plan'],
                effect: ToolEffect::Inspects,
                arguments: [ToolArgument::Profile],
            ),
            new Tool(
                name: 'assure',
                title: 'Assurance run',
                description: 'Run the controls of the assurance profile as one decision (kcode assure): exit code 0 passed, 1 findings, 2 incomplete.',
                command: ['assure'],
                effect: ToolEffect::RunsTestsOnline,
                arguments: [ToolArgument::Profile],
            ),
            new Tool(
                name: 'dependency_audit',
                title: 'Dependency audit',
                description: 'Audit the Composer dependencies for known security advisories (kcode security, composer audit).',
                command: ['security'],
                effect: ToolEffect::InspectsOnline,
            ),
            new Tool(
                name: 'secret_scan',
                title: 'Secret scan',
                description: 'Search the project files for credential patterns (kcode secret:scan).',
                command: ['secret:scan'],
                effect: ToolEffect::Inspects,
            ),
            new Tool(
                name: 'complexity',
                title: 'Complexity budgets',
                description: 'Check the complexity budgets of the methods and classes under src/ (kcode complexity).',
                command: ['complexity'],
                effect: ToolEffect::Inspects,
            ),
            new Tool(
                name: 'perf_audit',
                title: 'Performance audit',
                description: 'Report the loops of the source whose cost grows with the square of their array, by rules each proved by measurement (kcode perf:audit --json). Exit code 0 passed, 1 findings, 2 incomplete.',
                command: ['perf:audit', '--json'],
                effect: ToolEffect::Inspects,
                printsJson: true,
            ),
            new Tool(
                name: 'docs_lint',
                title: 'Documentation lint',
                description: 'Check the Markdown structure and the local links of the documentation (kcode docs:lint).',
                command: ['docs:lint'],
                effect: ToolEffect::Inspects,
                printsJson: true,
            ),
            new Tool(
                name: 'docs_verify',
                title: 'Documentation structure',
                description: 'Check the minimum documentation structure of the package (kcode docs:verify).',
                command: ['docs:verify'],
                effect: ToolEffect::Inspects,
                printsJson: true,
            ),
            new Tool(
                name: 'docs_references',
                title: 'Documentation anchors',
                description: 'Check the local Markdown anchors of the documentation (kcode docs:references).',
                command: ['docs:references'],
                effect: ToolEffect::Inspects,
                printsJson: true,
            ),
            new Tool(
                name: 'docs_examples',
                title: 'Documentation examples',
                description: 'Run the PHP examples of the README, of docs/ and of the docblocks, each in a fresh PHP process (kcode docs:examples:run). The report gives each example its file, line, status and output; exit code 1 when one fails, 2 when they cannot run.',
                command: ['docs:examples:run', '--json'],
                effect: ToolEffect::RunsTests,
                printsJson: true,
            ),
            new Tool(
                name: 'docs_architecture',
                title: 'Declaration architecture',
                description: 'Index declaration dependencies, coupling and cycles of the PHP source (kcode docs:architecture).',
                command: ['docs:architecture'],
                effect: ToolEffect::Inspects,
                printsJson: true,
            ),
            new Tool(
                name: 'commands',
                title: 'Command list',
                description: 'List every kcode command of this version, including those this server does not expose (kcode --help --json).',
                command: ['--help', '--json'],
                effect: ToolEffect::Inspects,
                printsJson: true,
            ),
        ];
    }
}
