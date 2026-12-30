<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Mcp;

/**
 * Writes the result of a call: how its command ended, or why the command did not run.
 *
 * @internal
 */
final readonly class CallRecord
{
    /**
     * The outcome, as the document its schema describes and as the text of that document.
     *
     * @return array<string, mixed>
     */
    public static function fields(CallOutcome $outcome): array
    {
        $document = [
            'exit_code' => $outcome->exitCode,
            'passed' => $outcome->passed,
            'output' => $outcome->output,
            'truncated' => $outcome->isTruncated,
            ...(null === $outcome->report ? [] : ['report' => $outcome->report]),
        ];

        return ['content' => self::text(json_encode($document, ResponseRecord::ENCODING)), 'structuredContent' => $document, 'isError' => false];
    }

    /**
     * The result of a call whose command did not run.
     *
     * @return array<string, mixed>
     */
    public static function refused(string $problem): array
    {
        return ['content' => self::text($problem), 'isError' => true];
    }

    /**
     * The JSON Schema of the document an outcome becomes.
     *
     * @return array<string, mixed>
     */
    public static function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'exit_code' => ['type' => 'integer', 'description' => 'The exit code of the kcode command'],
                'passed' => ['type' => 'boolean', 'description' => 'Whether the exit code is 0'],
                'output' => ['type' => 'string', 'description' => 'The text the command printed, without terminal colour codes; for a JSON command, its standard error only'],
                'truncated' => ['type' => 'boolean', 'description' => 'Whether the beginning of the output was left out to respect the size limit'],
                'report' => ['description' => 'The JSON document the command printed, when it prints one'],
            ],
            'required' => ['exit_code', 'passed', 'output', 'truncated'],
        ];
    }

    /** @return list<array<string, string>> */
    private static function text(string $text): array
    {
        return [['type' => 'text', 'text' => $text]];
    }
}
