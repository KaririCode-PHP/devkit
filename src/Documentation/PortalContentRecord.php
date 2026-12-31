<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * Encodes the pages of a portal as the document of `docs:portal:content` (schema 1.0). Every content names its
 * format first.
 *
 * @internal
 */
final class PortalContentRecord
{
    /** @return array<string, mixed> */
    public static function fields(PortalContent $content): array
    {
        return [
            'schemaVersion' => '1.0',
            'catalog' => PortalCatalogRecord::fields($content->catalog),
            'pages' => array_map(self::page(...), $content->pages),
            'assets' => array_map(self::asset(...), $content->assets),
            'passed' => $content->passed,
            'issues' => $content->issues,
        ];
    }

    /** @return array<string, mixed> */
    private static function page(HydratedPage $page): array
    {
        $content = $page->content;

        return [
            'route' => PortalRouteRecord::fields($page->route),
            'content' => match (true) {
                $content instanceof ApiReference => self::reference($content),
                $content instanceof EvidenceIndex => ['format' => PageFormat::EvidenceIndex->value, 'sources' => array_map(self::evidence(...), $content->sources)],
                $content instanceof MarkdownText => ['format' => PageFormat::Markdown->value, 'text' => $content->text],
                $content instanceof SectionReport => ['format' => $content->section->value, 'report' => $content->report],
                default => ['format' => PageFormat::Navigation->value],
            },
        ];
    }

    /** @return array<string, mixed> */
    private static function reference(ApiReference $reference): array
    {
        return [
            'format' => PageFormat::ApiReference->value,
            'name' => $reference->name,
            'kind' => $reference->kind,
            'phpDoc' => $reference->phpDoc,
            'relationships' => $reference->relationships,
            'methods' => array_map(self::member(...), $reference->methods),
            'members' => array_map(self::member(...), $reference->members),
        ];
    }

    /** @return array<string, mixed> */
    private static function member(ApiMember $member): array
    {
        return [
            'name' => $member->name,
            'kind' => $member->kind,
            'line' => $member->line,
            'status' => $member->status->value,
            'signature' => $member->signature,
            'phpDoc' => $member->phpDoc,
        ];
    }

    /** @return array<string, string> */
    private static function evidence(Source $source): array
    {
        return ['path' => $source->path, 'sha256' => $source->sha256->digits];
    }

    /** @return array<string, string> */
    private static function asset(PortalAsset $asset): array
    {
        return [
            'path' => $asset->source->path,
            'sha256' => $asset->source->sha256->digits,
            'extension' => $asset->format->value,
            'base64' => base64_encode($asset->bytes),
        ];
    }
}
