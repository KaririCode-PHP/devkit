<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use InvalidArgumentException;

use const JSON_PRETTY_PRINT;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;

use JsonException;
use KaririCode\Devkit\Core\AdoptionComparisonRecord;
use KaririCode\Devkit\Core\AdoptionEvidenceReader;
use KaririCode\Devkit\Core\AdoptionPlanRecord;
use KaririCode\Devkit\Core\AdoptionScenarioReader;
use KaririCode\Devkit\Core\AdoptionVerdict;
use KaririCode\Devkit\Core\Decoded;
use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Core\TerminalOutput;
use KaririCode\Devkit\Exception\AdoptionReviewDocumentException;
use Override;

use const STDOUT;

/**
 * Prints a blind adoption exercise, or compares its recorded evidence with the expected result (experimental).
 *
 * @internal
 */
final class AdoptionReviewCommand extends AbstractCommand
{
    /** The largest document that is read: 256 KiB. */
    private const int MAX_BYTES = 262_144;

    /** The deepest nesting that is decoded. */
    private const int MAX_DEPTH = 32;

    /** How many arguments each mode takes, the mode included. */
    private const array ARGUMENT_COUNTS = ['plan' => 3, 'check' => 4];

    #[Override]
    public function name(): string
    {
        return 'adoption:review';
    }

    #[Override]
    public function description(): string
    {
        return 'Print a blind adoption exercise or check its recorded evidence (experimental)';
    }

    #[Override]
    public function help(): void
    {
        $this->line('Usage: kcode adoption:review plan <scenario.json> <junior|mid|senior>');
        $this->line('       kcode adoption:review check <scenario.json> <junior|mid|senior> <evidence.json>');
        $this->line('Prints JSON; never starts an agent or executes a recorded command.');
    }

    #[Override]
    public function execute(Devkit $devkit, array $arguments): int
    {
        $request = self::request($arguments);
        if (! $request instanceof AdoptionReviewRequest) {
            $this->error('Use adoption:review --help for usage.');

            return 2;
        }

        try {
            $scenario = AdoptionScenarioReader::read(self::read($request->scenario), $request->profile);
            if (null === $request->evidence) {
                return self::print(AdoptionPlanRecord::fields($scenario), 0);
            }
            $comparison = $scenario->compare(AdoptionEvidenceReader::read(self::read($request->evidence), $scenario));

            return self::print(AdoptionComparisonRecord::fields($comparison), AdoptionVerdict::Match === $comparison->verdict() ? 0 : 1);
        } catch (InvalidArgumentException|JsonException $error) {
            $this->error($error->getMessage());

            return 2;
        }
    }

    /** @param array<string, mixed> $document */
    private static function print(array $document, int $exitCode): int
    {
        TerminalOutput::send(STDOUT, json_encode($document, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n");

        return $exitCode;
    }

    /** @param list<string> $arguments */
    private static function request(array $arguments): ?AdoptionReviewRequest
    {
        $scenario = $arguments[1] ?? null;
        $profile = $arguments[2] ?? null;
        $complete = \count($arguments) === (self::ARGUMENT_COUNTS[$arguments[0] ?? ''] ?? null);

        return $complete && null !== $scenario && null !== $profile
            ? new AdoptionReviewRequest($scenario, $profile, $arguments[3] ?? null)
            : null;
    }

    /** @return array<string, mixed> */
    private static function read(string $path): array
    {
        // Reject stream wrappers, special files and documents over the limit.
        if (str_contains($path, '://') || ! is_file($path)) {
            throw AdoptionReviewDocumentException::notLocalFile();
        }
        $contents = @file_get_contents($path, false, null, 0, self::MAX_BYTES + 1);
        if (false === $contents || \strlen($contents) > self::MAX_BYTES) {
            throw AdoptionReviewDocumentException::unreadableOrOversized();
        }

        return Decoded::map(json_decode($contents, true, self::MAX_DEPTH, JSON_THROW_ON_ERROR))
            ?? throw AdoptionReviewDocumentException::notJsonObject();
    }
}
