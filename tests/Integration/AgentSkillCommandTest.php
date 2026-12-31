<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Integration;

use const JSON_THROW_ON_ERROR;

use KaririCode\Devkit\Command\AgentSkillCommand;
use KaririCode\Devkit\Exception\BundledAgentSkillException;
use KaririCode\Devkit\Tests\Integration\Support\KcodeTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

/**
 * `kcode agent:skill` prints the bundled Agent Skill and writes nothing. The skill must name only
 * commands that the launcher lists, so an agent that follows it never meets an unknown command.
 */
#[CoversClass(AgentSkillCommand::class)]
#[CoversClass(BundledAgentSkillException::class)]
final class AgentSkillCommandTest extends KcodeTestCase
{
    #[Test]
    public function printsTheBundledSkillWithoutAProject(): void
    {
        $directory = \dirname($this->projectRoot);
        $before = scandir($directory);

        $result = $this->kcode(['agent:skill'], $directory);

        $this->assertSame(0, $result['exitCode'], $result['stderr']);
        $this->assertSame('', $result['stderr']);
        $this->assertSame((string) file_get_contents(AgentSkillCommand::SKILL), $result['stdout']);
        $this->assertSame($before, scandir($directory));
    }

    #[Test]
    public function followsTheFrontmatterOfTheAgentSkillsSpecification(): void
    {
        $skill = (string) file_get_contents(AgentSkillCommand::SKILL);

        $this->assertMatchesRegularExpression('/\A---\nname: ([a-z0-9-]{1,64})\ndescription: (.{1,1024})\n---\n/', $skill);
        $this->assertStringStartsWith("---\nname: kcode\n", $skill);
    }

    #[Test]
    public function namesOnlyCommandsTheLauncherLists(): void
    {
        $catalog = json_decode($this->kcode(['--help', '--json'], \dirname($this->projectRoot))['stdout'], true, 64, JSON_THROW_ON_ERROR);
        $this->assertIsArray($catalog);
        $this->assertIsArray($catalog['commands']);
        $listed = array_column($catalog['commands'], 'name');

        preg_match_all('/`kcode (?!-)([a-z][a-z0-9:-]*)/', (string) file_get_contents(AgentSkillCommand::SKILL), $matches);
        $named = array_values(array_unique($matches[1]));

        $this->assertNotEmpty($named);
        $this->assertSame([], array_values(array_diff($named, $listed)));
    }

    #[Test]
    public function distinguishesQualityAndSelectedAssuranceFromReleaseAdmission(): void
    {
        $result = $this->kcode(['agent:skill'], \dirname($this->projectRoot));

        $this->assertSame(0, $result['exitCode'], $result['stderr']);
        $this->assertStringContainsString('quality pipeline, not release admission', $result['stdout']);
        $this->assertStringContainsString('A skipped control is not a passed control.', $result['stdout']);
        $this->assertStringContainsString('only the selected profile controls', $result['stdout']);
        $this->assertStringNotContainsString('Does everything pass?', $result['stdout']);
    }

    #[Test]
    public function refusesArgumentsAndExplainsItsUse(): void
    {
        $refused = $this->kcode(['agent:skill', '--write=.claude'], \dirname($this->projectRoot));
        $this->assertSame(2, $refused['exitCode']);
        $this->assertSame('', $refused['stdout']);
        $this->assertStringContainsString('agent:skill takes no argument', $refused['stderr']);

        $help = $this->kcode(['agent:skill', '--help'], \dirname($this->projectRoot));
        $this->assertSame(0, $help['exitCode']);
        $this->assertStringStartsWith('Usage: kcode agent:skill > <skills directory>/kcode/SKILL.md', $help['stdout']);
    }

    #[Test]
    public function printsNothingWhenTheBundledSkillCannotBeRead(): void
    {
        $result = $this->kcode(['agent:skill'], \dirname($this->projectRoot), $this->withUnreadable(\dirname(__DIR__, 2) . '/resources'));

        $this->assertSame(2, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertSame('', $result['stdout']);
        $this->assertStringContainsString('The bundled agent skill cannot be read.', $result['stderr']);
    }
}
