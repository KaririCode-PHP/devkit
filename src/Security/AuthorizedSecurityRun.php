<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/** Protected-host workflow; caller authenticates the owner key and expected run ID. */
final readonly class AuthorizedSecurityRun
{
    public function __construct(private SecurityOrchestrator $orchestrator = new SecurityOrchestrator())
    {
    }

    /**
     * @param list<SecurityProviderAdapter> $adapters
     * @return array{run_id: string, evidence: string, sha256: string, decision: array{passed: bool, reasons: list<string>}, signature: string}
     */
    public function execute(OwnerAuthorization $authorization, string $directory, array $adapters, string $evidenceSecretKey): array
    {
        // Confirm the signing key before invoking providers, without exposing it to them.
        $challenge = 'kcode-signing-key-check';
        EvidenceSignature::verify($challenge, EvidenceSignature::sign($challenge, $evidenceSecretKey), $authorization->evidencePublicKey);
        $result = $this->orchestrator->runMeasured(
            $authorization->configuration,
            $authorization->policy,
            $directory,
            $authorization->revision,
            $authorization->sourceDigest,
            false,
            $adapters,
        );
        $signature = EvidenceSignature::sign($result['evidence'], $evidenceSecretKey);

        return [...$result, 'signature' => $signature];
    }

    /** @return array{passed: bool, reasons: list<string>} */
    public function accept(OwnerAuthorization $authorization, string $bytes, string $signature, string $expectedRunId, string $replayRoot): array
    {
        EvidenceSignature::verify($bytes, $signature, $authorization->evidencePublicKey);
        $decision = SecurityEvidence::verify(
            $bytes,
            hash('sha256', $bytes),
            $authorization->configuration,
            $authorization->policy,
            $authorization->revision,
            $authorization->sourceDigest,
            false,
            $expectedRunId,
        );
        // Only cryptographically valid and context-matching evidence consumes the run.
        new EvidenceReplayGuard()->consume($replayRoot, $expectedRunId);

        return $decision;
    }
}
