<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

/**
 * Serves the files of a directory under its own scheme, one of them with other bytes from its second opening on:
 * a file that is replaced between two reads of it.
 */
final class ReplacedFileStream
{
    private const string SCHEME = 'kcode-replaced';

    private const string DIRECTORY = self::SCHEME . '://directory/';

    /** @var resource|null The context PHP gives every instance of a stream wrapper */
    public $context;

    private static string $directory = '';

    /** @var array{name: string, bytes: string, opened: int} */
    private static array $replaced = ['name' => '', 'bytes' => '', 'opened' => 0];

    private string $bytes = '';
    private int $position = 0;

    /** Serves the directory, the named file with these bytes once it was opened, and returns the directory under the scheme. */
    public static function serve(string $directory, string $name, string $bytes): string
    {
        self::$directory = $directory;
        self::$replaced = ['name' => $name, 'bytes' => $bytes, 'opened' => 0];
        if (! \in_array(self::SCHEME, stream_get_wrappers(), true)) {
            stream_wrapper_register(self::SCHEME, self::class);
        }

        return rtrim(self::DIRECTORY, '/');
    }

    public static function stop(): void
    {
        if (\in_array(self::SCHEME, stream_get_wrappers(), true)) {
            stream_wrapper_unregister(self::SCHEME);
        }
    }

    public function stream_open(string $path, string $mode): bool
    {
        $bytes = $this->next($path);
        if (null === $bytes || 'rb' !== $mode) {
            return false;
        }
        $this->bytes = $bytes;
        if ($this->name($path) === self::$replaced['name']) {
            ++self::$replaced['opened'];
        }

        return true;
    }

    public function stream_read(int $count): string
    {
        $chunk = substr($this->bytes, $this->position, $count);
        $this->position += \strlen($chunk);

        return $chunk;
    }

    public function stream_eof(): bool
    {
        return $this->position >= \strlen($this->bytes);
    }

    /** @return array<string, int> */
    public function stream_stat(): array
    {
        return $this->stat(\strlen($this->bytes));
    }

    public function stream_set_option(): bool
    {
        return false;
    }

    /** @return array<string, int>|false */
    public function url_stat(string $path): array|false
    {
        $bytes = $this->next($path);

        return null === $bytes ? false : $this->stat(\strlen($bytes));
    }

    /** The bytes the next opening of the path reads; null when the directory holds no such file. */
    private function next(string $path): ?string
    {
        $name = $this->name($path);
        if ($name === self::$replaced['name'] && self::$replaced['opened'] > 0) {
            return self::$replaced['bytes'];
        }
        $file = self::$directory . '/' . $name;

        return is_file($file) ? (string) file_get_contents($file) : null;
    }

    private function name(string $path): string
    {
        return str_starts_with($path, self::DIRECTORY) ? substr($path, \strlen(self::DIRECTORY)) : '';
    }

    /** @return array<string, int> A regular file of the size */
    private function stat(int $size): array
    {
        return ['dev' => 0, 'ino' => 0, 'mode' => 0o100644, 'nlink' => 1, 'uid' => 0, 'gid' => 0, 'rdev' => 0, 'size' => $size, 'atime' => 0, 'mtime' => 0, 'ctime' => 0, 'blksize' => -1, 'blocks' => -1];
    }
}
