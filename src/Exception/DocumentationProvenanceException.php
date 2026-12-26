<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use KaririCode\Contract\Exception\Runtime;
use RuntimeException;

final class DocumentationProvenanceException extends RuntimeException implements Runtime
{
    private function __construct(string $message, public readonly ?string $command)
    {
        parent::__construct($message, 9757);
    }

    public static function invalidRevision(): self
    {
        return new self('Invalid Git revision.', null);
    }

    public static function malformedTreeEntry(): self
    {
        return new self('Malformed Git tree entry.', null);
    }

    public static function untrustedGit(): self
    {
        return new self('Git executable did not match the owner pin.', null);
    }

    public static function untrustedTool(string $tool): self
    {
        return new self('Portal executable did not match the owner pin.', $tool);
    }

    public static function candidateMismatch(): self
    {
        return new self('Checkout does not match the expected candidate.', null);
    }

    public static function unsafeInventory(): self
    {
        return new self('Checkout contains missing, unexpected or unsafe inputs.', null);
    }

    public static function inventoryLimitExceeded(): self
    {
        return new self('Portal inventory exceeds its supported bounds.', null);
    }

    public static function artifactMismatch(): self
    {
        return new self('Materialized output does not match the expected artifact.', null);
    }

    public static function buildFailed(string $verifier): self
    {
        return new self('The authorized portal build did not complete successfully.', $verifier);
    }

    public static function dependencyEvidenceMismatch(): self
    {
        return new self('Portal dependency evidence did not match the verified inputs and outputs.', null);
    }

    public static function dependencyVerificationFailed(string $verifier): self
    {
        return new self('The authorized portal dependency verification did not complete successfully.', $verifier);
    }

    public static function reviewExecutionFailed(string $verifier): self
    {
        return new self('The authorized portal review did not complete with a nonempty receipt.', $verifier);
    }

    public static function publicationEvidenceMismatch(): self
    {
        return new self('Post-publication evidence is missing, stale or not independent.', null);
    }

    public static function commandFailed(string $command): self
    {
        return new self('Git provenance command failed.', $command);
    }
}
