<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

use JsonException;
use KaririCode\Devkit\Core\Decoded;
use KaririCode\Devkit\Exception\MissingMeasuredRuntimeRecordException;

/**
 * What a measured PHP process reports about itself when it ends: its version, whether OPcache and
 * the JIT were on, how many times the cycle collector ran, and whether Xdebug or PCOV instrumented
 * it: Xdebug's active modes come from xdebug_info() where it exists, since XDEBUG_MODE overrides the
 * ini setting. The probe that InstructionCounter prepends to the workload writes it.
 */
final readonly class RuntimeRecord
{
    /** The probe: PHP code the measured process runs before the workload, through auto_prepend_file. */
    public const string PROBE = <<<'PHP_WRAP'
        <?php
        register_shutdown_function(static function (): void {
            $status = function_exists('opcache_get_status') ? opcache_get_status(false) : false;
            $jit = is_array($status) && is_array($status['jit'] ?? null) ? $status['jit'] : [];
            file_put_contents(__FILE__ . '.json', json_encode([
                'php_version' => PHP_VERSION,
                'opcache' => is_array($status) && true === ($status['opcache_enabled'] ?? null),
                'jit' => true === ($jit['on'] ?? null),
                'gc_runs' => gc_status()['runs'],
                'instrumented' => (extension_loaded('xdebug') && (function_exists('xdebug_info')
                        ? [] !== xdebug_info('mode')
                        : 'off' !== (getenv('XDEBUG_MODE') ?: ini_get('xdebug.mode'))))
                    || (extension_loaded('pcov') && '1' === ini_get('pcov.enabled')),
            ]));
        });

        PHP_WRAP;

    public function __construct(
        public string $phpVersion,
        public bool $opcache,
        public bool $jit,
        public int $gcRuns,
        public bool $instrumented,
    ) {}

    /** The record the probe wrote. Missing or mistyped observations cannot prove an execution mode. */
    public static function fromJson(string $json): self
    {
        $fields = self::fields($json);

        return new self(
            self::version($fields['php_version'] ?? null),
            Decoded::bool($fields['opcache'] ?? null) ?? throw MissingMeasuredRuntimeRecordException::notProduced(),
            Decoded::bool($fields['jit'] ?? null) ?? throw MissingMeasuredRuntimeRecordException::notProduced(),
            self::gcRuns($fields['gc_runs'] ?? null),
            Decoded::bool($fields['instrumented'] ?? null) ?? throw MissingMeasuredRuntimeRecordException::notProduced(),
        );
    }

    private static function version(mixed $value): string
    {
        $version = Decoded::string($value);

        return null !== $version && '' !== trim($version) ? $version : throw MissingMeasuredRuntimeRecordException::notProduced();
    }

    private static function gcRuns(mixed $value): int
    {
        $runs = Decoded::int($value);

        return null !== $runs && $runs >= 0 ? $runs : throw MissingMeasuredRuntimeRecordException::notProduced();
    }

    /** @return array<string, mixed> */
    private static function fields(string $json): array
    {
        try {
            return Decoded::map(json_decode($json, true, 4, JSON_THROW_ON_ERROR)) ?? [];
        } catch (JsonException $exception) {
            throw MissingMeasuredRuntimeRecordException::notProduced($exception);
        }
    }
}
