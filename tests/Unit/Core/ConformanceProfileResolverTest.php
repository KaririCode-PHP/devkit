<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use InvalidArgumentException;
use KaririCode\Devkit\Core\ConformanceProfile;
use KaririCode\Devkit\Core\ConformanceProfileResolver;
use KaririCode\Devkit\Core\ScopePolicy;
use PHPUnit\Framework\TestCase;

final class ConformanceProfileResolverTest extends TestCase
{
    public function testApprovedScopeResolves(): void
    {
        $policy = $this->policy();
        $resolver = new ConformanceProfileResolver($policy, $policy);
        self::assertSame(ConformanceProfile::Application, $resolver->resolve('app'));
    }

    public function testUnknownScopeRejected(): void
    {
        $policy = $this->policy();
        $resolver = new ConformanceProfileResolver($policy, $policy);
        $this->expectException(InvalidArgumentException::class);
        $resolver->resolve('unknown');
    }

    private function policy(): ScopePolicy
    {
        $repository = 'KaririCode-PHP/examples';
        $commit = str_repeat('a', 40);
        $revision = str_repeat('b', 40);
        $json = json_encode([
            'schemaVersion' => '0.1',
            'repository' => $repository,
            'candidateCommit' => $commit,
            'specificationRevision' => $revision,
            'scopes' => [['path' => 'app', 'profile' => 'application', 'rationale' => 'Reviewed application']],
        ], JSON_THROW_ON_ERROR);

        return ScopePolicy::fromJson($json, hash('sha256', $json), $repository, $commit, $revision, ['app']);
    }
}
