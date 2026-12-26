<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Configuration;
use KaririCode\Devkit\Core\AssurancePlan;
use KaririCode\Devkit\Exception\InvalidAssurancePlanException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(AssurancePlan::class)]
final class AssurancePlanTest extends TestCase
{
    private const array CONTROLS = ['style', 'static-analysis', 'tests', 'mutation', 'complexity', 'performance', 'architecture', 'documentation', 'dependencies', 'secrets', 'security-scan'];

    /**
     * @param array<array-key, mixed> $settings
     * @return array<string, array{category: string, command: list<string>, required: bool, origin: string}>
     */
    private function controls(array $settings, ?string $profile = null): array
    {
        $controls = [];
        foreach (AssurancePlan::resolve($settings, $profile)->controls as $control) {
            $controls[$control['id']] = ['category' => $control['category'], 'command' => $control['command'], 'required' => $control['required'], 'origin' => $control['origin']];
        }

        return $controls;
    }

    #[Test]
    public function theStandardProfileIsTheDefault(): void
    {
        $plan = AssurancePlan::resolve([]);

        $this->assertSame('standard', $plan->profile);
        $this->assertSame([], $plan->disabled);
        $this->assertSame([
            ['id' => 'style', 'category' => 'quality', 'command' => ['cs:fix', '--check'], 'required' => true, 'origin' => 'profile'],
            ['id' => 'static-analysis', 'category' => 'quality', 'command' => ['analyse'], 'required' => true, 'origin' => 'profile'],
            ['id' => 'tests', 'category' => 'quality', 'command' => ['test'], 'required' => true, 'origin' => 'profile'],
            ['id' => 'dependencies', 'category' => 'security', 'command' => ['security'], 'required' => true, 'origin' => 'profile'],
            ['id' => 'security-scan', 'category' => 'security', 'command' => ['security:scan'], 'required' => false, 'origin' => 'profile'],
        ], $plan->controls);
    }

    #[Test]
    public function theFastProfileSelectsTheStyleCheckAndTheStaticAnalysis(): void
    {
        $plan = AssurancePlan::resolve([], 'fast');

        $this->assertSame('fast', $plan->profile);
        $this->assertSame(['style', 'static-analysis'], array_column($plan->controls, 'id'));
        $this->assertSame([true, true], array_column($plan->controls, 'required'));
    }

    #[Test]
    public function theProjectNamesItsDefaultProfileAndTheCallerMayAskForTheOther(): void
    {
        $settings = ['profile' => 'fast'];

        $this->assertSame('fast', AssurancePlan::resolve($settings)->profile);
        $this->assertSame('standard', AssurancePlan::resolve($settings, 'standard')->profile);
    }

    #[Test]
    public function theProjectAddsChangesAndRemovesControlsOfAProfile(): void
    {
        $settings = ['profiles' => [
            'fast' => ['tests' => ['arguments' => ['--suite=Unit']]],
            'standard' => [
                'dependencies' => false,
                'security-scan' => ['required' => true],
                'mutation' => ['required' => false, 'arguments' => ['--min-msi=80', '--threads=max']],
                'architecture' => true,
                'style' => [],
            ],
        ]];

        $fast = $this->controls($settings, 'fast');
        $this->assertSame(['style', 'static-analysis', 'tests'], array_keys($fast));
        $this->assertSame(['category' => 'quality', 'command' => ['test', '--suite=Unit'], 'required' => true, 'origin' => 'project'], $fast['tests']);
        $this->assertSame('profile', $fast['style']['origin']);

        $plan = AssurancePlan::resolve($settings, 'standard');
        $standard = $this->controls($settings, 'standard');
        $this->assertSame(['dependencies'], $plan->disabled);
        $this->assertSame(['style', 'static-analysis', 'tests', 'mutation', 'architecture', 'security-scan'], array_keys($standard));
        $this->assertSame(['category' => 'security', 'command' => ['security:scan'], 'required' => true, 'origin' => 'project'], $standard['security-scan']);
        $this->assertSame(['category' => 'quality', 'command' => ['run', 'infection', '--min-msi=80', '--threads=max'], 'required' => false, 'origin' => 'project'], $standard['mutation']);
        // A control the project adds is required unless the project says otherwise.
        $this->assertSame(['category' => 'architecture', 'command' => ['docs:architecture'], 'required' => true, 'origin' => 'project'], $standard['architecture']);
        // Naming a control of the profile without a change keeps what the profile says, and shows who named it.
        $this->assertSame(['category' => 'quality', 'command' => ['cs:fix', '--check'], 'required' => true, 'origin' => 'project'], $standard['style']);
        $this->assertSame('profile', $standard['tests']['origin']);
    }

    #[Test]
    public function theOrderOfARunDoesNotDependOnTheOrderOfTheConfiguration(): void
    {
        $entries = array_fill_keys(self::CONTROLS, true);
        $forward = AssurancePlan::resolve(['profiles' => ['fast' => $entries]], 'fast');
        $backward = AssurancePlan::resolve(['profiles' => ['fast' => array_reverse($entries, true)]], 'fast');

        $this->assertSame(self::CONTROLS, array_column($forward->controls, 'id'));
        $this->assertSame($forward->controls, $backward->controls);
        $this->assertEquals($forward, AssurancePlan::resolve(['profiles' => ['fast' => $entries]], 'fast'));
    }

    #[Test]
    public function removingAControlTheProfileDoesNotSelectChangesNothing(): void
    {
        $plan = AssurancePlan::resolve(['profiles' => ['fast' => ['mutation' => false, 'tests' => false]]], 'fast');

        $this->assertSame([], $plan->disabled);
        $this->assertSame(['style', 'static-analysis'], array_column($plan->controls, 'id'));
    }

    #[Test]
    public function noControlStartsAnActiveScanOrAnImageScan(): void
    {
        foreach (['fast', 'standard'] as $profile) {
            $plan = AssurancePlan::resolve(['profiles' => [$profile => array_fill_keys(self::CONTROLS, true)]], $profile);
            $commands = array_map(static fn(array $control): string => $control['command'][0], $plan->controls);

            $this->assertCount(\count(self::CONTROLS), $commands);
            $this->assertSame([], array_intersect($commands, ['security:dast', 'security:image', 'security:release']));
        }
    }

    #[Test]
    public function everyControlSaysHowItIsRunAndJudged(): void
    {
        foreach (self::CONTROLS as $id) {
            $execution = AssurancePlan::execution($id);

            $this->assertNotSame([], $execution['findings'], $id);
            $this->assertNotContains(0, $execution['findings'], $id);
            $this->assertNotContains(127, $execution['findings'], $id);
            $this->assertNotNull(AssurancePlan::category($id));
        }
        $this->assertSame(['phpstan', 'psalm'], AssurancePlan::execution('static-analysis')['runners']);
        $this->assertTrue(AssurancePlan::execution('security-scan')['host']);
        $this->assertFalse(AssurancePlan::execution('tests')['host']);
        $this->assertNull(AssurancePlan::category('security:dast'));
        $this->assertSame(['fast', 'standard'], AssurancePlan::profiles());
        $this->assertSame(['security-scan', 'performance', 'architecture', 'documentation'], array_keys(AssurancePlan::REPORTS));

        $this->expectException(InvalidArgumentException::class);
        AssurancePlan::execution('unknown');
    }

    #[Test]
    public function theSummarySchemaKnowsEveryControlCategoryAndReport(): void
    {
        $schema = json_decode((string) file_get_contents(\dirname(__DIR__, 3) . '/docs/schema/assurance-summary-1.0.schema.json'), true, 64, JSON_THROW_ON_ERROR);
        $categories = array_values(array_unique(array_map(AssurancePlan::category(...), self::CONTROLS)));
        $reports = array_merge(...array_values(array_map(array_keys(...), AssurancePlan::REPORTS)));

        $this->assertEqualsCanonicalizing(self::CONTROLS, $schema['$defs']['id']['enum']);
        $this->assertEqualsCanonicalizing($categories, $schema['$defs']['control']['properties']['category']['enum']);
        $this->assertEqualsCanonicalizing($reports, $schema['$defs']['result']['properties']['evidence']['items']['properties']['file']['enum']);
    }

    /** @return iterable<string, array{array<array-key, mixed>, string|null, string}> */
    public static function refusedSettings(): iterable
    {
        yield 'unknown entry' => [['profil' => 'fast'], null, 'assurance: unknown entry'];
        yield 'profile that does not exist' => [['profile' => 'strict'], null, 'assurance: "profile" is fast or standard'];
        yield 'profile that is not a name' => [['profile' => ['fast']], null, 'assurance: "profile" is fast or standard'];
        yield 'profiles that are not an array' => [['profiles' => 'fast'], null, 'assurance: "profile" is fast or standard'];
        yield 'changes for a profile that does not exist' => [['profiles' => ['strict' => []]], null, 'assurance.profiles: unknown entry'];
        yield 'changes that are not an array' => [['profiles' => ['fast' => 'tests']], null, 'assurance.profiles.fast: expected an array of controls'];
        yield 'a list of controls instead of a map' => [['profiles' => ['fast' => ['tests']]], null, 'assurance.profiles.fast: unknown entry'];
        yield 'control that does not exist' => [['profiles' => ['standard' => ['security:dast' => true]]], null, 'assurance.profiles.standard: unknown entry'];
        yield 'explicit null profile' => [['profile' => null], null, 'assurance: "profile" is fast or standard'];
        yield 'explicit null profiles' => [['profiles' => null], null, 'assurance: "profile" is fast or standard'];
        yield 'explicit null unselected profile' => [['profiles' => ['fast' => null]], 'standard', 'assurance.profiles.fast: expected an array of controls'];
        yield 'control that is neither a switch nor an array' => [['profiles' => ['fast' => ['tests' => 'yes']]], null, 'assurance.profiles.fast.tests: expected true, false or an array'];
        yield 'unknown setting of a control' => [['profiles' => ['fast' => ['tests' => ['requried' => false]]]], null, 'assurance.profiles.fast.tests: unknown entry'];
        yield 'required that is not a boolean' => [['profiles' => ['fast' => ['tests' => ['required' => 0]]]], null, 'assurance.profiles.fast.tests.required: expected true or false'];
        yield 'arguments that are not a list' => [['profiles' => ['fast' => ['tests' => ['arguments' => ['a' => '--x']]]]], null, 'assurance.profiles.fast.tests.arguments: expected a list'];
        yield 'too many arguments' => [['profiles' => ['fast' => ['tests' => ['arguments' => array_fill(0, 33, '--x')]]]], null, 'assurance.profiles.fast.tests.arguments: expected a list'];
        yield 'argument that is not a string' => [['profiles' => ['fast' => ['tests' => ['arguments' => [1]]]]], null, 'assurance.profiles.fast.tests.arguments: each argument'];
        yield 'empty argument' => [['profiles' => ['fast' => ['tests' => ['arguments' => ['']]]]], null, 'assurance.profiles.fast.tests.arguments: each argument'];
        yield 'argument with a control character' => [['profiles' => ['fast' => ['tests' => ['arguments' => ["--x\e[2J"]]]]], null, 'assurance.profiles.fast.tests.arguments: each argument'];
        yield 'argument that is not UTF-8' => [['profiles' => ['fast' => ['tests' => ['arguments' => ["--x=\xff"]]]]], null, 'assurance.profiles.fast.tests.arguments: each argument'];
        yield 'argument that is too long' => [['profiles' => ['fast' => ['tests' => ['arguments' => [str_repeat('x', 1025)]]]]], null, 'assurance.profiles.fast.tests.arguments: each argument'];
        yield 'a mistake in the profile that is not selected' => [['profiles' => ['fast' => ['unknown' => true]]], 'standard', 'assurance.profiles.fast: unknown entry'];
        yield 'profile the caller asks for and that does not exist' => [[], 'strict', 'Unknown profile'];
    }

    /** @param array<array-key, mixed> $settings */
    #[Test]
    #[DataProvider('refusedSettings')]
    public function settingsThatAreNotUnderstoodAreRefusedWithTheirPlace(array $settings, ?string $profile, string $message): void
    {
        try {
            AssurancePlan::resolve($settings, $profile);
            $this->fail('The settings were accepted.');
        } catch (InvalidAssurancePlanException $refusal) {
            $this->assertInstanceOf(Configuration::class, $refusal);
            $this->assertSame(9752, $refusal->getCode());
            $this->assertStringStartsWith($message, $refusal->diagnostic());
        }
    }

    #[Test]
    public function aRefusalNeverRepeatsWhatTheProjectWrote(): void
    {
        try {
            AssurancePlan::resolve(["\e[31mkey" => true, 'profiles' => []]);
            $this->fail('The settings were accepted.');
        } catch (InvalidAssurancePlanException $refusal) {
            $this->assertSame('unknown entry.', $refusal->getMessage());
            $this->assertSame('assurance: unknown entry.', $refusal->diagnostic());
        }
    }
}
