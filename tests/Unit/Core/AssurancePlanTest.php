<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use KaririCode\Contract\Exception\Configuration;
use KaririCode\Devkit\Core\AssuranceControl;
use KaririCode\Devkit\Core\AssurancePlan;
use KaririCode\Devkit\Core\AssuranceProfile;
use KaririCode\Devkit\Core\AssuranceSettings;
use KaririCode\Devkit\Core\AssuranceSettingsReader;
use KaririCode\Devkit\Core\ControlChange;
use KaririCode\Devkit\Core\ControlOrigin;
use KaririCode\Devkit\Core\PlannedControl;
use KaririCode\Devkit\Core\ReportFile;
use KaririCode\Devkit\Exception\InvalidAssurancePlanException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(AssurancePlan::class)]
#[CoversClass(AssuranceProfile::class)]
#[CoversClass(AssuranceSettings::class)]
#[CoversClass(AssuranceSettingsReader::class)]
#[CoversClass(ControlChange::class)]
#[CoversClass(ControlOrigin::class)]
#[CoversClass(InvalidAssurancePlanException::class)]
#[CoversClass(PlannedControl::class)]
final class AssurancePlanTest extends TestCase
{
    private const array CONTROLS = ['style', 'static-analysis', 'tests', 'mutation', 'complexity', 'performance', 'architecture', 'documentation', 'dependencies', 'secrets', 'security-scan'];

    /**
     * @param array<array-key, mixed> $settings
     * @return array<string, PlannedControl> By the name of the control
     */
    private function controls(array $settings, ?AssuranceProfile $profile = null): array
    {
        $controls = [];
        foreach (AssurancePlan::resolve($settings, $profile)->controls as $planned) {
            $controls[$planned->control->value] = $planned;
        }

        return $controls;
    }

    /** @return list<string> */
    private function names(AssurancePlan $plan): array
    {
        return array_map(static fn(PlannedControl $planned): string => $planned->control->value, $plan->controls);
    }

    #[Test]
    public function theStandardProfileIsTheDefault(): void
    {
        $plan = AssurancePlan::resolve([]);

        $this->assertSame(AssuranceProfile::Standard, $plan->profile);
        $this->assertSame([], $plan->disabled);
        $this->assertEquals([
            new PlannedControl(AssuranceControl::Style, ['cs:fix', '--check'], required: true, origin: ControlOrigin::Profile),
            new PlannedControl(AssuranceControl::StaticAnalysis, ['analyse'], required: true, origin: ControlOrigin::Profile),
            new PlannedControl(AssuranceControl::Tests, ['test'], required: true, origin: ControlOrigin::Profile),
            new PlannedControl(AssuranceControl::Dependencies, ['security'], required: true, origin: ControlOrigin::Profile),
            new PlannedControl(AssuranceControl::SecurityScan, ['security:scan'], required: false, origin: ControlOrigin::Profile),
        ], $plan->controls);
    }

    #[Test]
    public function theFastProfileSelectsTheStyleCheckAndTheStaticAnalysis(): void
    {
        $plan = AssurancePlan::resolve([], AssuranceProfile::Fast);

        $this->assertSame(AssuranceProfile::Fast, $plan->profile);
        $this->assertSame([], $plan->disabled);
        $this->assertEquals([
            new PlannedControl(AssuranceControl::Style, ['cs:fix', '--check'], required: true, origin: ControlOrigin::Profile),
            new PlannedControl(AssuranceControl::StaticAnalysis, ['analyse'], required: true, origin: ControlOrigin::Profile),
        ], $plan->controls);
    }

    #[Test]
    public function theProjectNamesItsDefaultProfileAndTheCallerMayAskForTheOther(): void
    {
        $settings = ['profile' => 'fast'];

        $this->assertSame(AssuranceProfile::Fast, AssurancePlan::resolve($settings)->profile);
        $this->assertSame(AssuranceProfile::Standard, AssurancePlan::resolve($settings, AssuranceProfile::Standard)->profile);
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

        $fast = $this->controls($settings, AssuranceProfile::Fast);
        $this->assertSame(['style', 'static-analysis', 'tests'], array_keys($fast));
        $this->assertEquals(new PlannedControl(AssuranceControl::Tests, ['test', '--suite=Unit'], required: true, origin: ControlOrigin::Project), $fast['tests']);
        $this->assertSame(ControlOrigin::Profile, $fast['style']->origin);

        $plan = AssurancePlan::resolve($settings, AssuranceProfile::Standard);
        $standard = $this->controls($settings, AssuranceProfile::Standard);
        $this->assertSame([AssuranceControl::Dependencies], $plan->disabled);
        $this->assertSame(['style', 'static-analysis', 'tests', 'mutation', 'architecture', 'security-scan'], array_keys($standard));
        $this->assertEquals(new PlannedControl(AssuranceControl::SecurityScan, ['security:scan'], required: true, origin: ControlOrigin::Project), $standard['security-scan']);
        $this->assertEquals(new PlannedControl(AssuranceControl::Mutation, ['run', 'infection', '--min-msi=80', '--threads=max'], required: false, origin: ControlOrigin::Project), $standard['mutation']);
        // A control the project adds is required unless the project says otherwise.
        $this->assertEquals(new PlannedControl(AssuranceControl::Architecture, ['docs:architecture'], required: true, origin: ControlOrigin::Project), $standard['architecture']);
        // Naming a control of the profile without a change keeps what the profile says, and shows who named it.
        $this->assertEquals(new PlannedControl(AssuranceControl::Style, ['cs:fix', '--check'], required: true, origin: ControlOrigin::Project), $standard['style']);
        $this->assertSame(ControlOrigin::Profile, $standard['tests']->origin);
    }

    #[Test]
    public function theOrderOfARunDoesNotDependOnTheOrderOfTheConfiguration(): void
    {
        $entries = array_fill_keys(self::CONTROLS, true);
        $forward = AssurancePlan::resolve(['profiles' => ['fast' => $entries]], AssuranceProfile::Fast);
        $backward = AssurancePlan::resolve(['profiles' => ['fast' => array_reverse($entries, true)]], AssuranceProfile::Fast);

        $this->assertSame(self::CONTROLS, $this->names($forward));
        $this->assertEquals($forward->controls, $backward->controls);
        $this->assertEquals($forward, AssurancePlan::resolve(['profiles' => ['fast' => $entries]], AssuranceProfile::Fast));
    }

    #[Test]
    public function removingAControlTheProfileDoesNotSelectChangesNothing(): void
    {
        $plan = AssurancePlan::resolve(['profiles' => ['fast' => ['mutation' => false, 'tests' => false]]], AssuranceProfile::Fast);

        $this->assertSame([], $plan->disabled);
        $this->assertSame(['style', 'static-analysis'], $this->names($plan));
    }

    #[Test]
    public function noControlStartsAnActiveScanOrAnImageScan(): void
    {
        foreach (AssuranceProfile::cases() as $profile) {
            $plan = AssurancePlan::resolve(['profiles' => [$profile->value => array_fill_keys(self::CONTROLS, true)]], $profile);
            $commands = array_map(static fn(PlannedControl $planned): string => $planned->command[0], $plan->controls);

            $this->assertCount(\count(self::CONTROLS), $commands);
            $this->assertSame([], array_intersect($commands, ['security:dast', 'security:image', 'security:release']));
        }
    }

    #[Test]
    public function theSummarySchemaKnowsEveryControlCategoryAndReport(): void
    {
        $schema = json_decode((string) file_get_contents(\dirname(__DIR__, 3) . '/docs/schema/assurance-summary-1.0.schema.json'), true, 64, JSON_THROW_ON_ERROR);
        $categories = array_values(array_unique(array_map(static fn(AssuranceControl $control): string => $control->category(), AssuranceControl::cases())));
        $reports = array_column(ReportFile::cases(), 'value');

        $this->assertEqualsCanonicalizing(self::CONTROLS, $schema['$defs']['id']['enum']);
        $this->assertEqualsCanonicalizing($categories, $schema['$defs']['control']['properties']['category']['enum']);
        $this->assertEqualsCanonicalizing($reports, $schema['$defs']['result']['properties']['evidence']['items']['properties']['file']['enum']);

        // A project may select every control, and each may give a reason against the run.
        $limits = [$schema['properties']['policy']['properties']['controls'], $schema['properties']['policy']['properties']['disabled'], $schema['properties']['results'], $schema['properties']['decision']['properties']['reasons']];
        $this->assertSame(array_fill(0, \count($limits), \count(self::CONTROLS)), array_column($limits, 'maxItems'));
    }

    /** @return iterable<string, array{array<array-key, mixed>, AssuranceProfile|null, string}> */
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
        yield 'explicit null unselected profile' => [['profiles' => ['fast' => null]], AssuranceProfile::Standard, 'assurance.profiles.fast: expected an array of controls'];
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
        yield 'a mistake in the profile that is not selected' => [['profiles' => ['fast' => ['unknown' => true]]], AssuranceProfile::Standard, 'assurance.profiles.fast: unknown entry'];
    }

    /** @param array<array-key, mixed> $settings */
    #[Test]
    #[DataProvider('refusedSettings')]
    public function settingsThatAreNotUnderstoodAreRefusedWithTheirPlace(array $settings, ?AssuranceProfile $profile, string $message): void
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
