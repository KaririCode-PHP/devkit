<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Documentation\ApiItem;
use KaririCode\Devkit\Documentation\ApiStatus;
use KaririCode\Devkit\Documentation\ApiSurface;
use KaririCode\Devkit\Documentation\MemberKind;
use KaririCode\Devkit\Documentation\PhpDoc;
use KaririCode\Devkit\Documentation\Symbol;
use KaririCode\Devkit\Documentation\Visibility;

/**
 * Classify direct API candidates and measure PHPDoc presence.
 *
 * @internal
 */
final class DocumentationApiSurface
{
    /**
     * @param list<Symbol> $symbols
     * @return list<ApiSurface>
     */
    public function build(array $symbols): array
    {
        $surfaces = [];
        foreach ($symbols as $symbol) {
            $internal = $symbol->prefix->isInternal();
            $items = [$this->item(new DocumentationApiDeclaration($symbol->kind, $symbol->name, $symbol->line, $symbol->prefix), $internal)];
            foreach ($symbol->methods as $method) {
                $items[] = $this->item(new DocumentationApiDeclaration(MemberKind::Method, $method->name, $method->line, $method->prefix), $internal);
            }
            foreach ($symbol->members as $member) {
                $items[] = $this->item(new DocumentationApiDeclaration($member->kind, $member->name, $member->line, $member->prefix), $internal);
            }
            $surfaces[] = new ApiSurface($symbol->name, $items);
        }

        return $surfaces;
    }

    /** Every member of an internal type is internal too. */
    private function item(DocumentationApiDeclaration $declaration, bool $internalType): ApiItem
    {
        $prefix = $declaration->prefix;
        $status = match (true) {
            $internalType || $prefix->isInternal() => ApiStatus::Internal,
            Visibility::Public !== $prefix->visibility() => ApiStatus::NonPublic,
            $prefix->phpDoc->api ?? false => ApiStatus::ExplicitApi,
            default => ApiStatus::Candidate,
        };

        return new ApiItem($declaration->kind, $declaration->name, $declaration->line, $status, $prefix->phpDoc instanceof PhpDoc);
    }
}
