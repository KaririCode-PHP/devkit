<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Exception\UnreadableDocumentationSourceException;
use PhpToken;

/**
 * Named PHP declaration inventory; does not load application code.
 *
 * @internal
 *
 * @phpstan-import-type Method from DocumentationDeclarationDetails
 * @phpstan-import-type Member from DocumentationMembers
 * @phpstan-import-type Relationships from DocumentationRelationships
 * @phpstan-import-type Resolved from DocumentationNamespaceResolver
 * @phpstan-import-type Context from DocumentationNamespaceResolver
 * @phpstan-import-type Resolutions from DocumentationTypeResolver
 * @phpstan-import-type Hierarchy from DocumentationHierarchy
 * @phpstan-import-type Composition from DocumentationMethodComposition
 * @phpstan-import-type Report from DocumentationMemberComposition
 * @phpstan-import-type Surface from DocumentationApiSurface
 * @phpstan-import-type Tag from DocumentationPhpDoc
 * @phpstan-type Symbol array{name: string, kind: string, path: string, line: int, sha256: string, modifiers: list<string>, attributes: list<string>, phpDoc: ?string, internal: bool, methods: list<Method>, members: list<Member>, relationships: Relationships, resolvedRelationships: Resolved, typeResolutions: Resolutions, namespaceContext: Context, phpDocTags: array{type: list<Tag>, methods: list<list<Tag>>, members: list<list<Tag>>}}
 */
final readonly class DocumentationSymbols
{
    public function __construct(private DocumentationInventory $inventory = new DocumentationInventory()) {}

    /** @return array{schemaVersion: string, symbols: list<Symbol>, hierarchies: list<Hierarchy>, methodCompositions: list<Composition>, memberCompositions: list<Report>, apiSurfaces: list<Surface>} */
    public function extract(string $root): array
    {
        $symbols = [];
        foreach ($this->inventory->discover($root)['sources'] as $source) {
            if ('implementation' !== $source['role']) {
                continue;
            }

            $bytes = file_get_contents($root . '/' . $source['path']);
            if (false === $bytes || hash('sha256', $bytes) !== $source['sha256']) {
                throw UnreadableDocumentationSourceException::phpUnreadable($source['path']);
            }

            array_push($symbols, ...$this->declarations($bytes, $source));
        }

        $hierarchies = new DocumentationHierarchy()->build(array_map(static fn(array $symbol): array => [
            'name' => $symbol['name'],
            'kind' => $symbol['kind'],
            'resolvedRelationships' => $symbol['resolvedRelationships'],
        ], $symbols));

        $compositions = new DocumentationMethodComposition()->build(array_map(static fn(array $symbol): array => [
            'name' => $symbol['name'],
            'kind' => $symbol['kind'],
            'path' => $symbol['path'],
            'sha256' => $symbol['sha256'],
            'methods' => $symbol['methods'],
            'relationships' => $symbol['relationships'],
            'resolvedRelationships' => $symbol['resolvedRelationships'],
            'namespaceContext' => $symbol['namespaceContext'],
        ], $symbols));

        $memberCompositions = new DocumentationMemberComposition()->build(array_map(static fn(array $symbol): array => [
            'name' => $symbol['name'],
            'kind' => $symbol['kind'],
            'path' => $symbol['path'],
            'sha256' => $symbol['sha256'],
            'members' => $symbol['members'],
            'resolvedRelationships' => $symbol['resolvedRelationships'],
        ], $symbols));

        return [
            'schemaVersion' => '1.11',
            'symbols' => $symbols,
            'hierarchies' => $hierarchies,
            'methodCompositions' => $compositions,
            'memberCompositions' => $memberCompositions,
            'apiSurfaces' => new DocumentationApiSurface()->build($symbols),
        ];
    }

    /**
     * @param array{path: string, role: string, sha256: string} $source
     * @return list<Symbol>
     */
    private function declarations(string $bytes, array $source): array
    {
        $tokens = $this->tokens($bytes);
        $details = new DocumentationDeclarationDetails($tokens, $bytes);
        $members = new DocumentationMembers($tokens, $bytes);
        $relationships = new DocumentationRelationships($tokens, $bytes);
        $resolver = new DocumentationNamespaceResolver($tokens);
        $contexts = $resolver->contexts();
        $docs = new DocumentationPhpDoc();
        $symbols = [];
        foreach ($tokens as $index => $token) {
            $kind = $this->kind($token);
            $nextIndex = $this->afterPhpDoc($tokens, $index + 1);
            $next = $tokens[$nextIndex] ?? null;
            if (null === $kind || null === $next || ! $next->is(T_STRING)) {
                continue;
            }

            $context = $contexts[$index] ?? ['namespace' => '', 'imports' => []];
            $namespace = $context['namespace'];
            $declaredRelationships = $relationships->extract($nextIndex);
            $name = '' === $namespace ? $next->text : $namespace . '\\' . $next->text;
            $resolvedRelationships = $resolver->relationships($declaredRelationships, $context);
            $declaredMethods = $details->methods($nextIndex);
            $declaredMembers = $members->extract($nextIndex);
            $types = new DocumentationTypeResolver($resolver, $context, $name, $kind, $resolvedRelationships['extends'][0] ?? null);
            $metadata = $details->metadata($index);
            $symbols[] = [
                'name' => $name,
                'kind' => $kind,
                'path' => $source['path'],
                'line' => $token->line,
                'sha256' => $source['sha256'],
                ...$metadata,
                'methods' => $declaredMethods,
                'members' => $declaredMembers,
                'relationships' => $declaredRelationships,
                'resolvedRelationships' => $resolvedRelationships,
                'namespaceContext' => $context,
                'typeResolutions' => $types->collect($declaredMethods, $declaredMembers),
                'phpDocTags' => [
                    'type' => $docs->tags($metadata['phpDoc']),
                    'methods' => array_map(static fn(array $method): array => $docs->tags($method['phpDoc']), $declaredMethods),
                    'members' => array_map(static fn(array $member): array => $docs->tags($member['phpDoc']), $declaredMembers),
                ],
            ];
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
    private function kind(PhpToken $token): ?string
    {
        return match ($token->id) {
            T_CLASS => 'class',
            T_INTERFACE => 'interface',
            T_TRAIT => 'trait',
            T_ENUM => 'enum',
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
