<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Conformance;

use KaririCode\Devkit\Tests\Integration\Support\KcodeTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;

/** §29.1: the PHP outside `src/` keeps the budgets and rules that kcode applies to a project (ADR-047). */
#[CoversNothing]
final class BundledScriptsTest extends KcodeTestCase
{
    #[Test]
    public function theScriptsKeepTheMethodBudgets(): void
    {
        $result = $this->kcode(['complexity', 'resources/quality'], \dirname(__DIR__, 2), ['KCODE_NO_PROVISION' => '1']);

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertStringContainsString('; 0 accepted breaches', $result['stdout']);
    }

    #[Test]
    public function theScriptsTheBuilderAndTheLauncherKeepTheRulesOfAlgorithmicCost(): void
    {
        $result = $this->kcode(['perf:audit', 'resources/quality', 'bin/build-phar.php', 'bin/kcode'], \dirname(__DIR__, 2), ['KCODE_NO_PROVISION' => '1']);

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertStringContainsString(', 0 finding(s), 0 accepted by the baseline', $result['stdout']);
    }
}
