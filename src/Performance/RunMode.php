<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

/**
 * How PHP executes a measured workload: without OPcache, with OPcache, or with OPcache and the
 * tracing JIT. A run proves its mode through the runtime record it leaves (RuntimeRecord): a
 * configuration that PHP refuses, such as the JIT next to an extension that replaces the executor,
 * otherwise passes unnoticed.
 */
enum RunMode: string
{
    case Plain = 'plain';
    case Opcache = 'opcache';
    case Jit = 'jit';

    /**
     * The php options that select the mode. With OPcache on, no file is left out of the cache for being
     * new: by default OPcache compiles a file saved less than two seconds before the request started
     * without its optimizer and leaves it out of the cache, so the probe that kcode writes just before the
     * first lane sometimes changed the count of that lane's first run, never the count of its second.
     *
     * @return list<string>
     */
    public function flags(): array
    {
        return match ($this) {
            self::Plain => ['-d', 'opcache.enable_cli=0'],
            self::Opcache => ['-d', 'opcache.enable_cli=1', '-d', 'opcache.jit=disable', '-d', 'opcache.jit_buffer_size=0', '-d', 'opcache.file_update_protection=0'],
            self::Jit => ['-d', 'opcache.enable_cli=1', '-d', 'opcache.jit=tracing', '-d', 'opcache.jit_buffer_size=64M', '-d', 'opcache.file_update_protection=0'],
        };
    }

    /** Why the run did not execute in this mode; null when it did. */
    public function refusal(RuntimeRecord $record): ?string
    {
        return match (true) {
            $record->instrumented => 'Xdebug or PCOV instrumented the run; their instructions are not the program\'s.',
            ! $record->opcache && $record->jit => 'The JIT was reported on without OPcache.',
            self::Plain === $this && $record->opcache => 'OPcache was on in a run without it.',
            self::Opcache === $this && (! $record->opcache || $record->jit) => 'The run did not have OPcache on and the JIT off; is the opcache extension loaded?',
            self::Jit === $this && ! $record->jit => 'The JIT was off: load the opcache extension, and unload any extension that replaces the executor.',
            default => null,
        };
    }
}
