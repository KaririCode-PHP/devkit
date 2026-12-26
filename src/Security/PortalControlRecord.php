<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use JsonException;
use KaririCode\Devkit\Core\Decoded;
use KaririCode\Devkit\Exception\EvidenceIntegrityException;
use KaririCode\Devkit\Exception\InvalidEvidenceReportException;
use KaririCode\Devkit\Exception\NoncanonicalEvidenceException;

/** An integrity-checked record of one control. Not a semantic review or admission verdict. */
final readonly class PortalControlRecord
{
    private const int MAX_RECORD_BYTES = 65_536;
    private const int MAX_REPORT_BYTES = 16_777_216;

    private function __construct(
        public string $control,
        public string $verifier,
        public PortalControlOutcome $outcome,
        public string $contextDigest,
        public string $toolDigest,
        public string $reportDigest,
        public string $digest,
    ) {}

    /**
     * The expected record digest must come from the independent authenticated verifier
     * host, never from the candidate. This checks identity and bytes, not the adequacy
     * of the verifier's test or the truth of an unauthenticated report.
     */
    public static function verify(string $bytes, string $expectedDigest, string $report, PortalEvidenceContext $context): self
    {
        self::checkIntegrity($bytes, $expectedDigest, $report);
        $record = self::restore($bytes, hash('sha256', $report), $context, $expectedDigest);
        if (! hash_equals($record->canonical(), $bytes)) {
            throw NoncanonicalEvidenceException::differsFromRecomputation();
        }

        return $record;
    }

    private static function checkIntegrity(string $bytes, string $expectedDigest, string $report): void
    {
        if (\strlen($bytes) > self::MAX_RECORD_BYTES || \strlen($report) > self::MAX_REPORT_BYTES) {
            throw EvidenceIntegrityException::documentExceedsByteBudget();
        }
        if (1 !== preg_match('/\A[0-9a-f]{64}\z/', $expectedDigest)) {
            throw EvidenceIntegrityException::independentDigestIsMalformed();
        }
        if ('' === $report || ! hash_equals($expectedDigest, hash('sha256', $bytes))) {
            throw EvidenceIntegrityException::independentDigestDoesNotMatch();
        }
    }

    private static function restore(string $bytes, string $reportDigest, PortalEvidenceContext $context, string $expectedDigest): self
    {
        try {
            $data = Decoded::map(json_decode($bytes, true, 16, JSON_THROW_ON_ERROR));
        } catch (JsonException) {
            throw InvalidEvidenceReportException::recordIsMalformed();
        }
        $control = Decoded::string($data['control'] ?? null);
        $verifier = Decoded::string($data['verifier'] ?? null);
        $outcome = PortalControlOutcome::tryFrom(Decoded::string($data['outcome'] ?? null) ?? '');
        if (null === $control || null === $verifier || ! $outcome instanceof PortalControlOutcome) {
            throw InvalidEvidenceReportException::recordIsMalformed();
        }

        return new self(
            control: $control,
            verifier: $verifier,
            outcome: $outcome,
            contextDigest: $context->digest,
            toolDigest: $context->registry->verifierDigest($control, $verifier),
            reportDigest: $reportDigest,
            digest: $expectedDigest,
        );
    }

    private function canonical(): string
    {
        return json_encode([
            'schema_version' => '1.0',
            'control' => $this->control,
            'verifier' => $this->verifier,
            'outcome' => $this->outcome->value,
            'context_digest' => $this->contextDigest,
            'tool_digest' => $this->toolDigest,
            'report_digest' => $this->reportDigest,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }
}
