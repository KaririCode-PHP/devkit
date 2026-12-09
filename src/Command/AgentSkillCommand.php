<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use KaririCode\Devkit\Core\Devkit;
use Override;
use RuntimeException;

use const STDOUT;

/**
 * Prints the Agent Skill that teaches an AI agent to use kcode. Devkit never writes it into a project:
 * the person or the agent redirects it to the skills directory of their tool.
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
    public function execute(Devkit $devkit, array $arguments): int
    {
        if ($this->hasFlag($arguments, '--help', '-h')) {
            $this->line('Usage: kcode agent:skill > <skills directory>/kcode/SKILL.md');
            $this->line('Prints the skill on standard output; kcode writes no file.');

            return 0;
        }

        if ([] !== $arguments) {
            $this->error('agent:skill takes no argument; see kcode agent:skill --help.');

            return 2;
        }

        $skill = file_get_contents(self::SKILL);
        if (false === $skill) {
            throw new RuntimeException('The bundled agent skill cannot be read.');
        }

        fwrite(STDOUT, $skill);

        return 0;
    }
}
