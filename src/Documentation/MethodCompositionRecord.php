<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * Encodes the methods one declaration has as `docs:extract` lists them.
 *
 * @internal
 */
final class MethodCompositionRecord
{
    /** @return array<string, mixed> */
    public static function fields(MethodComposition $composition): array
    {
        return [
            'name' => $composition->name,
            'methods' => array_map(self::method(...), array_values($composition->methods)),
            'issues' => array_map(self::issue(...), $composition->issues),
            'complete' => [] === $composition->issues,
        ];
    }

    /** @return array<string, mixed> */
    private static function method(ComposedMethod $method): array
    {
        return [
            'name' => $method->name,
            'declaredName' => $method->method->name,
            'owner' => $method->owner->name,
            'path' => $method->owner->source->path,
            'sha256' => $method->owner->source->sha256->digits,
            'line' => $method->method->line,
            'visibility' => $method->visibility->value,
            'abstract' => $method->isAbstract(),
            'final' => $method->final,
            'static' => $method->isStatic(),
            'origin' => $method->origin->value,
        ];
    }

    /** @return array<string, string> */
    private static function issue(CompositionIssue $issue): array
    {
        return ['owner' => $issue->owner, 'target' => $issue->target, 'reason' => $issue->reason->value];
    }
}
