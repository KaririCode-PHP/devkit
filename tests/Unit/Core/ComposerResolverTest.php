<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use KaririCode\Devkit\Core\ComposerResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ComposerResolver::class)]
final class ComposerResolverTest extends TestCase
{
    #[Test]
    public function resolvesInOrderWithoutDependingOnTheHostInstallation(): void
    {
        $home = sys_get_temp_dir() . '/devkit-composer-' . bin2hex(random_bytes(8));
        $user = $home . '/.composer/composer';
        $global = $home . '/system';
        $onPath = $home . '/composer';
        mkdir($home . '/.composer', 0o700, true);
        $saved = ['HOME' => getenv('HOME'), 'COMPOSER_BINARY' => getenv('COMPOSER_BINARY'), 'PATH' => getenv('PATH')];

        try {
            putenv('HOME=' . $home);
            putenv('PATH=' . $home);
            putenv('COMPOSER_BINARY=' . $home);
            $resolver = new ComposerResolver([$home, $global]);
            self::assertNull(ComposerResolver::configured());
            self::assertSame('composer', $resolver->resolve());
            touch($user);
            self::assertSame('composer', $resolver->resolve());
            foreach ([$user, $global, $onPath] as $candidate) {
                touch($candidate);
                chmod($candidate, 0o700);
                self::assertSame($candidate, $resolver->resolve());
            }

            putenv('COMPOSER_BINARY=' . PHP_BINARY);
            self::assertSame(PHP_BINARY, $resolver->resolve());
            foreach (['COMPOSER_BINARY', 'COMPOSER_BINARY=', 'COMPOSER_BINARY=' . $home . '/missing'] as $setting) {
                putenv($setting);
                self::assertNull(ComposerResolver::configured());
                self::assertSame($onPath, $resolver->resolve());
            }

            putenv('PATH=');
            putenv('HOME');
            self::assertSame('composer', new ComposerResolver([])->resolve());
        } finally {
            foreach ($saved as $name => $value) {
                putenv(false === $value ? $name : $name . '=' . $value);
            }
            foreach ([$user, $global, $onPath] as $file) {
                @unlink($file);
            }
            rmdir($home . '/.composer');
            rmdir($home);
        }
    }
}
