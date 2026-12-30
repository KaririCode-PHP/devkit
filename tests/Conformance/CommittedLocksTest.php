<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Conformance;

use KaririCode\Devkit\Configuration\KcodeComposerGenerator;
use KaririCode\Devkit\Core\ProjectDetector;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** §19.6 and §32.1: both locks are committed (ADR-046), so each has to belong to the manifest it resolves. */
#[CoversNothing]
final class CommittedLocksTest extends TestCase
{
    /** The keys of a manifest that Composer takes the content hash of its lock from. */
    private const array HASHED = ['name', 'version', 'require', 'require-dev', 'conflict', 'replace', 'provide', 'minimum-stability', 'prefer-stable', 'repositories', 'extra'];

    #[Test]
    public function theProjectLockBelongsToTheManifest(): void
    {
        $lock = self::decode(self::read('composer.lock'));

        $this->assertSame(self::contentHash(self::decode(self::read('composer.json'))), $lock['content-hash'], 'Run "composer update --lock".');
    }

    #[Test]
    public function theToolchainLockHoldsTheExactVersionOfEachTool(): void
    {
        $manifest = self::decode(new KcodeComposerGenerator()->generate(new ProjectDetector()->detect(self::root())));
        $lock = self::decode(self::read('devkit.lock'));
        $locked = array_column($lock['packages'], 'version', 'name');

        $this->assertSame(self::contentHash($manifest), $lock['content-hash'], 'Remove devkit.lock and run "kcode init --lock".');
        foreach ($manifest['require'] as $tool => $version) {
            $this->assertMatchesRegularExpression('/\A\d+\.\d+\.\d+\z/', $version, $tool . ' is not pinned to an exact version.');
            $this->assertSame($version, ltrim($locked[$tool] ?? '', 'v'), $tool);
        }
    }

    /**
     * The content hash as Composer computes it.
     * @param array<string, mixed> $manifest
     */
    private static function contentHash(array $manifest): string
    {
        $hashed = array_intersect_key($manifest, array_flip(self::HASHED));
        ksort($hashed);

        return hash('md5', json_encode($hashed, JSON_THROW_ON_ERROR));
    }

    /** @return array<string, mixed> */
    private static function decode(string $json): array
    {
        return json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    }

    private static function read(string $file): string
    {
        return (string) file_get_contents(self::root() . '/' . $file);
    }

    private static function root(): string
    {
        return \dirname(__DIR__, 2);
    }
}
