<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\ValueObject\QualityTool;

/**
 * Names each control `kcode assure` can run: one existing kcode command, whose exit status is its result. The cases
 * are in the order of a run. Nothing here runs a command.
 *
 * @internal
 */
enum AssuranceControl: string
{
    case Style = 'style';
    case StaticAnalysis = 'static-analysis';
    case Tests = 'tests';
    case Mutation = 'mutation';
    case Complexity = 'complexity';
    case Performance = 'performance';
    case Architecture = 'architecture';
    case Documentation = 'documentation';
    case Dependencies = 'dependencies';
    case Secrets = 'secrets';
    case SecurityScan = 'security-scan';

    private const array COMMANDS = [
        self::Style->value => ['cs:fix', '--check'],
        self::StaticAnalysis->value => ['analyse'],
        self::Tests->value => ['test'],
        self::Mutation->value => ['run', 'infection'],
        self::Complexity->value => ['complexity'],
        self::Performance->value => ['perf:audit', '--json'],
        self::Architecture->value => ['docs:architecture'],
        self::Documentation->value => ['docs:export'],
        self::Dependencies->value => ['security'],
        self::Secrets->value => ['secret:scan'],
        self::SecurityScan->value => ['security:scan'],
    ];

    /** Exit statuses that report findings: PHPStan, PHPUnit for failed tests and every other kcode command end with 1. */
    private const int FINDINGS = 1;
    private const int PSALM_ISSUES = 2;
    private const int PHPUNIT_ERRORS = 2;

    /** PHP CS Fixer ends with the sum of these. */
    private const int INVALID_SYNTAX = 4;
    private const int NEEDS_FIXING = 8;

    /** `composer audit` ends with the sum of these. */
    private const int VULNERABLE = 1;
    private const int ABANDONED = 2;

    /** The group a report lists the control under. */
    public function category(): string
    {
        return match ($this) {
            self::Style, self::StaticAnalysis, self::Tests, self::Mutation => 'quality',
            self::Complexity => 'complexity',
            self::Performance => 'performance',
            self::Architecture => 'architecture',
            self::Documentation => 'documentation',
            self::Dependencies, self::Secrets, self::SecurityScan => 'security',
        };
    }

    /** @return list<string> The kcode command and the arguments it always has */
    public function command(): array
    {
        return self::COMMANDS[$this->value];
    }

    /** @return list<QualityTool> The tools without which the command cannot run; empty when the command finds that out itself */
    public function runners(): array
    {
        return match ($this) {
            self::Style => [QualityTool::CsFixer],
            self::StaticAnalysis => [QualityTool::PhpStan, QualityTool::Psalm],
            self::Tests => [QualityTool::PhpUnit],
            self::Dependencies => [QualityTool::ComposerAudit],
            default => [],
        };
    }

    /** @return list<int> The exit statuses with which the command reports findings */
    public function findingStatuses(): array
    {
        return match ($this) {
            self::Style => [self::INVALID_SYNTAX, self::NEEDS_FIXING, self::INVALID_SYNTAX + self::NEEDS_FIXING],
            self::StaticAnalysis => [self::FINDINGS, self::PSALM_ISSUES],
            self::Tests => [self::FINDINGS, self::PHPUNIT_ERRORS],
            self::Dependencies => [self::VULNERABLE, self::ABANDONED, self::VULNERABLE + self::ABANDONED],
            default => [self::FINDINGS],
        };
    }

    /** Whether the command runs on the host also when the tools run in the container. */
    public function isHostOnly(): bool
    {
        return \in_array($this, [self::Architecture, self::Documentation, self::SecurityScan], true);
    }

    /** @return list<ReportFile> What the command leaves in the evidence directory */
    public function reports(): array
    {
        return match ($this) {
            self::SecurityScan => [ReportFile::SecurityEvidence, ReportFile::SecuritySarif],
            self::Performance => [ReportFile::PerformanceEvidence, ReportFile::PerformanceSarif],
            self::Architecture => [ReportFile::Architecture],
            self::Documentation => [ReportFile::Knowledge],
            default => [],
        };
    }
}
