<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use InvalidArgumentException;
use KaririCode\Devkit\Core\AuthenticatedScopePolicyLoader;
use KaririCode\Devkit\Core\ConformanceProfile;
use PHPUnit\Framework\TestCase;

final class AuthenticatedScopePolicyLoaderTest extends TestCase
{
    public function testAuthenticPolicyAccepted(): void
    {
        $this->exercise(false);
    }

    public function testTamperedPolicyRejectedEvenWithUpdatedDigest(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->exercise(true);
    }

    private function exercise(bool $tamper): void
    {
        $repository = 'KaririCode-PHP/examples';
        $commit = str_repeat('a', 40);
        $revision = str_repeat('b', 40);
        $json = json_encode([
            'schemaVersion' => '0.1',
            'repository' => $repository,
            'candidateCommit' => $commit,
            'specificationRevision' => $revision,
            'scopes' => [['path' => 'app', 'profile' => 'application', 'rationale' => 'Reviewed']],
        ], JSON_THROW_ON_ERROR);
        $keys = sodium_crypto_sign_keypair();
        $signature = sodium_crypto_sign_detached($json, sodium_crypto_sign_secretkey($keys));
        $loader = new AuthenticatedScopePolicyLoader(sodium_crypto_sign_publickey($keys));
        if ($tamper) {
            $json = str_replace('"application"', '"laboratory"', $json);
        }

        $policy = $loader->load($json, $signature, hash('sha256', $json), $repository, $commit, $revision, ['app']);
        self::assertSame(ConformanceProfile::Application, $policy->profiles['app']);
    }
}
