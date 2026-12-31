<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use KaririCode\Devkit\Security\ComposerAuditAdapter;
use KaririCode\Devkit\Security\GitleaksAdapter;
use KaririCode\Devkit\Security\PsalmTaintAdapter;
use KaririCode\Devkit\Security\RuleEngine;
use KaririCode\Devkit\Security\SemgrepAdapter;

/**
 * Decides which providers an owner configuration may name for `security:scan`, and which release of each it may pin.
 *
 * @internal
 */
enum SupportedProvider: string
{
    case ProjectAudit = ComposerAuditAdapter::PROJECT;
    case ToolchainAudit = ComposerAuditAdapter::TOOLCHAIN;
    case Gitleaks = GitleaksAdapter::ID;
    case PsalmTaint = PsalmTaintAdapter::ID;
    case Semgrep = SemgrepAdapter::ID;
    case SemgrepConfiguration = SemgrepAdapter::CONFIGURATION;
    case OpenGrep = SemgrepAdapter::OPENGREP;
    case OpenGrepConfiguration = SemgrepAdapter::OPENGREP_CONFIGURATION;

    public function supports(string $version): bool
    {
        return match ($this) {
            self::ProjectAudit, self::ToolchainAudit => ComposerAuditAdapter::supports($version),
            self::Gitleaks => GitleaksAdapter::supports($version),
            self::PsalmTaint => PsalmTaintAdapter::supports($version),
            self::Semgrep, self::SemgrepConfiguration => RuleEngine::Semgrep->supports($version),
            self::OpenGrep, self::OpenGrepConfiguration => RuleEngine::OpenGrep->supports($version),
        };
    }

    /** The releases that are supported, for the owner whose configuration pins another one. */
    public function requirement(): string
    {
        return match ($this) {
            self::ProjectAudit, self::ToolchainAudit => 'Composer, a stable 2.x release from 2.8.0',
            self::Gitleaks => 'Gitleaks, a stable 8.x release from 8.25.0',
            self::PsalmTaint => 'Psalm, a stable 6.x release',
            self::Semgrep, self::SemgrepConfiguration => 'Semgrep, a stable 1.x release from 1.188.0',
            self::OpenGrep, self::OpenGrepConfiguration => 'OpenGrep 2.2.0',
        };
    }
}
