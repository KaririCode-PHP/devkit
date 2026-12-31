<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Integration;

use const JSON_THROW_ON_ERROR;

use KaririCode\Devkit\Command\McpCommand;
use KaririCode\Devkit\Mcp\McpProtocol;
use KaririCode\Devkit\Mcp\McpServer;
use KaririCode\Devkit\Mcp\ToolCatalog;
use KaririCode\Devkit\Tests\Integration\Support\KcodeTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use stdClass;

/**
 * `kcode mcp` as an MCP client meets it: a process that reads one JSON-RPC message per line on standard
 * input, answers on standard output and runs each tool as a child of the same launcher. The tools are
 * the stand-ins the fake Composer installs.
 */
#[CoversClass(McpCommand::class)]
#[CoversClass(McpServer::class)]
#[CoversClass(McpProtocol::class)]
final class McpCommandTest extends KcodeTestCase
{
    #[Test]
    public function analysisKeepsTheCliDecisionAndReportsTimePerCall(): void
    {
        $this->assertSame(0, $this->kcode(['init'])['exitCode']);
        $bin = $this->projectRoot . '/.kcode/vendor/bin/';
        $this->assertAnalysisParity(0, ['passed', 'passed']);

        file_put_contents($bin . 'phpstan', "#!/bin/sh\necho analysis-failed\nexit 1\n");
        unlink($bin . 'psalm');
        $this->assertAnalysisParity(1, ['failed', 'skipped']);
    }

    /** @param list<string> $statuses */
    private function assertAnalysisParity(int $exit, array $statuses): void
    {
        $cli = $this->kcode(['analyse', '--json']);
        $this->assertSame($exit, $cli['exitCode'], $cli['stderr']);
        $expected = json_decode($cli['stdout'], true, 64, JSON_THROW_ON_ERROR);
        $meta = ['io.modelcontextprotocol/protocolVersion' => '2026-07-28', 'io.modelcontextprotocol/clientCapabilities' => new stdClass()];
        $server = $this->kcode(['mcp'], null, [], $this->lines([
            ['jsonrpc' => '2.0', 'id' => 'analysis', 'method' => 'tools/call', 'params' => ['name' => 'analyse', 'arguments' => [], '_meta' => $meta]],
        ]));
        $this->assertSame(0, $server['exitCode'], $server['stderr']);
        [$reply] = $this->responses($server['stdout']);
        $this->assertSame('analysis', $reply['id']);
        $call = $reply['result']['structuredContent'];
        $this->assertSame($exit, $call['exit_code']);
        $this->assertSame(0 === $exit, $call['passed']);
        $this->assertSame($exit, $expected['exit_code']);
        $this->assertSame(0 === $exit, $expected['passed']);
        $this->assertSame(['phpstan', 'psalm'], array_column($expected['tools'], 'tool'));
        $this->assertSame($statuses, array_column($expected['tools'], 'status'));
        $this->assertSame($this->withoutTimings($expected), $this->withoutTimings($call['report']));
    }

    /**
     * Validate each clock independently before comparing the two reports.
     *
     * @param array<string, mixed> $report
     * @return array<string, mixed>
     */
    private function withoutTimings(array $report): array
    {
        $sum = 0.0;
        foreach ($report['tools'] as $index => $tool) {
            $this->assertTrue(\is_int($tool['seconds']) || \is_float($tool['seconds']));
            $this->assertGreaterThanOrEqual(0, $tool['seconds']);
            if ('skipped' === $tool['status']) {
                $this->assertSame(0.0, (float) $tool['seconds']);
                $this->assertNull($tool['exit_code']);
            }
            $sum += $tool['seconds'];
            unset($report['tools'][$index]['seconds']);
        }
        $this->assertEqualsWithDelta($sum, $report['total_seconds'], 0.000001);
        unset($report['total_seconds']);

        return $report;
    }

    #[Test]
    public function servesAStatefulClientThroughTheLauncher(): void
    {
        $result = $this->kcode(['mcp'], null, [], $this->lines([
            ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => ['protocolVersion' => '2025-11-25', 'capabilities' => [], 'clientInfo' => ['name' => 'test', 'version' => '1']]],
            ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'],
            ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list'],
            ['jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/call', 'params' => ['name' => 'quality', 'arguments' => []]],
            ['jsonrpc' => '2.0', 'id' => 4, 'method' => 'tools/call', 'params' => ['name' => 'test', 'arguments' => ['filter' => 'testExample']]],
        ]));

        $this->assertSame(0, $result['exitCode'], $result['stderr']);
        $this->assertStringContainsString('kcode MCP server: serving the tools on stdio.', $result['stderr']);
        $responses = $this->responses($result['stdout']);
        $this->assertSame([1, 2, 3, 4], array_column($responses, 'id'));
        $this->assertSame('2025-11-25', $responses[0]['result']['protocolVersion']);
        $this->assertCount(17, $responses[1]['result']['tools']);

        $quality = $responses[2]['result']['structuredContent'];
        $this->assertSame(0, $quality['exit_code']);
        $this->assertTrue($quality['passed']);
        $this->assertSame(['cs-fixer', 'phpstan', 'psalm', 'phpunit', 'config-providers'], array_column($quality['report']['tools'], 'tool'));
        $this->assertStringContainsString('Installing the toolchain', $quality['output']);

        $test = $responses[3]['result']['structuredContent'];
        $this->assertSame('phpunit', $test['report']['tools'][0]['tool']);
        $this->assertStringContainsString('--filter=testExample', $test['report']['tools'][0]['output']);
    }

    #[Test]
    public function servesAStatelessClient(): void
    {
        $meta = ['io.modelcontextprotocol/protocolVersion' => '2026-07-28', 'io.modelcontextprotocol/clientCapabilities' => new stdClass()];
        $result = $this->kcode(['mcp'], null, [], $this->lines([
            ['jsonrpc' => '2.0', 'id' => 'discover', 'method' => 'server/discover', 'params' => ['_meta' => $meta]],
            ['jsonrpc' => '2.0', 'id' => 'style', 'method' => 'tools/call', 'params' => ['name' => 'cs_check', 'arguments' => [], '_meta' => $meta]],
            ['jsonrpc' => '2.0', 'id' => 'list', 'method' => 'tools/call', 'params' => ['name' => 'commands', 'arguments' => [], '_meta' => $meta]],
        ]));

        $this->assertSame(0, $result['exitCode'], $result['stderr']);
        [$discover, $style, $list] = $this->responses($result['stdout']);
        $this->assertSame(['2026-07-28'], $discover['result']['supportedVersions']);
        $this->assertSame('complete', $style['result']['resultType']);
        $this->assertSame('cs-fixer', $style['result']['structuredContent']['report']['tools'][0]['tool']);
        $this->assertStringContainsString('--dry-run', $style['result']['structuredContent']['report']['tools'][0]['output']);
        $this->assertContains('mcp', array_column($list['result']['structuredContent']['report']['commands'], 'name'));
    }

    #[Test]
    public function answersTheSharedWireVectorsThroughTheLauncher(): void
    {
        /** @var array{vectors: list<array{name: string, line: string, answer: array<string, mixed>|null}>} $file */
        $file = json_decode((string) file_get_contents(__DIR__ . '/../Fixtures/mcp/wire-vectors.json'), true, 64, JSON_THROW_ON_ERROR);
        $result = $this->kcode(['mcp'], null, [], implode("\n", array_column($file['vectors'], 'line')) . "\n");

        $this->assertSame(0, $result['exitCode'], $result['stderr']);
        // An error without an id says which line it answers only by its place.
        $expected = array_values(array_filter(array_column($file['vectors'], 'answer')));
        $this->assertSame(
            array_map(static fn(array $answer): array => [\array_key_exists('id', $answer), $answer['id'] ?? null, $answer['code'] ?? null], $expected),
            array_map(static fn(array $answer): array => [\array_key_exists('id', $answer), $answer['id'] ?? null, $answer['error']['code'] ?? null], $this->responses($result['stdout'])),
        );
    }

    #[Test]
    public function servesOutsideAProjectAndLetsEachToolReportWhatItNeeds(): void
    {
        $outside = \dirname($this->projectRoot);
        $result = $this->kcode(['mcp'], $outside, [], $this->lines([
            ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => ['protocolVersion' => '2025-11-25', 'capabilities' => [], 'clientInfo' => ['name' => 'test', 'version' => '1']]],
            ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'],
            ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/call', 'params' => ['name' => 'quality', 'arguments' => []]],
            ['jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/call', 'params' => ['name' => 'commands', 'arguments' => []]],
        ]));

        $this->assertSame(0, $result['exitCode'], $result['stderr']);
        [, $quality, $commands] = $this->responses($result['stdout']);
        // The command that needs a project is started all the same, in the directory of the server, and says why it stops.
        $this->assertSame([2, false], [$quality['result']['structuredContent']['exit_code'], $quality['result']['structuredContent']['passed']]);
        $this->assertStringContainsString(\sprintf('No composer.json found in "%s". Run from a PHP project root.', $outside), $quality['result']['structuredContent']['output']);
        $this->assertSame(0, $commands['result']['structuredContent']['exit_code']);
        $this->assertContains('mcp', array_column($commands['result']['structuredContent']['report']['commands'], 'name'));
        $this->assertSame('', $this->composerCalls());
    }

    #[Test]
    public function printsItsUsageAndTheProtocolRevisionsItSpeaks(): void
    {
        $result = $this->kcode(['mcp', '--help']);

        $this->assertSame(0, $result['exitCode'], $result['stderr']);
        $this->assertSame(
            "Usage: kcode [--docker|--no-docker] mcp\n"
            . "Serves MCP on standard input and output until the client closes standard input.\n"
            . \sprintf("Protocol revisions: %s, and the handshake of %s.\n", McpProtocol::REVISION, implode(', ', McpProtocol::HANDSHAKE_REVISIONS)),
            $result['stdout'],
        );
    }

    #[Test]
    public function exposesOnlyCommandsTheLauncherLists(): void
    {
        $catalog = json_decode($this->kcode(['--help', '--json'], \dirname($this->projectRoot))['stdout'], true, 64, JSON_THROW_ON_ERROR);
        $this->assertIsArray($catalog);
        $this->assertIsArray($catalog['commands']);
        $listed = array_column($catalog['commands'], 'name');

        foreach (new ToolCatalog()->tools() as $tool) {
            if ('--help' !== $tool->command[0]) {
                $this->assertContains($tool->command[0], $listed, $tool->name);
            }
        }
    }

    #[Group('fail-closed')]
    #[Test]
    public function isRefusedInUntrustedModeAndTakesNoArgument(): void
    {
        $untrusted = $this->kcode(['mcp'], null, ['KCODE_UNTRUSTED' => '1'], "{\"jsonrpc\":\"2.0\",\"id\":1,\"method\":\"ping\"}\n");
        $this->assertSame(2, $untrusted['exitCode']);
        $this->assertSame('', $untrusted['stdout']);

        $extra = $this->kcode(['mcp', '--port=8080']);
        $this->assertSame(2, $extra['exitCode']);
        $this->assertStringContainsString('mcp takes no argument', $extra['stderr']);
    }

    /** @param list<array<string, mixed>> $messages */
    private function lines(array $messages): string
    {
        return implode('', array_map(static fn(array $message): string => json_encode($message, JSON_THROW_ON_ERROR) . "\n", $messages));
    }

    /** @return list<array<string, mixed>> */
    private function responses(string $stdout): array
    {
        $responses = [];

        foreach (explode("\n", trim($stdout)) as $line) {
            $response = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
            $this->assertIsArray($response);
            $responses[] = $response;
        }

        return $responses;
    }
}
