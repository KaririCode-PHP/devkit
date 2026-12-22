<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Command;

use KaririCode\Devkit\Command\ToolReport;
use KaririCode\Devkit\ValueObject\ToolResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ToolReport::class)]
final class ToolReportTest extends TestCase
{
    #[Test]
    public function describesEveryToolInTheOrderOfTheRunThenTheSkippedOnes(): void
    {
        $document = ToolReport::document('analyse', 2, [
            new ToolResult('phpstan', 0, "\033[32m[OK] No errors\033[0m\n", '', 1.23456),
            new ToolResult('psalm', 2, "ERROR: TaintedSql\n", "\033[1mwarning\033[0m on stderr\n", 2.5),
        ], ['phpunit' => '']);

        $this->assertSame([
            'schema_version' => '1.0',
            'command' => 'analyse',
            'passed' => false,
            'exit_code' => 2,
            'total_seconds' => 3.735,
            'tools' => [
                ['tool' => 'phpstan', 'status' => 'passed', 'exit_code' => 0, 'seconds' => 1.235, 'output' => '[OK] No errors'],
                ['tool' => 'psalm', 'status' => 'failed', 'exit_code' => 2, 'seconds' => 2.5, 'output' => "ERROR: TaintedSql\n\nwarning on stderr"],
                ['tool' => 'phpunit', 'status' => 'skipped', 'exit_code' => null, 'seconds' => 0.0, 'output' => ''],
            ],
        ], $document);
    }

    #[Test]
    public function passesOnlyWhenTheCommandExitsWithZero(): void
    {
        $this->assertTrue(ToolReport::document('quality', 0, [])['passed']);
        $this->assertSame([], ToolReport::document('quality', 0, [])['tools']);
        $this->assertFalse(ToolReport::document('quality', 1, [new ToolResult('phpunit', 0, '', '', 0.0)])['passed']);
    }

    #[Test]
    public function removesTheControlSequencesOfATerminal(): void
    {
        $this->assertSame('Tests: 3, Failures: 1', ToolReport::plain("\033[30;42mTests: 3\033[0m, \033[2KFailures: 1\033[?25h"));
        $this->assertSame('plain text', ToolReport::plain('plain text'));
    }
}
