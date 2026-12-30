<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Mcp;

use KaririCode\Devkit\Core\AssuranceProfile;

/**
 * Writes a tool as the entry of the tool list an agent chooses from.
 *
 * @internal
 */
final readonly class ToolRecord
{
    /** @return array<string, mixed> */
    public static function fields(Tool $tool): array
    {
        return [
            'name' => $tool->name,
            'title' => $tool->title,
            'description' => $tool->description,
            'inputSchema' => self::inputSchema($tool->arguments),
            'outputSchema' => CallRecord::schema(),
            'annotations' => [
                'title' => $tool->title,
                'readOnlyHint' => $tool->effect->isReadOnly(),
                'destructiveHint' => false,
                'idempotentHint' => true,
                'openWorldHint' => $tool->effect->isOnline(),
            ],
        ];
    }

    /**
     * @param list<ToolArgument> $arguments
     * @return array<string, mixed>
     */
    private static function inputSchema(array $arguments): array
    {
        $properties = [];

        foreach ($arguments as $argument) {
            $properties[$argument->value] = self::argument($argument);
        }

        return ['type' => 'object', 'properties' => (object) $properties, 'additionalProperties' => false];
    }

    /** @return array<string, mixed> */
    private static function argument(ToolArgument $argument): array
    {
        return ['type' => 'string', ...match ($argument) {
            ToolArgument::Filter => ['minLength' => 1, 'maxLength' => ToolArgument::MAX_FILTER_LENGTH, 'description' => 'Run only the tests whose name matches this PHPUnit filter'],
            ToolArgument::Suite => ['pattern' => '^' . ToolArgument::SUITE_NAME . '$', 'description' => 'Run only this PHPUnit test suite'],
            ToolArgument::Profile => ['enum' => array_map(static fn(AssuranceProfile $profile): string => $profile->value, AssuranceProfile::cases()), 'description' => 'The assurance profile; the project default when absent'],
        }];
    }
}
