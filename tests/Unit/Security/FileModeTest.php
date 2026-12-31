<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Security;

use KaririCode\Devkit\Security\FileMode;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(FileMode::class)]
final class FileModeTest extends TestCase
{
    #[Test]
    #[DataProvider('modes')]
    public function readsTheKindTheWritersAndTheIdentityOfAFile(int $bits, bool $regular, bool $directory, bool $shared, bool $identity): void
    {
        $mode = new FileMode($bits);

        $this->assertSame([$regular, $directory, $shared, $identity], [$mode->isRegularFile(), $mode->isDirectory(), $mode->isShared(), $mode->changesIdentity()]);
    }

    /** @return iterable<string, array{int, bool, bool, bool, bool}> */
    public static function modes(): iterable
    {
        yield 'a file of its owner' => [0o100755, true, false, false, false];
        yield 'a directory of its owner' => [0o040700, false, true, false, false];
        yield 'a symbolic link' => [0o120777, false, false, true, false];
        yield 'a socket' => [0o140600, false, false, false, false];
        yield 'a block device' => [0o060600, false, false, false, false];
        yield 'a file its group writes' => [0o100775, true, false, true, false];
        yield 'a file others write' => [0o100757, true, false, true, false];
        yield 'a setuid file' => [0o104755, true, false, false, true];
        yield 'a setgid file' => [0o102755, true, false, false, true];
        yield 'a sticky directory' => [0o041755, false, true, false, false];
    }
}
