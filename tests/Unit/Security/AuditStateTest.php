<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Security;

use KaririCode\Devkit\Security\AuditState;
use KaririCode\Devkit\Security\ScanStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(AuditState::class)]
final class AuditStateTest extends TestCase
{
    #[Test]
    public function hasTheWordOfEveryWayAScanEndsAndOneForNoAudit(): void
    {
        $words = array_map(static fn(ScanStatus $status): string => AuditState::of($status)->value, ScanStatus::cases());

        $this->assertSame(array_column(ScanStatus::cases(), 'value'), $words);
        $this->assertSame(AuditState::NotAssessed, AuditState::of(null));
        $this->assertSame([...$words, 'not_assessed'], array_column(AuditState::cases(), 'value'));
    }
}
