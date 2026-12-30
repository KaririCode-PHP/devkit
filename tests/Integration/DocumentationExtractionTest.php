<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Integration;

use KaririCode\Devkit\Command\DocumentationExtractCommand;
use KaririCode\Devkit\Core\DocumentationApiSurface;
use KaririCode\Devkit\Core\DocumentationDeclarationDetails;
use KaririCode\Devkit\Core\DocumentationExamples;
use KaririCode\Devkit\Core\DocumentationHierarchy;
use KaririCode\Devkit\Core\DocumentationInventory;
use KaririCode\Devkit\Core\DocumentationMemberComposition;
use KaririCode\Devkit\Core\DocumentationMembers;
use KaririCode\Devkit\Core\DocumentationMethodComposition;
use KaririCode\Devkit\Core\DocumentationNamespaceResolver;
use KaririCode\Devkit\Core\DocumentationParameters;
use KaririCode\Devkit\Core\DocumentationPhpDoc;
use KaririCode\Devkit\Core\DocumentationPropertyHooks;
use KaririCode\Devkit\Core\DocumentationRelationships;
use KaririCode\Devkit\Core\DocumentationSymbols;
use KaririCode\Devkit\Core\DocumentationTraitAdaptations;
use KaririCode\Devkit\Core\DocumentationTypeResolver;
use KaririCode\Devkit\Documentation\ContextualName;
use KaririCode\Devkit\Documentation\MemberCompositionIssue;
use KaririCode\Devkit\Documentation\MemberCompositionProblem;
use KaririCode\Devkit\Documentation\SourceFolder;
use KaririCode\Devkit\Exception\InvalidDocumentationCommandArgumentsException;
use KaririCode\Devkit\Tests\Integration\Support\KcodeTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(DocumentationExtractCommand::class)]
#[CoversClass(DocumentationApiSurface::class)]
#[CoversClass(DocumentationDeclarationDetails::class)]
#[CoversClass(DocumentationExamples::class)]
#[CoversClass(DocumentationHierarchy::class)]
#[CoversClass(DocumentationInventory::class)]
#[CoversClass(DocumentationMemberComposition::class)]
#[CoversClass(DocumentationMembers::class)]
#[CoversClass(DocumentationMethodComposition::class)]
#[CoversClass(DocumentationNamespaceResolver::class)]
#[CoversClass(DocumentationParameters::class)]
#[CoversClass(DocumentationPhpDoc::class)]
#[CoversClass(DocumentationPropertyHooks::class)]
#[CoversClass(DocumentationRelationships::class)]
#[CoversClass(DocumentationSymbols::class)]
#[CoversClass(DocumentationTraitAdaptations::class)]
#[CoversClass(DocumentationTypeResolver::class)]
#[CoversClass(SourceFolder::class)]
#[CoversClass(ContextualName::class)]
#[CoversClass(MemberCompositionIssue::class)]
#[CoversClass(MemberCompositionProblem::class)]
#[CoversClass(InvalidDocumentationCommandArgumentsException::class)]
final class DocumentationExtractionTest extends KcodeTestCase
{
    #[Test]
    public function extractsNamedTypesWithoutLoadingCode(): void
    {
        file_put_contents(
            $this->projectRoot . '/src/Types.php',
            '<?php namespace Demo; interface Contract {} final class Service implements Contract {} enum State {case Ready;} trait Shared {} $x = new class {}; $y = Service::class; throw new \RuntimeException("never run");',
        );

        $result = $this->kcode(['docs:extract']);
        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $report = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(['Demo\\Contract', 'Demo\\Service', 'Demo\\State', 'Demo\\Shared'], array_column($report['symbols'], 'name'));
        $this->assertSame(['interface', 'class', 'enum', 'trait'], array_column($report['symbols'], 'kind'));
    }

    #[Test]
    public function extractsDeclaredMethodMetadataWithoutLoadingCode(): void
    {
        file_put_contents($this->projectRoot . '/src/Service.php', <<<'PHP'
            <?php
            namespace Demo;
            /** Type documentation. */
            #[Example(['a', 'b'])]
            final class Service
            {
                /** Method documentation. */
                #[Example([1, 2])]
                public static function work(int $a, array $b = [1, 2]): ?string
                {
                    $nested = function (): void {};
                    $object = new class { public function hidden(): void {} };
                    $value = "{$a}";
                    return null;
                }
                /** @internal */
                protected function &reference(): mixed {}
                private function secret(): void {}
                public function match(): void {}
            }
            interface Contract
            {
                function run(): void;
            }
            PHP);

        $result = $this->kcode(['docs:extract']);
        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $report = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('1.11', $report['schemaVersion']);
        $type = $report['symbols'][0];
        $this->assertSame(['final'], $type['modifiers']);
        $this->assertSame(["#[Example(['a', 'b'])]"], $type['attributes']);
        $this->assertSame('/** Type documentation. */', $type['phpDoc']);
        $methods = $type['methods'];
        $this->assertSame(['work', 'reference', 'secret', 'match'], array_column($methods, 'name'));
        $this->assertSame(['public', 'protected', 'private', 'public'], array_column($methods, 'visibility'));
        $this->assertSame(['public', 'static'], $methods[0]['modifiers']);
        $this->assertSame(['#[Example([1, 2])]'], $methods[0]['attributes']);
        $this->assertSame('/** Method documentation. */', $methods[0]['phpDoc']);
        $this->assertSame('int $a, array $b = [1, 2]', $methods[0]['parameters']);
        $this->assertSame('?string', $methods[0]['returnType']);
        $this->assertTrue($methods[1]['internal']);
        $this->assertTrue($methods[1]['returnsByReference']);
        $this->assertSame('public', $report['symbols'][1]['methods'][0]['visibility']);
        $this->assertSame('void', $report['symbols'][1]['methods'][0]['returnType']);
    }

    #[Test]
    public function extractsParameterDetailsWithoutEvaluatingDefaults(): void
    {
        file_put_contents($this->projectRoot . '/src/Parameters.php', <<<'PHP'
            <?php
            namespace Demo;
            final class Parameters
            {
                public function __construct(
                    #[Example([1, 2])] public readonly string $name,
                    public private(set) int $counter = 0,
                ) {}

                public function invoke(
                    (A&B)|null $value,
                    A&B &$reference,
                    #[Example('x,y')] array $options = ['x' => [1, 2]],
                    mixed $empty = null,
                    string &...$rest,
                ): void {}
            }
            PHP);

        $result = $this->kcode(['docs:extract']);
        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $report = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        $methods = $report['symbols'][0]['methods'];
        $promoted = $methods[0]['parameterDetails'];
        $this->assertSame(['public', 'readonly'], $promoted[0]['modifiers']);
        $this->assertSame(['#[Example([1, 2])]'], $promoted[0]['attributes']);
        $this->assertTrue($promoted[0]['promoted']);
        $this->assertSame(['public', 'private(set)'], $promoted[1]['modifiers']);
        $this->assertSame('0', $promoted[1]['defaultExpression']);

        $parameters = $methods[1]['parameterDetails'];
        $this->assertSame(['value', 'reference', 'options', 'empty', 'rest'], array_column($parameters, 'name'));
        $this->assertSame([0, 1, 2, 3, 4], array_column($parameters, 'position'));
        $this->assertSame('(A&B)|null', $parameters[0]['type']);
        $this->assertSame('A&B', $parameters[1]['type']);
        $this->assertTrue($parameters[1]['byReference']);
        $this->assertSame("['x' => [1, 2]]", $parameters[2]['defaultExpression']);
        $this->assertSame(["#[Example('x,y')]"], $parameters[2]['attributes']);
        $this->assertTrue($parameters[3]['hasDefault']);
        $this->assertSame('null', $parameters[3]['defaultExpression']);
        $this->assertTrue($parameters[4]['byReference']);
        $this->assertTrue($parameters[4]['variadic']);
        $this->assertFalse($parameters[4]['hasDefault']);
        $this->assertNull($parameters[4]['defaultExpression']);
    }

    #[Test]
    public function extractsDirectMembersAndPreservesPropertyHooks(): void
    {
        file_put_contents($this->projectRoot . '/src/Members.php', <<<'PHP'
            <?php
            namespace Demo;
            class Members
            {
                /** @internal */
                #[Example([1, 2])]
                public private(set) string $label = 'a';
                protected static ?array $first = [1, 2], $second = null;
                public const string ONE = 'one', TWO = 'two';
                private const RAW = [1, 2];
                public string $display {
                    get => $this->label;
                    set { $this->label = $value; }
                }
                public function method(int $parameter): void
                {
                    $local = 1;
                    $nested = new class { public string $other; };
                }
            }
            enum State: string
            {
                case Ready = 'ready';
                case Busy = 'busy';
                public function label(): string { return $this->value; }
            }
            PHP);

        $result = $this->kcode(['docs:extract']);
        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $report = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        $members = $report['symbols'][0]['members'];
        $this->assertSame(['label', 'first', 'second', 'ONE', 'TWO', 'RAW', 'display'], array_column($members, 'name'));
        $this->assertSame(['public', 'private(set)'], $members[0]['modifiers']);
        $this->assertSame(['#[Example([1, 2])]'], $members[0]['attributes']);
        $this->assertTrue($members[0]['internal']);
        $this->assertSame('string', $members[0]['type']);
        $this->assertSame('?array', $members[2]['type']);
        $this->assertSame('null', $members[2]['valueExpression']);
        $this->assertSame('constant', $members[3]['kind']);
        $this->assertSame('string', $members[4]['type']);
        $this->assertSame("'two'", $members[4]['valueExpression']);
        $this->assertNull($members[5]['type']);
        $this->assertSame('[1, 2]', $members[5]['valueExpression']);
        $this->assertStringContainsString('get => $this->label;', $members[6]['hooks']);
        $this->assertStringContainsString('set { $this->label = $value; }', $members[6]['hooks']);
        $this->assertSame(['get', 'set'], array_column($members[6]['hookDetails'], 'kind'));
        $this->assertSame(['expression', 'block'], array_column($members[6]['hookDetails'], 'bodyKind'));
        $this->assertSame('get', $members[6]['hookDetails'][0]['signature']);
        $this->assertSame([], $members[0]['hookDetails']);
        $this->assertSame(['Ready', 'Busy'], array_column($report['symbols'][1]['members'], 'name'));
        $this->assertSame('enum-case', $report['symbols'][1]['members'][0]['kind']);
        $this->assertSame("'ready'", $report['symbols'][1]['members'][0]['valueExpression']);
    }

    #[Test]
    public function extractsDeclaredRelationshipsWithoutResolvingAliases(): void
    {
        file_put_contents($this->projectRoot . '/src/Relationships.php', <<<'PHP'
            <?php
            namespace Demo;
            use Vendor\ParentClass as Base;
            interface Contract extends First, \Vendor\Second {}
            class Service extends Base implements Contract, namespace\Other
            {
                use LocalTrait, \Vendor\Shared {
                    LocalTrait::run insteadof \Vendor\Shared;
                    \Vendor\Shared::run as protected alternate;
                }
                use Extra;
                public function method(): void
                {
                    $a = 1;
                    $x = function () use ($a) {};
                    $obj = new class { use Hidden; };
                }
            }
            enum State: string implements Contract
            {
                use Extra;
                case Ready = 'ready';
            }
            PHP);

        $result = $this->kcode(['docs:extract']);
        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $report = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        $symbols = $report['symbols'];
        $this->assertSame(['First', '\\Vendor\\Second'], $symbols[0]['relationships']['extends']);
        $relationships = $symbols[1]['relationships'];
        $this->assertSame(['Base'], $relationships['extends']);
        $this->assertSame(['Contract', 'namespace\\Other'], $relationships['implements']);
        $this->assertCount(2, $relationships['traitUses']);
        $this->assertSame(['LocalTrait', '\\Vendor\\Shared'], $relationships['traitUses'][0]['names']);
        $this->assertStringContainsString('insteadof', $relationships['traitUses'][0]['adaptations']);
        $this->assertStringContainsString('as protected alternate', $relationships['traitUses'][0]['adaptations']);
        $this->assertSame(['Extra'], $relationships['traitUses'][1]['names']);
        $this->assertNull($relationships['traitUses'][1]['adaptations']);
        $this->assertSame('string', $symbols[2]['relationships']['backingType']);
        $this->assertSame(['Contract'], $symbols[2]['relationships']['implements']);
        $this->assertSame(['Extra'], $symbols[2]['relationships']['traitUses'][0]['names']);
    }

    #[Test]
    public function resolvesNamespaceImportsAndKeepsScopesIndependent(): void
    {
        file_put_contents($this->projectRoot . '/src/Imports.php', <<<'PHP'
            <?php
            namespace Demo {
                use Vendor\Package\{Base as ParentType, Contract, function helper, const FLAG};
                use Vendor\Tools as Tools, Vendor\Shared;
                use function Other\ignored;
                use const Other\IGNORED;
                class Service extends parenttype implements Contract, Tools\Reader, namespace\Local, \GlobalContract
                {
                    use Shared;
                    public function run(): void
                    {
                        $value = 1;
                        $closure = function () use ($value) {};
                    }
                }
                class Local extends helper {}
            }
            namespace Second {
                class Service extends ParentType {}
            }
            namespace {
                class GlobalService extends Base {}
            }
            PHP);

        $result = $this->kcode(['docs:extract']);
        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $report = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        $symbols = $report['symbols'];
        $this->assertSame(['Demo\\Service', 'Demo\\Local', 'Second\\Service', 'GlobalService'], array_column($symbols, 'name'));
        $resolved = $symbols[0]['resolvedRelationships'];
        $this->assertSame(['Vendor\\Package\\Base'], $resolved['extends']);
        $this->assertSame(['Vendor\\Package\\Contract', 'Vendor\\Tools\\Reader', 'Demo\\Local', 'GlobalContract'], $resolved['implements']);
        $this->assertSame([['Vendor\\Shared']], $resolved['traitUses']);
        $this->assertSame(['Demo\\helper'], $symbols[1]['resolvedRelationships']['extends']);
        $this->assertSame(['Second\\ParentType'], $symbols[2]['resolvedRelationships']['extends']);
        $this->assertSame(['Base'], $symbols[3]['resolvedRelationships']['extends']);
        $this->assertSame(['parenttype'], $symbols[0]['relationships']['extends']);
    }

    #[Test]
    public function resolvesNativeMemberTypesAndRetainsContextualAtoms(): void
    {
        file_put_contents($this->projectRoot . '/src/NativeTypes.php', <<<'PHP'
            <?php
            namespace Demo;
            use Vendor\{Reader as Read, Writer, Base};
            class Service extends Base
            {
                public ?Read $reader = null;
                public const string LABEL = 'service';
                public $untyped;

                public function run((Read&Writer)|null $input, \GlobalType $global, namespace\Local $local, $untyped): self {}
                public function inherited(): parent {}
                public function lateBound(): static {}
                public function native(array|false $input, callable $callback): void {}
            }
            trait Shared
            {
                public function consume(self $value): parent {}
            }
            PHP);

        $result = $this->kcode(['docs:extract']);
        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $report = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        $symbol = $report['symbols'][0];
        $types = $symbol['typeResolutions'];
        $this->assertSame('?Read', $symbol['members'][0]['type']);
        $this->assertSame('?\\Vendor\\Reader', $types['members'][0]['expression']);
        $this->assertSame('string', $types['members'][1]['expression']);
        $this->assertNull($types['members'][2]);
        $this->assertSame('(\\Vendor\\Reader&\\Vendor\\Writer)|null', $types['methods'][0]['parameters'][0]['expression']);
        $this->assertSame('\\GlobalType', $types['methods'][0]['parameters'][1]['expression']);
        $this->assertSame('\\Demo\\Local', $types['methods'][0]['parameters'][2]['expression']);
        $this->assertNull($types['methods'][0]['parameters'][3]);
        $this->assertSame('Demo\\Service', $types['methods'][0]['returnType']['atoms'][0]['target']);
        $this->assertSame('Vendor\\Base', $types['methods'][1]['returnType']['atoms'][0]['target']);
        $this->assertSame('contextual', $types['methods'][2]['returnType']['atoms'][0]['kind']);
        $this->assertFalse($types['methods'][2]['returnType']['complete']);
        $this->assertNull($types['methods'][2]['returnType']['atoms'][0]['target']);
        $this->assertSame('array|false', $types['methods'][3]['parameters'][0]['expression']);
        $this->assertSame('builtin', $types['methods'][3]['parameters'][1]['atoms'][0]['kind']);
        $this->assertSame('void', $types['methods'][3]['returnType']['expression']);
        $trait = $report['symbols'][1]['typeResolutions']['methods'][0];
        $this->assertFalse($trait['parameters'][0]['complete']);
        $this->assertFalse($trait['returnType']['complete']);
    }

    #[Test]
    public function resolvesTransitiveHierarchyWithoutAutoloading(): void
    {
        file_put_contents($this->projectRoot . '/src/Child.php', <<<'PHP'
            <?php
            namespace Demo;
            class Child extends base implements Diamond { use Outer; }
            class Missing extends \External\Base {}
            interface LoopA extends LoopB {}
            interface LoopB extends LoopA {}
            class Mismatch extends Root {}
            class Ambiguous extends Duplicate {}
            PHP);
        file_put_contents($this->projectRoot . '/src/Parents.php', <<<'PHP'
            <?php
            namespace Demo;
            class Base implements Root { use Inner; }
            interface Root {}
            interface Diamond extends Left, Right {}
            interface Left extends Root {}
            interface Right extends ROOT {}
            trait Outer { use Inner; }
            trait Inner {}
            class Duplicate {}
            PHP);
        file_put_contents($this->projectRoot . '/src/Other.php', '<?php namespace Demo; class DUPLICATE {}');

        $result = $this->kcode(['docs:extract']);
        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $report = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('1.11', $report['schemaVersion']);
        $this->assertSame(array_column($report['symbols'], 'name'), array_column($report['hierarchies'], 'name'));
        $rows = array_column($report['hierarchies'], null, 'name');
        $child = $rows['Demo\\Child'];
        $this->assertSame(['Demo\\Base'], $child['ancestors']);
        $this->assertSame(['Demo\\Root', 'Demo\\Diamond', 'Demo\\Left', 'Demo\\Right'], $child['interfaces']);
        $this->assertSame(['Demo\\Inner', 'Demo\\Outer'], $child['traits']);
        $this->assertTrue($child['complete']);
        $this->assertSame([], $child['issues']);
        $this->assertSame('outside-inventory', $rows['Demo\\Missing']['issues'][0]['reason']);
        $this->assertFalse($rows['Demo\\Missing']['complete']);
        $this->assertSame(['Demo\\LoopB'], $rows['Demo\\LoopA']['interfaces']);
        $this->assertSame('cycle', $rows['Demo\\LoopA']['issues'][0]['reason']);
        $this->assertSame('kind-mismatch', $rows['Demo\\Mismatch']['issues'][0]['reason']);
        $this->assertSame('ambiguous', $rows['Demo\\Ambiguous']['issues'][0]['reason']);
        $this->assertSame('ambiguous', $rows['Demo\\Duplicate']['issues'][0]['reason']);
        $this->assertSame('ambiguous', $rows['Demo\\DUPLICATE']['issues'][0]['reason']);
    }

    #[Test]
    public function composesKnownMethodsAndRejectsUncertainComposition(): void
    {
        file_put_contents($this->projectRoot . '/src/Composition.php', <<<'PHP'
            <?php
            namespace Demo;
            class ParentType {
                public function inherited(): void {}
                public function work(): void {}
                protected function keep(): void {}
                private function secret(): void {}
            }
            trait Inner {
                public function nested(): void {}
            }
            trait Work {
                use Inner;
                public function work(): void {}
                private function localOnly(): void {}
            }
            trait Rival { public function work(): void {} }
            class Child extends ParentType {
                use Work;
                public function KEEP(): void {}
            }
            class Grandchild extends Child {}
            class OverrideTrait extends ParentType {
                use Work;
                public function work(): void {}
            }
            class Collision extends ParentType {
                use Work, Rival;
                public function own(): void {}
            }
            class Adapted {
                use Work, Rival {
                    Work::work insteadof Rival;
                    Rival::work as protected alternate;
                    Work::nested as private;
                    Work::work as another;
                }
                public function own(): void {}
            }
            class AmbiguousAlias {
                use Work, Rival { work as alternate; }
                public function own(): void {}
            }
            class FinalTrait {
                use Work { work as final; }
                public function own(): void {}
            }
            class FinalOverride extends FinalTrait {
                public function work(): void {}
            }
            class Unknown extends \Vendor\Base {
                public function own(): void {}
            }
            interface Root { public function required(): void; }
            interface Contract extends Root {}
            class Implementation implements Contract {
                public function required(): void {}
            }
            PHP);

        $result = $this->kcode(['docs:extract']);
        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $report = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(array_column($report['symbols'], 'name'), array_column($report['methodCompositions'], 'name'));
        $rows = array_column($report['methodCompositions'], null, 'name');
        $child = $rows['Demo\\Child'];
        $methods = array_column($child['methods'], null, 'name');
        $this->assertTrue($child['complete']);
        $this->assertSame('Demo\\ParentType', $methods['inherited']['owner']);
        $this->assertSame('inherited', $methods['inherited']['origin']);
        $this->assertSame('Demo\\Work', $methods['work']['owner']);
        $this->assertSame('trait', $methods['work']['origin']);
        $this->assertSame('Demo\\Inner', $methods['nested']['owner']);
        $this->assertSame('Demo\\Child', $methods['KEEP']['owner']);
        $this->assertSame('declared', $methods['KEEP']['origin']);
        $this->assertArrayNotHasKey('secret', $methods);
        $this->assertSame('private', $methods['localOnly']['visibility']);
        $grandchild = array_column($rows['Demo\\Grandchild']['methods'], null, 'name');
        $this->assertArrayNotHasKey('localOnly', $grandchild);
        $this->assertSame('inherited', $grandchild['work']['origin']);
        $overridden = array_column($rows['Demo\\OverrideTrait']['methods'], null, 'name');
        $this->assertSame('Demo\\OverrideTrait', $overridden['work']['owner']);
        foreach (['Collision' => 'trait-method-collision', 'AmbiguousAlias' => 'trait-alias-unresolved', 'Unknown' => 'outside-inventory'] as $name => $reason) {
            $row = $rows['Demo\\' . $name];
            $this->assertFalse($row['complete']);
            $this->assertSame(['own'], array_column($row['methods'], 'name'));
            $this->assertSame($reason, $row['issues'][0]['reason']);
        }
        $final = array_column($rows['Demo\\FinalTrait']['methods'], null, 'name');
        $this->assertTrue($final['work']['final']);
        $this->assertTrue($rows['Demo\\FinalTrait']['complete']);
        $this->assertFalse($rows['Demo\\FinalOverride']['complete']);
        $this->assertSame('final-parent-override', $rows['Demo\\FinalOverride']['issues'][0]['reason']);
        $adapted = array_column($rows['Demo\\Adapted']['methods'], null, 'name');
        $this->assertTrue($rows['Demo\\Adapted']['complete']);
        $this->assertSame('Demo\\Work', $adapted['work']['owner']);
        $this->assertSame('Demo\\Rival', $adapted['alternate']['owner']);
        $this->assertSame('work', $adapted['alternate']['declaredName']);
        $this->assertSame('protected', $adapted['alternate']['visibility']);
        $this->assertSame('private', $adapted['nested']['visibility']);
        $this->assertSame('public', $adapted['another']['visibility']);
        $this->assertSame('work', $adapted['another']['declaredName']);
        $this->assertTrue($rows['Demo\\Contract']['methods'][0]['abstract']);
        $this->assertSame('Demo\\Root', $rows['Demo\\Contract']['methods'][0]['owner']);
        $this->assertSame('Demo\\Implementation', $rows['Demo\\Implementation']['methods'][0]['owner']);
    }

    #[Test]
    public function inventoriesMemberCompositionAndDocumentedApiCandidates(): void
    {
        file_put_contents($this->projectRoot . '/src/Surface.php', <<<'PHP'
            <?php
            namespace Demo;
            class Base {
                public int $count = 0;
                private int $secret = 0;
                protected const int LIMIT = 1;
            }
            /** @api */
            class Surface extends Base {
                /** Count. */
                public int $count = 1;
                /** @internal */
                public function hidden(): void {}
                /** @api */
                public function run(): void {}
                public function missing(): void {}
                protected function helper(): void {}
            }
            trait Shared { public int $value; }
            class Uncertain { use Shared; public int $own; }
            /** @internal */
            class InternalType { /** @api */ public function run(): void {} }
            PHP);

        $result = $this->kcode(['docs:extract']);
        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $report = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('1.11', $report['schemaVersion']);
        $members = array_column($report['memberCompositions'], null, 'name');
        $surface = array_column($members['Demo\\Surface']['members'], null, 'name');
        $this->assertTrue($members['Demo\\Surface']['complete']);
        $this->assertSame('Demo\\Surface', $surface['count']['owner']);
        $this->assertSame('Demo\\Base', $surface['LIMIT']['owner']);
        $this->assertSame('inherited', $surface['LIMIT']['origin']);
        $this->assertArrayNotHasKey('secret', $surface);
        $this->assertFalse($members['Demo\\Uncertain']['complete']);
        $this->assertSame(['own'], array_column($members['Demo\\Uncertain']['members'], 'name'));
        $api = array_column($report['apiSurfaces'], null, 'name');
        $items = array_column($api['Demo\\Surface']['items'], null, 'name');
        $this->assertSame('explicit-api', $items['Demo\\Surface']['status']);
        $this->assertSame('internal', $items['hidden']['status']);
        $this->assertSame('explicit-api', $items['run']['status']);
        $this->assertSame('candidate', $items['missing']['status']);
        $this->assertSame('non-public', $items['helper']['status']);
        $this->assertSame(4, $api['Demo\\Surface']['candidates']);
        $this->assertSame(3, $api['Demo\\Surface']['documented']);
        $this->assertSame(1, $api['Demo\\Surface']['undocumented']);
        $this->assertSame(0, $api['Demo\\InternalType']['candidates']);
    }

    #[Test]
    public function inventoriesPhpDocTagsAndOverrideDiagnostics(): void
    {
        file_put_contents($this->projectRoot . '/src/Diagnostics.php', <<<'PHP'
            <?php
            namespace Demo;
            /** @template T */
            class Base
            {
                public static function run(): void {}
                public function __construct(int $value) {}
            }
            class Reduced extends Base
            {
                protected static function run(): void {}
            }
            class Changed extends Base
            {
                public function run(): void {}
            }
            class Constructor extends Base
            {
                public function __construct() {}
            }
            interface Contract
            {
                public string $label { get; set; }
                /**
                 * @param list<T> $items
                 * @return array<string, T>
                 * @throws \RuntimeException
                 */
                public function collect(array $items): array;
            }
            PHP);

        $result = $this->kcode(['docs:extract']);
        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $report = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        $symbols = array_column($report['symbols'], null, 'name');
        $this->assertSame([['name' => 'template', 'value' => 'T']], $symbols['Demo\\Base']['phpDocTags']['type']);
        $tags = $symbols['Demo\\Contract']['phpDocTags']['methods'][0];
        $this->assertSame(['param', 'return', 'throws'], array_column($tags, 'name'));
        $this->assertSame(['list<T> $items', 'array<string, T>', '\\RuntimeException'], array_column($tags, 'value'));
        $hooks = $symbols['Demo\\Contract']['members'][0]['hookDetails'];
        $this->assertSame(['get', 'set'], array_column($hooks, 'kind'));
        $this->assertSame(['abstract', 'abstract'], array_column($hooks, 'bodyKind'));
        $compositions = array_column($report['methodCompositions'], null, 'name');
        $this->assertSame('reduced-parent-visibility', $compositions['Demo\\Reduced']['issues'][0]['reason']);
        $this->assertSame('changed-parent-static', $compositions['Demo\\Changed']['issues'][0]['reason']);
        $this->assertTrue($compositions['Demo\\Constructor']['complete']);
    }

    #[Test]
    public function inventoriesExamplesWithoutExecutingThem(): void
    {
        mkdir($this->projectRoot . '/examples', 0o700);
        $fence = str_repeat(\chr(96), 3);
        file_put_contents($this->projectRoot . '/README.md', "# Demo\n{$fence}php\n<?php echo 'ok';\n{$fence}\n~~~php\nreturn 1;\n~~~\n{$fence}php\n<?php echo ;\n{$fence}\n");
        file_put_contents($this->projectRoot . '/examples/demo.php', '<?php throw new \RuntimeException("never run");');

        $result = $this->kcode(['docs:examples']);
        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $report = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(['parsed', 'fragment', 'invalid', 'parsed'], array_column($report['examples'], 'syntax'));
        $this->assertSame(3, $report['examples'][0]['startLine']);
        $this->assertSame(3, $report['examples'][0]['endLine']);
        $this->assertSame($result['stdout'], $this->kcode(['docs:examples'])['stdout']);
    }

    #[Test]
    public function eachCommandPrintsItsUsageAndPurpose(): void
    {
        $helps = [
            'docs:extract' => "Usage: kcode docs:extract\n\nIndex named PHP types and declared methods without loading code (host, JSON)\n",
            'docs:examples' => "Usage: kcode docs:examples\n\nIndex PHP examples and parse status without execution (host, JSON)\n",
        ];

        foreach ($helps as $command => $help) {
            $result = $this->kcode([$command, '--help']);

            $this->assertSame(0, $result['exitCode'], $result['stderr']);
            $this->assertSame($help, $result['stdout'], $command);
        }
    }

    #[Test]
    public function eachIndexRefusesArguments(): void
    {
        foreach (['docs:extract', 'docs:examples'] as $command) {
            $result = $this->kcode([$command, 'src']);

            $this->assertSame(1, $result['exitCode'], $command);
            $this->assertSame('', $result['stdout'], $command);
            $this->assertStringContainsString('Unexpected documentation extraction arguments.', $result['stderr']);
        }
    }
}
