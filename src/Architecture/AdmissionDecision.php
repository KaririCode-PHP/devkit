<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

/**
 * States what the evidence says about a candidate: the verdict, and the obligations that were disproved or lack evidence.
 *
 * @internal
 */
final readonly class AdmissionDecision
{
    /**
     * @param list<string> $rejected        The obligations a verified counterexample disproves
     * @param list<string> $incomplete      The obligations without sufficient evidence, then what was observed and nobody required
     * @param int          $invalidEvidence How many pieces of evidence were held back
     */
    public function __construct(
        public AdmissionVerdict $verdict,
        public array $rejected,
        public array $incomplete,
        public int $invalidEvidence = 0,
    ) {}

    /** The decision after more evidence was held back. That prevents an admission and never hides a counterexample. */
    public function withInvalidEvidence(int $count): self
    {
        $invalid = $this->invalidEvidence + $count;
        $verdict = 0 !== $invalid && AdmissionVerdict::Admitted === $this->verdict ? AdmissionVerdict::Inconclusive : $this->verdict;

        return new self($verdict, $this->rejected, $this->incomplete, $invalid);
    }
}
