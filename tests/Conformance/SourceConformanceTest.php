<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Conformance;

use PhpParser\Node;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Param;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Global_;
use PhpParser\Node\Stmt\Property;
use PhpParser\Node\Stmt\Static_;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SourceConformanceTest extends TestCase
{
    #[Test]
    public function composerMutationRunsTheFullProductionCampaign(): void
    {
        $composer = json_decode(self::read(\dirname(__DIR__, 2) . '/composer.json'), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($composer);
        self::assertIsArray($composer['scripts']);
        self::assertSame([
            'Composer\\Config::disableProcessTimeout',
            'bin/kcode run infection --threads=4 --with-uncovered --with-timeouts --only-covering-test-cases --no-progress --show-mutations=0',
        ], $composer['scripts']['mutation']);
    }

    /** The instruction counts have no script: Devkit is on no request path and states no performance number (§13.4). */
    #[Test]
    public function everyCheckKeepsItsComposerScriptName(): void
    {
        $composer = json_decode(self::read(\dirname(__DIR__, 2) . '/composer.json'), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($composer);
        self::assertIsArray($composer['scripts']);
        self::assertSame([], array_diff(['phpstan', 'cs-check', 'complexity', 'perf-audit', 'test', 'mutation', 'test-conformance', 'psalm', 'security'], array_keys($composer['scripts'])));
    }

    #[Test]
    public function sourceDoesNotOverrideInferredTypesInline(): void
    {
        foreach (self::phpFiles('src') as $file) {
            $source = self::read($file);
            foreach (\PhpToken::tokenize($source) as $token) {
                if (T_DOC_COMMENT === $token->id) {
                    self::assertDoesNotMatchRegularExpression('/@var\s+[^\r\n*]+\s+\$[a-zA-Z_][a-zA-Z0-9_]*/', $token->text, $file . ':' . $token->line);
                }
            }
        }
    }

    #[Test]
    public function sourceTypeNamesDoNotUseForbiddenSuffixes(): void
    {
        $parser = new ParserFactory()->createForNewestSupportedVersion();
        $finder = new NodeFinder();
        foreach (self::phpFiles('src') as $file) {
            $nodes = $parser->parse(self::read($file)) ?? [];
            foreach ($finder->findInstanceOf($nodes, ClassLike::class) as $type) {
                if (null !== $type->name) {
                    self::assertDoesNotMatchRegularExpression('/(?:Manager|Helper|Util|Interface)$/', $type->name->toString(), $file . ':' . $type->getStartLine());
                }
            }
        }
    }

    #[Test]
    public function sourceDoesNotDeclareMagicMethodsExceptConstructors(): void
    {
        $parser = new ParserFactory()->createForNewestSupportedVersion();
        $finder = new NodeFinder();
        foreach (self::phpFiles('src') as $file) {
            $nodes = $parser->parse(self::read($file)) ?? [];
            foreach ($finder->findInstanceOf($nodes, ClassMethod::class) as $method) {
                $name = strtolower($method->name->toString());
                self::assertTrue('__construct' === $name || ! str_starts_with($name, '__'), $file . ':' . $method->getStartLine());
            }
        }
    }

    #[Test]
    public function sourceDoesNotConvertTypesToOrFromArrays(): void
    {
        foreach (self::sourceTypes() as $file => $type) {
            foreach ($type->getMethods() as $method) {
                self::assertNotContains(strtolower($method->name->toString()), ['toarray', 'fromarray', 'jsonserialize', 'serialize', 'unserialize'], $file . ':' . $method->getStartLine());
            }
        }
    }

    #[Test]
    public function sourceMethodNamesDoNotContradictTheirDeclarations(): void
    {
        foreach (self::sourceTypes() as $file => $type) {
            foreach ($type->getMethods() as $method) {
                $name = $method->name->toString();
                $place = $file . ':' . $method->getStartLine();
                $returns = $method->returnType instanceof Identifier ? $method->returnType->toString() : null;
                self::assertFalse(1 === preg_match('/^get[A-Z]/', $name) && [] === $method->params, $place);
                self::assertDoesNotMatchRegularExpression('/^set[A-Z]/', $name, $place);
                self::assertFalse(1 === preg_match('/^(?:is|has|can|should|was|needs)[A-Z]/', $name) && 'bool' !== $returns, $place);
                self::assertFalse(1 === preg_match('/^(?:get|to|as)[A-Z]/', $name) && 'void' === $returns, $place);
            }
        }
    }

    #[Test]
    public function sourcePropertiesNamedAsQuestionsAreBooleans(): void
    {
        $finder = new NodeFinder();
        foreach (self::sourceTypes() as $file => $type) {
            foreach ($finder->findInstanceOf([$type], Property::class) as $property) {
                foreach ($property->props as $item) {
                    self::assertBooleanWhenNamedAsQuestion($item->name->toString(), $property->type, $file . ':' . $property->getStartLine());
                }
            }
            foreach ($finder->findInstanceOf([$type], Param::class) as $parameter) {
                if (0 !== $parameter->flags && $parameter->var instanceof Variable && \is_string($parameter->var->name)) {
                    self::assertBooleanWhenNamedAsQuestion($parameter->var->name, $parameter->type, $file . ':' . $parameter->getStartLine());
                }
            }
        }
    }

    #[Test]
    public function finalExceptionsAreBuiltOnlyByTheirNamedConstructors(): void
    {
        foreach (self::sourceTypes() as $file => $type) {
            $isException = str_contains($file, '/src/Exception/');
            foreach ($type->getMethods() as $method) {
                foreach (new NodeFinder()->findInstanceOf([$method->returnType ?? new Identifier('mixed')], Name::class) as $returns) {
                    self::assertFalse(! $isException && str_ends_with($returns->getLast(), 'Exception'), $file . ':' . $method->getStartLine());
                }
            }
            if ($isException && $type instanceof Class_) {
                self::assertTrue($type->isAbstract() || ($type->isFinal() && true === $type->getMethod('__construct')?->isPrivate()), $file);
            }
        }
    }

    #[Test]
    public function sourceInheritanceIsAtMostTwoLevelsDeep(): void
    {
        $parents = [];
        foreach (self::sourceTypes() as $type) {
            if ($type instanceof Class_ && $type->name instanceof Identifier && $type->extends instanceof Name) {
                $parents[$type->name->toString()] = $type->extends->getLast();
            }
        }
        foreach (array_keys($parents) as $class) {
            // The levels inside this package; a parent of PHP itself ends the chain.
            $depth = 0;
            for ($parent = $parents[$class]; isset($parents[$parent]); $parent = $parents[$parent]) {
                ++$depth;
            }
            self::assertLessThanOrEqual(2, $depth, $class);
        }
    }

    /** ADR-045: no type of Devkit is an API, and each one says what it is for. */
    #[Test]
    public function sourceTypesHaveASummaryAndAreInternal(): void
    {
        foreach (self::sourceTypes() as $file => $type) {
            $document = $type->getDocComment()?->getText() ?? '';
            self::assertMatchesRegularExpression('/^\/\*\*\s*\*\s*[^\s@*]/', $document, $file);
            preg_match_all('/^\s*\*\s*@(api|experimental|internal)\b/m', $document, $tiers);
            self::assertSame(['internal'], $tiers[1], $file);
        }
    }

    #[Test]
    public function sourceDoesNotDeclareStaticStorageOrGlobalBindings(): void
    {
        $parser = new ParserFactory()->createForNewestSupportedVersion();
        $finder = new NodeFinder();
        foreach (self::phpFiles('src') as $file) {
            $nodes = $parser->parse(self::read($file)) ?? [];
            self::assertSame([], $finder->findInstanceOf($nodes, Static_::class), $file);
            self::assertSame([], $finder->findInstanceOf($nodes, Global_::class), $file);
            foreach ($finder->findInstanceOf($nodes, Property::class) as $property) {
                self::assertFalse($property->isStatic(), $file . ':' . $property->getStartLine());
            }
        }
    }

    #[Test]
    public function sourceDoesNotDeclareHooksOnReadonlyPropertiesOrClasses(): void
    {
        $parser = new ParserFactory()->createForNewestSupportedVersion();
        $finder = new NodeFinder();
        foreach (self::phpFiles('src') as $file) {
            $nodes = $parser->parse(self::read($file)) ?? [];
            foreach ($finder->findInstanceOf($nodes, Class_::class) as $class) {
                foreach ($class->getProperties() as $property) {
                    self::assertTrue([] === $property->hooks || (! $class->isReadonly() && ! $property->isReadonly()), $file . ':' . $property->getStartLine());
                }
            }
        }
    }

    #[Test]
    public function suiteMethodsUseAttributesInsteadOfNamingConventions(): void
    {
        $parser = new ParserFactory()->createForNewestSupportedVersion();
        $finder = new NodeFinder();
        foreach (['tests/Unit', 'tests/Integration', 'tests/Conformance'] as $directory) {
            foreach (self::phpFiles($directory) as $file) {
                $nodes = $parser->parse(self::read($file)) ?? [];
                foreach ($finder->findInstanceOf($nodes, ClassMethod::class) as $method) {
                    self::assertFalse(self::usesLegacyTestConvention($method), $file . ':' . $method->getStartLine());
                }
            }
        }
    }

    private static function assertBooleanWhenNamedAsQuestion(string $name, ?Node $type, string $place): void
    {
        self::assertFalse(1 === preg_match('/^(?:is|has|can|should|was|needs)[A-Z]/', $name) && (! $type instanceof Identifier || 'bool' !== $type->toString()), $place);
    }

    private static function usesLegacyTestConvention(ClassMethod $method): bool
    {
        // PHPUnit discovers public methods by a legacy test prefix or a
        // #[Test] attribute. Reject the former, including docblock @test.
        return $method->isPublic() && (str_starts_with($method->name->toString(), 'test')
            || preg_match('/(?:^|\s)@test(?:\s|$)/', $method->getDocComment()?->getText() ?? '') === 1);
    }

    /** @return iterable<string, ClassLike> Each named type of src/ by its file; no file declares two */
    private static function sourceTypes(): iterable
    {
        $parser = new ParserFactory()->createForNewestSupportedVersion();
        $finder = new NodeFinder();
        foreach (self::phpFiles('src') as $file) {
            foreach ($finder->findInstanceOf($parser->parse(self::read($file)) ?? [], ClassLike::class) as $type) {
                if (null !== $type->name) {
                    yield $file => $type;
                }
            }
        }
    }

    /** @return iterable<string> */
    private static function phpFiles(string $directory): iterable
    {
        $root = \dirname(__DIR__, 2) . '/' . $directory;
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if ($file instanceof \SplFileInfo && $file->isFile() && 'php' === $file->getExtension()) {
                yield $file->getPathname();
            }
        }
    }

    private static function read(string $file): string
    {
        $source = file_get_contents($file);
        self::assertIsString($source);

        return $source;
    }
}
