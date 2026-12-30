<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

/**
 * Names the operations of `kcode evidence`, as its command line does, and the bundled scripts that each one runs.
 *
 * @internal
 */
enum EvidenceOperation: string
{
    case Inventory = 'inventory';
    case ExecutionAudit = 'execution-audit';
    case DurationProfile = 'duration-profile';
    case Correlation = 'correlation';
    case Validate = 'validate';
    case Hotspots = 'hotspots';
    case BaselineRegression = 'baseline-regression';
    case ReviewQueue = 'review-queue';
    case VerifyManifest = 'verify-manifest';
    case SkipAudit = 'skip-audit';
    case CoverageOverlap = 'coverage-overlap';
    case MutationOrchestrator = 'mutation-orchestrator';
    case MutationApplicability = 'mutation-applicability';

    /** Runs the tests of the other operations. */
    case SelfTest = 'self-test';

    /** Checks an architecture policy against a digest, without Python. */
    case ArchitecturePolicyCheck = 'architecture-policy-check';

    /** The tests of the bundled scripts, in the order they run. */
    private const array TESTS = [
        'test-mutation-inventory.py',
        'test-mutation-inventory-artifact.py',
        'test-mutation-execution-audit.py',
        'test-phpunit-duration-profile.py',
        'test-mutation-test-correlation.py',
        'test-validate-mutation-evidence.py',
        'test-mutation-test-hotspots.py',
        'test-mutation-baseline-regression.py',
        'test-mutation-review-queue.py',
        'test-verify-mutation-manifest.py',
        'test-mutation-skip-audit.py',
        'test-coverage-overlap-contracts.py',
        'test-mutation-orchestrator.py',
        'test-mutation-runtime-profile.py',
        'test-mutation-applicability.py',
    ];

    /** @return list<string> The bundled Python scripts it runs, in their order */
    public function scripts(): array
    {
        return match ($this) {
            self::Inventory => ['mutation-inventory.py'],
            self::ExecutionAudit => ['mutation-execution-audit.py'],
            self::DurationProfile => ['phpunit-duration-profile.py'],
            self::Correlation => ['mutation-test-correlation.py'],
            self::Validate => ['validate-mutation-evidence.py'],
            self::Hotspots => ['mutation-test-hotspots.py'],
            self::BaselineRegression => ['mutation-baseline-regression.py'],
            self::ReviewQueue => ['mutation-review-queue.py'],
            self::VerifyManifest => ['verify-mutation-manifest.py'],
            self::SkipAudit => ['mutation-skip-audit.py'],
            self::CoverageOverlap => ['coverage-overlap.py'],
            self::MutationOrchestrator => ['mutation-orchestrator.py'],
            self::MutationApplicability => ['mutation-applicability.py'],
            self::SelfTest => self::TESTS,
            self::ArchitecturePolicyCheck => [],
        };
    }
}
