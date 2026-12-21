<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Command;

use InvalidArgumentException;
use KaririCode\Devkit\Command\DocumentationKnowledgeCommand;
use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Core\ProjectDetector;
use KaririCode\Devkit\Exception\MissingDocumentationArtifactArgumentException;
use KaririCode\Devkit\Exception\UnreadableKnowledgeArtifactException;
use KaririCode\Devkit\Tests\Unit\Core\DocumentationProjectTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;

#[CoversClass(DocumentationKnowledgeCommand::class)]
final class DocumentationKnowledgeCommandTest extends DocumentationProjectTestCase
{
    /**
     * Each {root} in the arguments and the diagnostic context stands for the project directory.
     *
     * @param list<string> $arguments
     * @param class-string<InvalidArgumentException|RuntimeException> $exception
     */
    #[Test]
    #[DataProvider('refusedArguments')]
    public function refusesArgumentsThatDoNotNameReadableArtifacts(bool $federation, array $arguments, string $exception, string $message, ?string $path = null): void
    {
        $this->write('first.json', '{}');
        $this->write('second.json', '{}');
        $arguments = array_map(fn(string $argument): string => str_replace('{root}', $this->root, $argument), $arguments);

        try {
            new DocumentationKnowledgeCommand($federation)->execute(new Devkit(new ProjectDetector()), $arguments);
            $this->fail('The arguments were accepted.');
        } catch (InvalidArgumentException|RuntimeException $caught) {
            $this->assertSame([$exception, $message], [$caught::class, $caught->getMessage()]);
            if ($caught instanceof UnreadableKnowledgeArtifactException) {
                $this->assertNotNull($path);
                $this->assertSame(str_replace('{root}', $this->root, $path), $caught->path);
            }
        }
    }

    /** @return iterable<string, array{bool, list<string>, class-string<InvalidArgumentException|RuntimeException>, string, 4?: string}> */
    public static function refusedArguments(): iterable
    {
        $paths = 'Expected knowledge artifact file paths.';
        $unreadable = 'Cannot read knowledge artifact.';

        yield 'nothing to verify' => [false, [], MissingDocumentationArtifactArgumentException::class, $paths];
        yield 'only --publication to verify' => [false, ['--publication'], MissingDocumentationArtifactArgumentException::class, $paths];
        yield 'two artifacts to verify' => [false, ['{root}/first.json', '{root}/second.json'], MissingDocumentationArtifactArgumentException::class, $paths];
        yield 'two missing artifacts to verify' => [false, ['--publication', '{root}/missing.json', '{root}/other.json'], MissingDocumentationArtifactArgumentException::class, $paths];
        yield 'nothing to federate' => [true, [], MissingDocumentationArtifactArgumentException::class, $paths];
        yield 'only --publication to federate' => [true, ['--publication'], MissingDocumentationArtifactArgumentException::class, $paths];
        yield 'a missing artifact' => [false, ['{root}/missing.json'], UnreadableKnowledgeArtifactException::class, $unreadable, '{root}/missing.json'];
        yield 'a second --publication' => [false, ['--publication', '--publication'], UnreadableKnowledgeArtifactException::class, $unreadable, '--publication'];
        yield 'a directory' => [true, ['{root}/first.json', '{root}'], UnreadableKnowledgeArtifactException::class, $unreadable, '{root}'];
        yield 'a missing artifact after a readable one' => [true, ['--publication', '{root}/first.json', '{root}/missing.json'], UnreadableKnowledgeArtifactException::class, $unreadable, '{root}/missing.json'];
    }
}
