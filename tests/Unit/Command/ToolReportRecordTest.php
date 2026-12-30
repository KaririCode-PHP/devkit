<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Command;

use KaririCode\Devkit\Command\ToolReportRecord;
use KaririCode\Devkit\Command\ToolStatus;
use KaririCode\Devkit\ValueObject\ToolResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ToolReportRecord::class)]
#[CoversClass(ToolStatus::class)]
final class ToolReportRecordTest extends TestCase
{
    #[Test]
    public function describesEveryToolInTheOrderOfTheRunThenTheSkippedOnes(): void
    {
        $document = ToolReportRecord::fields('analyse', 2, [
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
        $this->assertTrue(ToolReportRecord::fields('quality', 0, [])['passed']);
        $this->assertSame([], ToolReportRecord::fields('quality', 0, [])['tools']);
        $this->assertFalse(ToolReportRecord::fields('quality', 1, [new ToolResult('phpunit', 0, '', '', 0.0)])['passed']);
    }
}
