<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

use InvalidArgumentException;
use JsonException;
use KaririCode\Devkit\Core\Decoded;

/**
 * The committed instruction counts `kcode perf:cachegrind` compares against: per lane
 * (`<benchmark>/<mode>`) the instructions of one steady pass and, for a benchmark with a
 * reference, their ratio to the reference's. Counts belong to one PHP build, so the file names
 * the PHP version that measured it. Only a reviewed commit changes it.
 *
 * @phpstan-type Lane array{instructions: int, ratio: float|null}
 */
final readonly class InstructionBaseline
{
    /** @param array<string, Lane> $lanes By lane */
    public function __construct(
        public string $phpVersion,
        public array $lanes,
    ) {}

    public static function fromJson(string $json): self
    {
        $document = self::document($json);
        $phpVersion = Decoded::string($document['php_version'] ?? null);
        if ('1.0' !== ($document['schema_version'] ?? null) || null === $phpVersion) {
            throw new InvalidArgumentException('The instruction baseline is not a schema 1.0 document with a php_version.');
        }
        $recorded = Decoded::map($document['lanes'] ?? null) ?? [];
        $lanes = [];
        foreach (array_keys($recorded) as $key) {
            $lanes[$key] = self::lane($recorded[$key]) ?? throw new InvalidArgumentException('The instruction baseline has an invalid lane ' . $key . '.');
        }

        return new self($phpVersion, $lanes);
    }

    public function toJson(): string
    {
        $lanes = $this->lanes;
        ksort($lanes, SORT_STRING);

        return json_encode(['schema_version' => '1.0', 'php_version' => $this->phpVersion, 'lanes' => $lanes], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION) . "\n";
    }

    /** @return array<string, mixed> */
    private static function document(string $json): array
    {
        try {
            return Decoded::map(json_decode($json, true, 8, JSON_THROW_ON_ERROR)) ?? [];
        } catch (JsonException) {
            return [];
        }
    }

    /** @return Lane|null */
    private static function lane(mixed $value): ?array
    {
        $fields = Decoded::map($value) ?? [];
        $instructions = Decoded::int($fields['instructions'] ?? null);
        $ratio = $fields['ratio'] ?? null;
        if (null === $instructions || $instructions < 1 || (null !== $ratio && (! \is_float($ratio) || $ratio <= 0.0))) {
            return null;
        }

        return ['instructions' => $instructions, 'ratio' => $ratio];
    }
}
