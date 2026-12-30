<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Documentation\Declarations;
use KaririCode\Devkit\Documentation\NamespaceContext;
use KaririCode\Devkit\Documentation\Source;
use KaririCode\Devkit\Documentation\SourceRole;
use KaririCode\Devkit\Documentation\Symbol;
use KaririCode\Devkit\Documentation\SymbolKind;
use KaririCode\Devkit\Exception\UnreadableDocumentationSourceException;
use PhpToken;

/**
 * Reads every class, interface, trait and enum that the PHP files of src/ declare by name, and works out what each of
 * them reaches, has and shows. The files are parsed and never loaded, so no code of the project runs.
 *
 * @internal
 */
final readonly class DocumentationSymbols
{
    public function __construct(private DocumentationInventory $inventory = new DocumentationInventory()) {}

    public function extract(string $root): Declarations
    {
        $symbols = [];
        foreach ($this->inventory->discover($root)->sources as $source) {
            if (SourceRole::Implementation !== $source->role) {
                continue;
            }

            $bytes = @file_get_contents($root . '/' . $source->path);
            if (false === $bytes || ! $source->matches($bytes)) {
                throw UnreadableDocumentationSourceException::phpUnreadable($source->path);
            }

            array_push($symbols, ...$this->declarations($bytes, $source));
        }

        return new Declarations(
            symbols: $symbols,
            hierarchies: new DocumentationHierarchy()->build($symbols),
            methodCompositions: new DocumentationMethodComposition()->build($symbols),
            memberCompositions: new DocumentationMemberComposition()->build($symbols),
            apiSurfaces: new DocumentationApiSurface()->build($symbols),
        );
    }

    /** @return list<Symbol> */
    private function declarations(string $bytes, Source $source): array
    {
        $tokens = $this->tokens($bytes);
        $details = new DocumentationDeclarationDetails($tokens, $bytes);
        $members = new DocumentationMembers($tokens, $bytes);
        $relationships = new DocumentationRelationships($tokens, $bytes);
        $resolver = new DocumentationNamespaceResolver($tokens);
        $contexts = $resolver->contexts();
        $symbols = [];
        foreach ($tokens as $index => $token) {
            $kind = $this->kind($token);
            $nextIndex = $this->afterPhpDoc($tokens, $index + 1);
            $next = $tokens[$nextIndex] ?? null;
            if (! $kind instanceof SymbolKind || null === $next || ! $next->is(T_STRING)) {
                continue;
            }

            $context = $contexts[$index] ?? new NamespaceContext();
            $name = '' === $context->namespace ? $next->text : $context->namespace . '\\' . $next->text;
            $declaredRelationships = $relationships->extract($nextIndex);
            $resolved = $resolver->relationships($declaredRelationships, $context);
            $declaredMethods = $details->methods($nextIndex);
            $declaredMembers = $members->extract($nextIndex);
            $types = new DocumentationTypeResolver($resolver, $context, $name, $kind, $resolved->extends[0] ?? null);
            $symbols[] = new Symbol(
                name: $name,
                kind: $kind,
                source: $source,
                line: $token->line,
                prefix: $details->prefix($index),
                methods: $declaredMethods,
                members: $declaredMembers,
                relationships: $declaredRelationships,
                resolved: $resolved,
                context: $context,
                types: $types->collect($declaredMethods, $declaredMembers),
            );
        }

        return $symbols;
    }

    /**
     * The tokens of a PHP source without whitespace and comments; PHPDoc stays.
     *
     * @return list<PhpToken>
     */
    private function tokens(string $bytes): array
    {
        return array_values(array_filter(PhpToken::tokenize($bytes, TOKEN_PARSE), static fn(PhpToken $token): bool => ! $token->isIgnorable() || $token->is(T_DOC_COMMENT)));
    }

    /** The kind of declaration that a keyword starts, if it starts one. */
    private function kind(PhpToken $token): ?SymbolKind
    {
        return match ($token->id) {
            T_CLASS => SymbolKind::Class_,
            T_INTERFACE => SymbolKind::Interface,
            T_TRAIT => SymbolKind::Trait,
            T_ENUM => SymbolKind::Enum,
            default => null,
        };
    }

    /**
     * The index of the first token from the given one on that is not PHPDoc.
     *
     * @param list<PhpToken> $tokens
     */
    private function afterPhpDoc(array $tokens, int $index): int
    {
        while (isset($tokens[$index]) && $tokens[$index]->is(T_DOC_COMMENT)) {
            ++$index;
        }

        return $index;
    }
}
