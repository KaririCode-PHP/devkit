<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

use KaririCode\Devkit\Core\Decoded;

/**
 * Holds what a measured PHP process reports about itself when it ends: its version, whether OPcache and the JIT were
 * on, how many times the cycle collector ran, and whether Xdebug or PCOV instrumented it. Xdebug's active modes come
 * from xdebug_info() where it exists, since XDEBUG_MODE overrides the ini setting. The probe that InstructionCounter
 * prepends to the workload writes it.
 *
 * @internal
 */
final readonly class RuntimeRecord
{
    /** The deepest nesting that is decoded. */
    private const int MAX_DEPTH = 4;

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

    /**
     * The record the probe wrote; null when the text is none or names no PHP version. Any other field it lacks counts
     * against the run: no OPcache, no JIT, instrumented.
     */
    public static function tryFromJson(string $json): ?self
    {
        $fields = Decoded::map(json_decode($json, true, self::MAX_DEPTH)) ?? [];
        $phpVersion = Decoded::string($fields['php_version'] ?? null);

        return null === $phpVersion ? null : new self(
            $phpVersion,
            true === ($fields['opcache'] ?? null),
            true === ($fields['jit'] ?? null),
            Decoded::int($fields['gc_runs'] ?? null) ?? 0,
            false !== ($fields['instrumented'] ?? null),
        );
    }
}
