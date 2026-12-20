<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use InvalidArgumentException;
use KaririCode\Devkit\Core\ScopePolicy;
use KaririCode\Devkit\Core\ScopePolicyVerifier;
use PHPUnit\Framework\TestCase;

final class ScopePolicyVerifierTest extends TestCase
{
    public function testUnchangedClassificationAccepted(): void
    {
        $approved = $this->policy('application', 'a');
        $candidate = $this->policy('application', 'c');
        ScopePolicyVerifier::verify($candidate, $approved);
        self::assertSame($approved->profiles, $candidate->profiles);
    }

    public function testApplicationDowngradeRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ScopePolicyVerifier::verify($this->policy('laboratory', 'c'), $this->policy('application', 'a'));
    }

    public function testNewScopeRequiresApproval(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ScopePolicyVerifier::verify($this->policy('application', 'c', 'new-app'), $this->policy('application', 'a'));
    }

    private function policy(string $profile, string $revision, string $path = 'app'): ScopePolicy
    {
        $commit = str_repeat($revision, 40);
        $spec = str_repeat('b', 40);
        $repository = 'KaririCode-PHP/examples';
        $json = json_encode([
            'schemaVersion' => '0.1',
            'repository' => $repository,
            'candidateCommit' => $commit,
            'specificationRevision' => $spec,
            'scopes' => [['path' => $path, 'profile' => $profile, 'rationale' => 'Reviewed scope']],
        ], JSON_THROW_ON_ERROR);

        return ScopePolicy::fromJson($json, hash('sha256', $json), $repository, $commit, $spec, [$path]);
    }
}
