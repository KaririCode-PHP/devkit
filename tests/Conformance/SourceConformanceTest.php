<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Conformance;

use KaririCode\Contract\Exception\Conflict;
use KaririCode\Contract\Exception\NotFound;
use KaririCode\Contract\Exception\PermissionDenied;
use KaririCode\Contract\Exception\Protocol;
use KaririCode\Contract\Exception\ResourceExhausted;
use KaririCode\Contract\Exception\Unauthenticated;
use KaririCode\Contract\Exception\Validation;
use KaririCode\Devkit\Command\McpCommand;
use KaririCode\Devkit\Mcp\Request;
use PhpParser\Node;
use PhpParser\Node\Attribute;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Cast;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\ErrorSuppress;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\InterpolatedStringPart;
use PhpParser\Node\Name;
use PhpParser\Node\Param;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Global_;
use PhpParser\Node\Stmt\Property;
use PhpParser\Node\Stmt\Static_;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;
use PhpParser\PrettyPrinter\Standard;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

final class SourceConformanceTest extends TestCase
{
    /** They hand out foreign input that is not judged yet: decoded JSON, and what a project writes in devkit.php. */
    private const array DECODERS = ['Decoded', 'DevkitConfig', 'DocumentationJsonFields'];

    /**
     * Besides the classes named after it, a Reader or a Record, these take a map nobody has typed: an entry of
     * devkit.php or of composer.json, the environment, a member of the MCP protocol, or a document to be written.
     */
    private const array TAKERS_OF_DOCUMENTS = [
        'AssurancePlan', 'ComposerScriptRewriter', 'DevkitConfig', 'DockerConfiguration', 'DockerSettings', 'DocumentationJsonFields', 'PerformanceSettings', 'ProjectContext',
        'Request', 'Response', 'RuntimeOptions', 'SpecificationAsvsMinimums', 'SpecificationDeclarations', 'StackProfile', 'Tool', 'YamlWriter',
    ];

    /** The families an edge answers as a fault of the request's caller (§8.4). */
    private const array CLIENT_FAULTS = [Validation::class, Protocol::class, NotFound::class, Unauthenticated::class, PermissionDenied::class, Conflict::class, ResourceExhausted::class];

    /** An array as a document names it when nobody has typed its values. */
    private const string UNTYPED = '/\b(?:array|list|iterable)<(?:[^<>]*, *)?mixed>/';

    /** A shape that names one of its keys, whatever the shapes inside it look like. */
    private const string NAMED_FIELD = '/\b(?:array|list|object)\{(?:(?:[^{}]|(\{(?:[^{}]|(?1))*\}))*,)?[\s*]*[\'"]?[a-z_][\w-]*[\'"]?\??:(?!:)/i';

    /** The functions of PHP that say in a warning why a file, a directory or a program did not answer. */
    private const array WARN_WHEN_THEY_FAIL = [
        'copy', 'file', 'file_get_contents', 'file_put_contents', 'fopen', 'hash_file', 'mkdir', 'opendir', 'proc_open', 'readlink', 'rename', 'rmdir', 'scandir', 'symlink',
        'tempnam', 'touch', 'unlink',
    ];

    /** They keep a run, a session, or what they resolved once; every other property is set once (§5.2). */
    private const array STATEFUL = ['AbstractToolRunner', 'Application', 'AssureCommand', 'Devkit', 'McpProtocol', 'TrivyImageAdapter', 'ZapDastAdapter'];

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
    public function productionHasNoGlobalAccessAssertionsOrInlineSuppressions(): void
    {
        $parser = new ParserFactory()->createForNewestSupportedVersion();
        foreach (self::phpFiles('src') as $file) {
            $source = self::read($file);
            self::assertSame([], self::forbiddenConstructs($source, $parser->parse($source) ?? []), $file);
        }
    }

    #[Test]
    public function distinguishesSyntaxAndDirectivesFromTextAndMethodNames(): void
    {
        $parser = new ParserFactory()->createForNewestSupportedVersion();
        $source = <<<'PHP'
            <?php
            // @phpstan-ignore variable.undefined
            /** @psalm-suppress MixedArgument */
            assert($GLOBALS['state']);
            \ASSERT(true);
            PHP;
        self::assertSame(['@phpstan-ignore', '@psalm-suppress', 'assert', '$GLOBALS', 'assert'], self::forbiddenConstructs($source, $parser->parse($source) ?? []));
        $allowed = <<<'PHP'
            <?php
            $message = '$GLOBALS assert() @phpstan-ignore @psalm-suppress';
            // Mentioning @psalm-suppress in prose is not a directive.
            $object->assert(true);
            Example::assert(true);
            PHP;
        self::assertSame([], self::forbiddenConstructs($allowed, $parser->parse($allowed) ?? []));
    }

    /**
     * @param list<Node> $nodes
     * @return list<string>
     */
    private static function forbiddenConstructs(string $source, array $nodes): array
    {
        $found = [];
        foreach (\PhpToken::tokenize($source) as $token) {
            if (\in_array($token->id, [T_COMMENT, T_DOC_COMMENT], true)) {
                preg_match_all('~^\h*(?://|\#|/\*+|\*)\h*(@phpstan-ignore(?:-next-line|-line)?|@psalm-suppress)\b~m', $token->text, $matches);
                array_push($found, ...$matches[1]);
            }
        }
        $uses = new NodeFinder()->find($nodes, static fn(Node $node): bool => ($node instanceof Variable && 'GLOBALS' === $node->name)
            || ($node instanceof FuncCall && $node->name instanceof Name && ! $node->name->isRelative() && 'assert' === strtolower($node->name->toString())));
        foreach ($uses as $use) {
            $found[] = $use instanceof Variable ? '$GLOBALS' : 'assert';
        }

        return $found;
    }

    #[Test]
    public function assessmentAndValueTypesDoNotDependOnTransportAdapters(): void
    {
        foreach (['src/Architecture', 'src/ValueObject'] as $directory) {
            $files = iterator_to_array(self::phpFiles($directory));
            self::assertNotEmpty($files);
            foreach ($files as $file) {
                self::assertSame([], self::transportReferences(self::read($file)), $file);
            }
        }
    }

    #[Test]
    public function transportReferencesResolveAliasesAndRespectNamespaceBoundaries(): void
    {
        $source = <<<'PHP'
            <?php
            namespace KaririCode\Devkit\Architecture;
            use KaririCode\Devkit\Mcp\Request as Message;
            use KaririCode\Devkit\CommandLine\Label;
            function inspect(Message $message, Label $label): void {
                new \KaririCode\Devkit\Command\McpCommand();
                echo 'KaririCode\Devkit\Command\Ignored';
            }
            PHP;

        self::assertSame([Request::class, McpCommand::class], self::transportReferences($source));
    }

    /** @return list<string> */
    private static function transportReferences(string $source): array
    {
        $parser = new ParserFactory()->createForNewestSupportedVersion();
        $nodes = new NodeTraverser(new NameResolver())->traverse($parser->parse($source) ?? []);
        $references = [];
        foreach (new NodeFinder()->findInstanceOf($nodes, Name\FullyQualified::class) as $name) {
            if (1 === preg_match('~^KaririCode\\\\Devkit\\\\(?:Command|Mcp)\\\\~i', $name->toString())) {
                $references[] = $name->toString();
            }
        }

        return $references;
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

    /** A result with named fields is a type of its own (§18), so no documented type is a shape with named keys. */
    #[Test]
    public function sourceDoesNotDescribeArraysWithNamedFields(): void
    {
        foreach (self::phpFiles('src') as $file) {
            foreach (\PhpToken::tokenize(self::read($file)) as $token) {
                if (T_DOC_COMMENT === $token->id) {
                    self::assertDoesNotMatchRegularExpression(self::NAMED_FIELD, $token->text, $file . ':' . $token->line);
                }
            }
        }
    }

    /** What leaves a class is typed: a positional array is for its private methods, and an untyped one for an encoder. */
    #[Test]
    public function sourceTypesDoNotHandUntypedArraysToOtherClasses(): void
    {
        foreach (self::sourceTypes() as $file => $type) {
            $name = $type->name?->toString() ?? '';
            $handlesDocuments = str_ends_with($name, 'Record') || \in_array($name, self::DECODERS, true);
            foreach (self::openDeclarations($type) as $line => $declared) {
                self::assertDoesNotMatchRegularExpression('/\b(?:array|list|object)\{/', $declared, $file . ':' . $line);
                preg_match_all('/@return\s[^@]*/', $declared, $returned);
                self::assertTrue($handlesDocuments || 1 !== preg_match(self::UNTYPED, implode(' ', $returned[0])), $file . ':' . $line);
            }
        }
    }

    #[Test]
    public function onlyReadersAndEncodersTakeUntypedArrays(): void
    {
        $takers = [];
        foreach (self::sourceTypes() as $type) {
            $name = $type->name?->toString() ?? '';
            preg_match_all('/@(?:param|var)\s[^@]*/', implode(' ', self::openDeclarations($type)), $taken);
            if (1 !== preg_match('/(?:Reader|Record)$/', $name) && 1 === preg_match(self::UNTYPED, implode(' ', $taken[0]))) {
                $takers[] = $name;
            }
        }
        sort($takers);
        self::assertSame(self::TAKERS_OF_DOCUMENTS, $takers);
    }

    /** §8.4: one code for each class and no other, and for each rule a text of its own that no caller writes. */
    #[Test]
    public function exceptionsStateTheirOwnRules(): void
    {
        $finder = new NodeFinder();
        $printer = new Standard();
        $codes = [];
        foreach (self::sourceTypes() as $file => $type) {
            if (! str_contains($file, '/src/Exception/') || ! $type instanceof Class_ || $type->isAbstract()) {
                continue;
            }
            $constructor = $type->getMethod('__construct')->stmts ?? [];
            $constructors = array_filter($type->getMethods(), static fn(ClassMethod $method): bool => $method->isStatic() && $method->isPublic());
            foreach ($constructors as $named) {
                self::assertNotNull($finder->findFirst([...$constructor, ...($named->stmts ?? [])], static fn(Node $node): bool => $node instanceof ClassConstFetch || self::isText($node)), $file . ':' . $named->getStartLine());
            }
            $bodies = array_map(static fn(ClassMethod $method): string => $printer->prettyPrint($method->stmts ?? []), $constructors);
            self::assertSame(array_unique($bodies), $bodies, $file);
            foreach ($finder->findInstanceOf($constructors, Param::class) as $parameter) {
                self::assertDoesNotMatchRegularExpression('/\A\$(?:message|text|reason|rule|detail)\z/', $printer->prettyPrint([$parameter->var]), $file);
            }
            $own = array_filter($finder->findInstanceOf([$type], Int_::class), static fn(Int_ $number): bool => $number->value >= 1000);
            self::assertCount(1, $own, $file);
            $codes[$file] = array_values($own)[0]->value;
        }
        self::assertSame(array_unique($codes), $codes, 'Two exceptions share a code.');
    }

    /** §8.4: an argument tells a named constructor what failed, such as a name or a limit, and never why. */
    #[Test]
    public function callersDoNotWriteTheTextOfAnException(): void
    {
        $finder = new NodeFinder();
        foreach (self::sourceTypes() as $file => $type) {
            foreach ($finder->findInstanceOf([$type], StaticCall::class) as $call) {
                if ($call->class instanceof Name && str_ends_with($call->class->getLast(), 'Exception')) {
                    self::assertNull($finder->findFirst($call->args, self::isText(...)), $file . ':' . $call->getStartLine());
                }
            }
        }
    }

    /**
     * §8.4: what a tool, a file or a project answers is never the fault of a request's caller. The one request Devkit
     * answers is a call of an MCP tool, and it refuses one with a CallRefusal, not with an exception. The interfaces
     * decide the family, as `Category::of()` of `kariricode/exception` does; Devkit does not require that package.
     */
    #[Test]
    public function noExceptionIsAFaultOfTheCaller(): void
    {
        foreach (self::sourceTypes() as $file => $type) {
            if (str_contains($file, '/src/Exception/')) {
                $families = class_implements('KaririCode\\Devkit\\Exception\\' . $type->name?->toString()) ?: [];
                self::assertSame([], array_intersect(self::CLIENT_FAULTS, $families), $file);
            }
        }
    }

    #[Test]
    public function onlyServicesKeepStateThatChanges(): void
    {
        $stateful = [];
        foreach (self::sourceTypes() as $file => $type) {
            if ($type instanceof Class_ && ! $type->isReadonly()) {
                $declared = array_any($type->getProperties(), static fn(Property $property): bool => ! $property->isReadonly() && [] === $property->hooks);
                $promoted = array_any($type->getMethod('__construct')->params ?? [], static fn(Param $parameter): bool => $parameter->isPromoted() && ! $parameter->isReadonly());
                if ($declared || $promoted) {
                    $stateful[] = basename($file, '.php');
                }
            }
        }
        sort($stateful);
        self::assertSame(self::STATEFUL, $stateful);
    }

    /** §29.2: a decision or a specification that the code or a document names is in this repository. */
    #[Test]
    public function referencesToDecisionsAndSpecificationsAreIntact(): void
    {
        $root = \dirname(__DIR__, 2);
        $files = [$root . '/README.md', $root . '/AGENTS.md', $root . '/SECURITY.md', $root . '/CHANGELOG.md', $root . '/bin/kcode', $root . '/bin/build-phar.php'];
        foreach (['src', 'docs', 'resources/quality', 'resources/evidence', 'resources/security', 'tests/Unit', 'tests/Integration', 'tests/Conformance'] as $directory) {
            array_push($files, ...self::files($directory));
        }
        // P0-CLOSURE.md tells which specifications of an experiment were never merged.
        foreach (array_diff($files, [$root . '/docs/security/P0-CLOSURE.md']) as $file) {
            preg_match_all('/\b(ADR|SPEC)-\d{3}\b/', self::read($file), $references, PREG_SET_ORDER);
            foreach ($references as [$document, $kind]) {
                self::assertNotSame([], glob($root . '/docs/' . strtolower($kind) . '/' . $document . '-*.md'), $file . ': ' . $document);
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

    /** §16.2: a method acts or answers. One that acts says in a type of its own what came of it, not with a flag. */
    #[Test]
    public function methodsThatActDoNotReturnASuccessFlag(): void
    {
        foreach (self::sourceTypes() as $file => $type) {
            foreach ($type->getMethods() as $method) {
                if (1 === preg_match('/^(?:add|copy|create|delete|enable|insert|lock|move|remove|rename|replace|save|store|update|write)(?![a-z])/', $method->name->toString())) {
                    self::assertFalse($method->returnType instanceof Identifier && 'bool' === $method->returnType->toString(), $file . ':' . $method->getStartLine());
                }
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

    /** The levels inside this package: a parent of PHP itself is not one. */
    #[Test]
    public function sourceInheritanceIsAtMostTwoLevelsDeep(): void
    {
        $parents = [];
        foreach (self::sourceTypes() as $type) {
            if ($type instanceof Class_ && $type->name instanceof Identifier) {
                $parents[$type->name->toString()] = $type->extends?->getLast();
            }
        }
        foreach ($parents as $class => $parent) {
            $depth = 0;
            for (; null !== $parent && \array_key_exists($parent, $parents); $parent = $parents[$parent]) {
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

    /** §18: a cast turns the false or the null of a call that failed into an empty text or a zero, and the failure is lost. */
    #[Test]
    public function castsDoNotHideACallThatFailed(): void
    {
        $parser = new ParserFactory()->createForNewestSupportedVersion();
        $finder = new NodeFinder();
        foreach ([...self::phpFiles('src'), ...self::phpFiles('resources/quality'), \dirname(__DIR__, 2) . '/bin/kcode'] as $file) {
            $nodes = new NodeTraverser(new NameResolver())->traverse($parser->parse(self::read($file)) ?? []);
            $class = $finder->findFirstInstanceOf($nodes, ClassLike::class)?->namespacedName?->toString() ?? '';
            foreach ($finder->findInstanceOf($nodes, Cast::class) as $cast) {
                $call = $cast->expr instanceof ErrorSuppress ? $cast->expr->expr : $cast->expr;
                self::assertFalse(self::mayFail($call, $class), $file . ':' . $cast->getStartLine());
            }
        }
    }

    /** §26: a failure is told once, in the words of kcode. The warning of PHP would come before them and name a line of kcode. */
    #[Test]
    public function aCallThatFailsOnAFileOrAProgramDoesNotWarn(): void
    {
        $parser = new ParserFactory()->createForNewestSupportedVersion();
        $finder = new NodeFinder();
        foreach (self::phpFiles('src') as $file) {
            $nodes = $parser->parse(self::read($file)) ?? [];
            $silent = array_map(static fn(ErrorSuppress $suppression): Expr => $suppression->expr, $finder->findInstanceOf($nodes, ErrorSuppress::class));
            foreach ($finder->findInstanceOf($nodes, FuncCall::class) as $call) {
                if ($call->name instanceof Name && \in_array($call->name->toLowerString(), self::WARN_WHEN_THEY_FAIL, true)) {
                    self::assertTrue(\in_array($call, $silent, true), $file . ':' . $call->getStartLine());
                }
            }
        }
    }

    /** PHPUnit names a covered class that does not exist only in a run that collects coverage. */
    #[Test]
    public function everyClassThatATestCoversExists(): void
    {
        $parser = new ParserFactory()->createForNewestSupportedVersion();
        $finder = new NodeFinder();
        foreach (['tests/Unit', 'tests/Integration'] as $directory) {
            foreach (self::phpFiles($directory) as $file) {
                $nodes = new NodeTraverser(new NameResolver())->traverse($parser->parse(self::read($file)) ?? []);
                foreach ($finder->findInstanceOf($nodes, Attribute::class) as $attribute) {
                    if (\in_array($attribute->name->toString(), [CoversClass::class, UsesClass::class], true)) {
                        $class = $finder->findFirstInstanceOf($attribute->args, Name::class)?->toString() ?? '';
                        self::assertTrue(class_exists($class), $file . ':' . $attribute->getStartLine() . ' ' . $class);
                    }
                }
            }
        }
    }

    /**
     * Whether the expression calls a function of PHP, a static method or a method of `$this` whose declared type has
     * the false or the null of a failure. The type of any other object is not read.
     */
    private static function mayFail(Expr $call, string $class): bool
    {
        $method = match (true) {
            $call instanceof StaticCall && $call->class instanceof Name => [$call->class->isSpecialClassName() ? $class : $call->class->toString(), $call->name],
            $call instanceof MethodCall && $call->var instanceof Variable && 'this' === $call->var->name => [$class, $call->name],
            default => null,
        };
        $type = match (true) {
            null !== $method && $method[1] instanceof Identifier && method_exists($method[0], $method[1]->toString()) => new \ReflectionMethod($method[0], $method[1]->toString())->getReturnType(),
            $call instanceof FuncCall && $call->name instanceof Name && \function_exists($call->name->getLast()) => new \ReflectionFunction($call->name->getLast())->getReturnType(),
            default => null,
        };

        return $type instanceof \ReflectionType && 'mixed' !== (string) $type && ($type->allowsNull() || \in_array('false', explode('|', (string) $type), true));
    }

    /** Whether the node is words that a person reads, and not a name or a number. */
    private static function isText(Node $node): bool
    {
        return ($node instanceof String_ || $node instanceof InterpolatedStringPart) && 1 === preg_match('/\w \S/', $node->value);
    }

    /** @return array<int, string> By line, what a type documents about its methods and properties that are not private */
    private static function openDeclarations(ClassLike $type): array
    {
        $promoted = array_filter($type->getMethod('__construct')->params ?? [], static fn(Param $parameter): bool => $parameter->isPromoted());
        $declared = [];
        foreach ([...$type->getMethods(), ...$type->getProperties(), ...$promoted] as $member) {
            if (! $member->isPrivate()) {
                // A constructor on one line shares it with the properties it promotes.
                $declared[$member->getStartLine()] = ($declared[$member->getStartLine()] ?? '') . $member->getDocComment()?->getText();
            }
        }

        return $declared;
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
        foreach (self::files($directory) as $file) {
            if (str_ends_with($file, '.php')) {
                yield $file;
            }
        }
    }

    /** @return iterable<string> */
    private static function files(string $directory): iterable
    {
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(\dirname(__DIR__, 2) . '/' . $directory, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if ($file instanceof \SplFileInfo && $file->isFile()) {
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
