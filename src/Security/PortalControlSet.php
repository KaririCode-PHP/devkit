<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use KaririCode\Devkit\Exception\InvalidEvidenceContextException;
use KaririCode\Devkit\Exception\InvalidEvidenceReportException;

/** Complete, integrity-checked control records. Not an execution or admission verdict. */
final readonly class PortalControlSet
{
    public string $digest;

    /** @param array<string, PortalControlRecord> $records */
    private function __construct(public string $contextDigest, public array $records)
    {
        $this->digest = hash('sha256', json_encode([
            'schema_version' => '1.0',
            'context_digest' => $contextDigest,
            'records' => array_map(
                static fn(PortalControlRecord $record): string => $record->digest,
                $records,
            ),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }

    /**
     * Do not collapse input into a map before checking it: duplicate evidence,
     * including identical records, must be rejected rather than overwritten.
     *
     * @param iterable<PortalControlRecord> $records
     */
    public static function verify(PortalEvidenceContext $context, iterable $records): self
    {
        $indexed = [];
        foreach ($records as $record) {
            if (! hash_equals($context->digest, $record->contextDigest)) {
                throw InvalidEvidenceContextException::malformed();
            }
            if (isset($indexed[$record->control])) {
                throw InvalidEvidenceReportException::duplicateControl();
            }
            if (! hash_equals($context->registry->verifierDigest($record->control, $record->verifier), $record->toolDigest)) {
                throw InvalidEvidenceContextException::malformed();
            }
            $indexed[$record->control] = $record;
        }
        if ([] !== array_diff_key($context->registry->bindings, $indexed)) {
            throw InvalidEvidenceReportException::missingControl();
        }
        ksort($indexed, SORT_STRING);

        return new self($context->digest, $indexed);
    }

    /** @return array<string, PortalControlOutcome> */
    public function nonPassingControls(): array
    {
        $outcomes = [];
        foreach ($this->records as $control => $record) {
            if (PortalControlOutcome::Pass !== $record->outcome) {
                $outcomes[$control] = $record->outcome;
            }
        }

        return $outcomes;
    }
}
