<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Integration;

use KaririCode\Devkit\Command\DocumentationExtractCommand;
use KaririCode\Devkit\Core\DocumentationDeclarationDetails;
use KaririCode\Devkit\Core\DocumentationExamples;
use KaririCode\Devkit\Core\DocumentationInventory;
use KaririCode\Devkit\Core\DocumentationMembers;
use KaririCode\Devkit\Core\DocumentationParameters;
use KaririCode\Devkit\Core\DocumentationSymbols;
use KaririCode\Devkit\Tests\Integration\Support\KcodeTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(DocumentationExtractCommand::class)]
#[CoversClass(DocumentationDeclarationDetails::class)]
#[CoversClass(DocumentationExamples::class)]
#[CoversClass(DocumentationInventory::class)]
#[CoversClass(DocumentationMembers::class)]
#[CoversClass(DocumentationParameters::class)]
#[CoversClass(DocumentationSymbols::class)]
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
        $this->assertSame('1.3', $report['schemaVersion']);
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
        $this->assertSame(['Ready', 'Busy'], array_column($report['symbols'][1]['members'], 'name'));
        $this->assertSame('enum-case', $report['symbols'][1]['members'][0]['kind']);
        $this->assertSame("'ready'", $report['symbols'][1]['members'][0]['valueExpression']);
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
}
