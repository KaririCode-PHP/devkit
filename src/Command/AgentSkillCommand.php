<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Core\TerminalOutput;
use KaririCode\Devkit\Exception\BundledAgentSkillException;
use Override;

use const STDOUT;

/**
 * Prints the Agent Skill that teaches an AI agent to use kcode. Devkit never writes it into a project:
 * the person or the agent redirects it to the skills directory of their tool.
 *
 * @internal
 */
final class AgentSkillCommand extends AbstractCommand
{
    /** The skill bundled with the launcher, in the format of the Agent Skills standard. */
    public const string SKILL = __DIR__ . '/../../resources/agents/kcode/SKILL.md';

    #[Override]
    public function name(): string
    {
        return 'agent:skill';
    }

    #[Override]
    public function description(): string
    {
        return 'Print the Agent Skill (SKILL.md) that teaches an AI agent to use kcode';
    }

    #[Override]
    public function help(): void
    {
        $this->line('Usage: kcode agent:skill > <skills directory>/kcode/SKILL.md');
        $this->line('Prints the skill on standard output; kcode writes no file.');
    }

    #[Override]
    public function execute(Devkit $devkit, array $arguments): int
    {
        if ([] !== $arguments) {
            $this->error('agent:skill takes no argument; see kcode agent:skill --help.');

            return 2;
        }

        $skill = @file_get_contents(self::SKILL);
        if (false === $skill) {
            throw BundledAgentSkillException::missingOrUnreadable();
        }

        TerminalOutput::send(STDOUT, $skill);

        return 0;
    }
}
