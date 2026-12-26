<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Performance;

/**
 * Validates the complete measurement inventory received from a proof worker and derives its
 * exponents from the measured counts, not from worker-supplied assertions.
 */
final class ProofLaneReport
{
    /**
     * @param list<string> $variants
     * @param array<string, int> $sizes
     *
     * @return list<array{variant: string, form: string, sizes: list<int>, instructions: list<int>, exponents: list<float>}>|null
     */
    public static function fromRows(mixed $rows, array $variants, array $sizes): ?array
    {
        if (! \is_array($rows) || ! array_is_list($rows) || \count($rows) !== \count($variants) * \count($sizes) || [] === $rows) {
            return null;
        }
        $results = [];
        $index = 0;
        foreach ($variants as $variant) {
            foreach ($sizes as $form => $size) {
                $row = self::measurement($rows[$index++], $variant, $form, $size);
                if (null === $row) {
                    return null;
                }
                $results[] = $row;
            }
        }

        return $results;
    }

    /** @return array{variant: string, form: string, sizes: list<int>, instructions: list<int>, exponents: list<float>}|null */
    private static function measurement(mixed $row, string $variant, string $form, int $size): ?array
    {
        $sizes = [$size, 2 * $size, 4 * $size];
        if (! \is_array($row) || 4 !== \count($row) || $variant !== ($row['variant'] ?? null)
            || $form !== ($row['form'] ?? null) || $sizes !== ($row['sizes'] ?? null)) {
            return null;
        }
        $counts = $row['instructions'] ?? null;
        if (! \is_array($counts) || ! array_is_list($counts) || 3 !== \count($counts)) {
            return null;
        }
        foreach ($counts as $count) {
            if (! \is_int($count) || $count <= 0) {
                return null;
            }
        }

        return [
            'variant' => $variant,
            'form' => $form,
            'sizes' => $sizes,
            'instructions' => $counts,
            'exponents' => [log($counts[1] / $counts[0], 2), log($counts[2] / $counts[1], 2)],
        ];
    }

    /** @param list<float> $exponents */
    public static function meetsThreshold(string $form, array $exponents, float $quadratic, float $linear): bool
    {
        return 'flagged' === $form ? min($exponents) >= $quadratic : max($exponents) <= $linear;
    }
}
