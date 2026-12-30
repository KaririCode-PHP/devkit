<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * Encodes an example verification as the document of `docs:examples:verify` (schema 1.0).
 *
 * @internal
 */
final class ExampleVerificationRecord
{
    /** @return array<string, mixed> */
    public static function fields(ExampleVerification $verification): array
    {
        return [
            'schemaVersion' => KnowledgeSection::Examples->version(),
            'parsed' => $verification->count(ExampleSyntax::Parsed),
            'invalid' => $verification->count(ExampleSyntax::Invalid),
            'fragments' => $verification->count(ExampleSyntax::Fragment),
            'requireComplete' => $verification->requireComplete,
            'examples' => array_map(ExampleRecord::fields(...), $verification->examples),
            'issues' => $verification->issues,
        ];
    }
}
