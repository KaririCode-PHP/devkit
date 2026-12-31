<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use KaririCode\Contract\Exception\Runtime;
use KaririCode\Devkit\Core\Pattern;
use KaririCode\Devkit\Exception\PatternFailureException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(Pattern::class)]
#[CoversClass(PatternFailureException::class)]
final class PatternTest extends TestCase
{
    #[Test]
    public function replacesEveryMatchAndKeepsATextWithoutOne(): void
    {
        $this->assertSame('a_b_c', Pattern::replace('/[^a-z]/', '_', 'a b-c'));
        $this->assertSame('abc', Pattern::replace('/[^a-z]/', '_', 'abc'));
        $this->assertSame('', Pattern::replace('/[^a-z]/', '', '123'));
    }

    #[Test]
    public function failsInsteadOfGivingAnEmptyTextWhenTheEngineStops(): void
    {
        $limits = ['pcre.backtrack_limit' => ini_set('pcre.backtrack_limit', '1'), 'pcre.jit' => ini_set('pcre.jit', '0')];

        try {
            Pattern::replace('/(?:\D+|<\d+>)*[!?]/', '', 'a text that the pattern does not match');
            $this->fail('A replacement that stopped gave a text.');
        } catch (PatternFailureException $exception) {
            $this->assertInstanceOf(Runtime::class, $exception);
            $this->assertSame(9868, $exception->getCode());
            $this->assertSame('A regular expression stopped before it had rewritten the text.', $exception->getMessage());
        } finally {
            foreach ($limits as $name => $value) {
                ini_set($name, (string) $value);
            }
        }
    }
}
