<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use InvalidArgumentException;

use const JSON_PRETTY_PRINT;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;

use JsonException;
use KaririCode\Devkit\Core\AdoptionReview;
use KaririCode\Devkit\Core\Decoded;
use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Exception\AdoptionReviewDocumentException;
use KaririCode\Devkit\Exception\AdoptionReviewModeException;
use Override;

use const STDOUT;

/**
 * Prints a blind adoption exercise, or compares its recorded evidence with the expected result (experimental).
 *
 * @internal
 */
final class AdoptionReviewCommand extends AbstractCommand
{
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
        try {
            [$scenario, $profile, $evidence] = self::parseArguments($arguments);
            $review = new AdoptionReview(self::read($scenario), $profile);
            $result = null === $evidence ? $review->plan() : $review->check(self::read($evidence));
            fwrite(STDOUT, json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n");

            return 'mismatch' === ($result['comparison'] ?? null) ? 1 : 0;
        } catch (InvalidArgumentException|JsonException $error) {
            $this->error($error->getMessage());

            return 2;
        }
    }

    /**
     * @param list<string> $arguments
     * @return array{string, string, ?string}
     */
    private static function parseArguments(array $arguments): array
    {
        $mode = $arguments[0] ?? null;
        $scenario = $arguments[1] ?? null;
        $profile = $arguments[2] ?? null;
        if (null === $scenario || null === $profile || ! self::validMode($mode, \count($arguments))) {
            throw AdoptionReviewModeException::invalidArguments();
        }

        return [$scenario, $profile, $arguments[3] ?? null];
    }

    private static function validMode(?string $mode, int $count): bool
    {
        return ('plan' === $mode && 3 === $count) || ('check' === $mode && 4 === $count);
    }

    /** @return array<string, mixed> */
    private static function read(string $path): array
    {
        // Reject stream wrappers, special files and documents larger than 256 KiB.
        if (str_contains($path, '://') || ! is_file($path)) {
            throw AdoptionReviewDocumentException::notLocalFile();
        }
        $contents = @file_get_contents($path, false, null, 0, 262145);
        if (false === $contents || \strlen($contents) > 262144) {
            throw AdoptionReviewDocumentException::unreadableOrOversized();
        }

        return Decoded::map(json_decode($contents, true, 32, JSON_THROW_ON_ERROR))
            ?? throw AdoptionReviewDocumentException::notJsonObject();
    }
}
