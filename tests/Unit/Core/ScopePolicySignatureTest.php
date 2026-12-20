<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use InvalidArgumentException;
use KaririCode\Devkit\Core\ScopePolicySignature;
use PHPUnit\Framework\TestCase;

final class ScopePolicySignatureTest extends TestCase
{
    public function testValidSignature(): void
    {
        $pair = sodium_crypto_sign_keypair();
        $policy = '{"schemaVersion":"0.1"}';
        $signature = sodium_crypto_sign_detached($policy, sodium_crypto_sign_secretkey($pair));
        ScopePolicySignature::verify($policy, $signature, sodium_crypto_sign_publickey($pair));
        $this->addToAssertionCount(1);
    }

    public function testTamperedPolicyRejected(): void
    {
        $pair = sodium_crypto_sign_keypair();
        $signature = sodium_crypto_sign_detached('original', sodium_crypto_sign_secretkey($pair));
        $this->expectException(InvalidArgumentException::class);
        ScopePolicySignature::verify('modified', $signature, sodium_crypto_sign_publickey($pair));
    }

    public function testForeignKeyRejected(): void
    {
        $pair = sodium_crypto_sign_keypair();
        $foreign = sodium_crypto_sign_keypair();
        $signature = sodium_crypto_sign_detached('policy', sodium_crypto_sign_secretkey($pair));
        $this->expectException(InvalidArgumentException::class);
        ScopePolicySignature::verify('policy', $signature, sodium_crypto_sign_publickey($foreign));
    }

    public function testMalformedSignatureRejected(): void
    {
        $pair = sodium_crypto_sign_keypair();
        $this->expectException(InvalidArgumentException::class);
        ScopePolicySignature::verify('policy', '', sodium_crypto_sign_publickey($pair));
    }
}
