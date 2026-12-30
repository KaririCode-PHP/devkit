<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Architecture;

use KaririCode\Devkit\Architecture\ObservationContext;
use KaririCode\Devkit\Architecture\ObservationExecution;
use KaririCode\Devkit\Architecture\ObservationSubject;
use KaririCode\Devkit\Architecture\ObservationVerifier;
use KaririCode\Devkit\Architecture\TrustedPolicy;
use KaririCode\Devkit\Architecture\TrustedPolicyEnforcement;
use KaririCode\Devkit\Architecture\VerifierOutcome;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(TrustedPolicyEnforcement::class)]
#[CoversClass(TrustedPolicy::class)]
#[Group('fail-closed')]
final class TrustedPolicyEnforcementTest extends TestCase
{
    #[Test]
    public function boundsCatalogSizeAndDecoderDepthIndependentlyOfThePin(): void
    {
        $enforcement = new TrustedPolicyEnforcement();
        $prefix = '{"schemaVersion":"0.1","requirements":[{"id":"I1"}],"metadata":';
        $limit = str_pad($prefix . 'null}', 8_388_608);
        self::assertTrue($enforcement->acceptsCatalog($this->policy($limit), $limit));
        $large = $limit . ' ';
        self::assertFalse($enforcement->acceptsCatalog($this->policy($large), $large));

        // The root object consumes the first level of the 32-level decoder budget.
        foreach ([30 => true, 31 => false] as $levels => $accepted) {
            $catalog = $prefix . str_repeat('[', $levels) . '0' . str_repeat(']', $levels) . '}';
            self::assertSame($accepted, $enforcement->acceptsCatalog($this->policy($catalog), $catalog));
        }
    }

    #[Test]
    public function rejectsMalformedCatalogsEvenWhenTheirDigestMatches(): void
    {
        $enforcement = new TrustedPolicyEnforcement();
        foreach ([
            '{',
            'null',
            '{"schemaVersion":"0.2","requirements":[{"id":"I1"}]}',
            '{"schemaVersion":"0.1"}',
            '{"schemaVersion":"0.1","requirements":{"first":{"id":"I1"}}}',
            '{"schemaVersion":"0.1","requirements":[{"id":"I1"},null]}',
            '{"schemaVersion":"0.1","requirements":[{"id":"I1"},{"id":""}]}',
        ] as $bytes) {
            self::assertFalse($enforcement->acceptsCatalog($this->policy($bytes), $bytes));
        }
    }

    #[Test]
    public function catalogMembershipAndUniqueness(): void
    {
        $enforcement = new TrustedPolicyEnforcement();
        $valid = '{"schemaVersion":"0.1","requirements":[{"id":"I1"}]}';
        self::assertTrue($enforcement->acceptsCatalog($this->policy($valid), $valid));
        foreach (['{"schemaVersion":"0.1","requirements":[{"id":"I2"}]}', '{"schemaVersion":"0.1","requirements":[{"id":"I1"},{"id":"I1"}]}'] as $invalid) {
            self::assertFalse($enforcement->acceptsCatalog($this->policy($invalid), $invalid));
        }
        self::assertFalse($enforcement->acceptsCatalog($this->policy($valid), $valid . ' '));
    }

    #[Test]
    public function contextMustMatchPolicy(): void
    {
        $policy = $this->policy('{}');
        $catalog = hash('sha256', '{}');
        $digest = str_repeat('a', 64);
        $enforcement = new TrustedPolicyEnforcement();
        self::assertTrue($enforcement->acceptsContext($policy, $this->context('I1', $catalog, new ObservationVerifier('v', $digest))));
        foreach ([
            'another requirement' => $this->context('I2', $catalog, new ObservationVerifier('v', $digest)),
            'another catalog' => $this->context('I1', str_repeat('b', 64), new ObservationVerifier('v', $digest)),
            'a verifier of another requirement' => $this->context('I1', $catalog, new ObservationVerifier('other', $digest)),
            'another build of the verifier' => $this->context('I1', $catalog, new ObservationVerifier('v', str_repeat('b', 64))),
        ] as $case => $context) {
            self::assertFalse($enforcement->acceptsContext($policy, $context), $case);
        }
        $unregistered = new TrustedPolicy($catalog, ['I1' => true], ['other' => $digest], ['I1' => 'v']);
        self::assertFalse($enforcement->acceptsContext($unregistered, $this->context('I1', $catalog, new ObservationVerifier('v', $digest))));
    }

    private function context(string $requirement, string $catalogSha256, ObservationVerifier $verifier): ObservationContext
    {
        return new ObservationContext(
            $requirement,
            new ObservationSubject('owner/repo', str_repeat('a', 40), $catalogSha256, str_repeat('c', 64)),
            $verifier,
            new ObservationExecution('run-1', VerifierOutcome::Completed, str_repeat('d', 64)),
        );
    }

    private function policy(string $catalog): TrustedPolicy
    {
        return new TrustedPolicy(
            catalogSha256: hash('sha256', $catalog),
            required: ['I1' => true],
            verifiers: ['v' => str_repeat('a', 64), 'other' => str_repeat('a', 64)],
            requirementVerifiers: ['I1' => 'v'],
        );
    }
}
