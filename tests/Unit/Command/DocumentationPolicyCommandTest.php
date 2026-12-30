<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Command;

use InvalidArgumentException;
use KaririCode\Devkit\Command\DocumentationPolicyCommand;
use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Core\ProjectDetector;
use KaririCode\Devkit\Exception\InvalidDocumentationCommandArgumentsException;
use KaririCode\Devkit\Exception\UnexpectedDocumentationPolicyArgumentException;
use KaririCode\Devkit\Tests\Unit\Core\DocumentationProjectTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(DocumentationPolicyCommand::class)]
#[CoversClass(InvalidDocumentationCommandArgumentsException::class)]
final class DocumentationPolicyCommandTest extends DocumentationProjectTestCase
{
    /** @param list<string> $arguments */
    #[Test]
    #[DataProvider('refusedArguments')]
    public function refusesAnUnexpectedArgumentBeforeItChecksAnything(bool $referencesOnly, array $arguments, string $message, ?string $argument = null): void
    {
        $devkit = new Devkit(new ProjectDetector());
        $devkit->context($this->root);

        try {
            new DocumentationPolicyCommand($referencesOnly)->execute($devkit, $arguments);
            $this->fail('The arguments were accepted.');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame($message, $exception->getMessage());
            if (null === $argument) {
                $this->assertInstanceOf(InvalidDocumentationCommandArgumentsException::class, $exception);
            } else {
                $this->assertInstanceOf(UnexpectedDocumentationPolicyArgumentException::class, $exception);
                $this->assertSame($argument, $exception->argument);
            }
        }
    }

    /** @return iterable<string, array{bool, list<string>, string, 3?: string}> */
    public static function refusedArguments(): iterable
    {
        $policy = 'Unexpected or duplicate documentation policy argument.';

        yield 'an argument of the reference check' => [true, ['--min=80'], 'Unexpected reference check arguments.'];
        yield 'a second minimum' => [false, ['--min=80', '--min=90'], $policy, '--min=90'];
        yield 'a second --require-complete' => [false, ['--require-complete', '--provenance', '--require-complete'], $policy, '--require-complete'];
        yield 'a second --provenance' => [false, ['--provenance', '--min=0', '--provenance'], $policy, '--provenance'];
        yield 'a minimum over 100' => [false, ['--min=101'], $policy, '--min=101'];
        yield 'a minimum with a leading zero' => [false, ['--min=050'], $policy, '--min=050'];
        yield 'an empty minimum' => [false, ['--min='], $policy, '--min='];
        yield 'an unknown argument after the valid ones' => [false, ['--min=100', '--require-complete', '--provenance', 'extra'], $policy, 'extra'];
    }
}
