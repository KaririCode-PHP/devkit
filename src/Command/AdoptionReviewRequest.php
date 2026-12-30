<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

/**
 * Holds what the command line of `kcode adoption:review` asks for.
 *
 * @internal
 */
final readonly class AdoptionReviewRequest
{
    /**
     * @param string      $scenario The file of the exercise
     * @param string      $profile  The developer it is for, as the command line names one
     * @param string|null $evidence The file of the recorded run to compare; null to print the exercise
     */
    public function __construct(
        public string $scenario,
        public string $profile,
        public ?string $evidence,
    ) {}
}
