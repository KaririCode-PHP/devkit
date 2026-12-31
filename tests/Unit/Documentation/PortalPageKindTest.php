<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Documentation;

use KaririCode\Devkit\Documentation\ApiStatus;
use KaririCode\Devkit\Documentation\PortalPageKind;
use KaririCode\Devkit\Documentation\SourceRole;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(PortalPageKind::class)]
final class PortalPageKindTest extends TestCase
{
    #[Test]
    public function onlyTheRolesOfADocumentHaveAPage(): void
    {
        $kinds = [];
        foreach (SourceRole::cases() as $role) {
            $kinds[$role->value] = PortalPageKind::ofDocument($role)?->value;
        }

        $this->assertSame(['decision' => 'decision', 'document' => 'document', 'overview' => 'overview', 'specification' => 'specification', 'translation' => 'translation'], $this->given($kinds));
    }

    #[Test]
    public function onlyADeclarationThatIsApiHasAPage(): void
    {
        $kinds = [];
        foreach (ApiStatus::cases() as $status) {
            $kinds[$status->value] = PortalPageKind::ofDeclaration($status)?->value;
        }

        $this->assertSame(['candidate' => 'api-candidate', 'explicit-api' => 'api-explicit-api'], $this->given($kinds));
        $this->assertSame([PortalPageKind::ExplicitApi, PortalPageKind::ApiCandidate], array_values(array_filter(PortalPageKind::cases(), static fn(PortalPageKind $kind): bool => $kind->isDeclaration())));
    }

    /**
     * @param array<string, string|null> $kinds
     * @return array<string, string> Those that are not null, by key
     */
    private function given(array $kinds): array
    {
        $given = array_filter($kinds, static fn(?string $kind): bool => null !== $kind);
        ksort($given);

        return $given;
    }
}
