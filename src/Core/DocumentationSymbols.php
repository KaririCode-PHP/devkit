<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use PhpToken;
use RuntimeException;

/**
 * Named PHP declaration inventory; does not load application code.
 *
 * @phpstan-import-type Method from DocumentationDeclarationDetails
 * @phpstan-import-type Member from DocumentationMembers
 * @phpstan-import-type Relationships from DocumentationRelationships
 * @phpstan-import-type Resolved from DocumentationNamespaceResolver
 * @phpstan-type Symbol array{name: string, kind: string, path: string, line: int, sha256: string, modifiers: list<string>, attributes: list<string>, phpDoc: ?string, internal: bool, methods: list<Method>, members: list<Member>, relationships: Relationships, resolvedRelationships: Resolved}
 */
final readonly class DocumentationSymbols
{
    public function __construct(private DocumentationInventory $inventory = new DocumentationInventory())
    {
    }

    /** @return array{schemaVersion: string, symbols: list<Symbol>} */
    public function extract(string $root): array
    {
        $symbols = [];
        foreach ($this->inventory->discover($root)['sources'] as $source) {
            if ('implementation' !== $source['role']) {
                continue;
            }

            $bytes = file_get_contents($root . '/' . $source['path']);
            if (false === $bytes || hash('sha256', $bytes) !== $source['sha256']) {
                throw new RuntimeException('Cannot read stable PHP source: ' . $source['path']);
            }

            array_push($symbols, ...$this->declarations($bytes, $source));
        }

        return ['schemaVersion' => '1.5', 'symbols' => $symbols];
    }

    /**
     * @param array{path: string, role: string, sha256: string} $source
     * @return list<Symbol>
     */
    private function declarations(string $bytes, array $source): array
    {
        $tokens = array_values(array_filter(PhpToken::tokenize($bytes, TOKEN_PARSE), static fn (PhpToken $token): bool => ! $token->isIgnorable() || $token->is(T_DOC_COMMENT)));
        $details = new DocumentationDeclarationDetails($tokens, $bytes);
        $members = new DocumentationMembers($tokens, $bytes);
        $relationships = new DocumentationRelationships($tokens, $bytes);
        $resolver = new DocumentationNamespaceResolver($tokens);
        $contexts = $resolver->contexts();
        $symbols = [];
        foreach ($tokens as $index => $token) {
            $kind = match ($token->id) {
                T_CLASS => 'class',
                T_INTERFACE => 'interface',
                T_TRAIT => 'trait',
                T_ENUM => 'enum',
                default => null,
            };
            $nextIndex = $index + 1;
            while (isset($tokens[$nextIndex]) && $tokens[$nextIndex]->is(T_DOC_COMMENT)) {
                ++$nextIndex;
            }
            $next = $tokens[$nextIndex] ?? null;
            if (null === $kind || null === $next || ! $next->is(T_STRING)) {
                continue;
            }

            $context = $contexts[$index] ?? ['namespace' => '', 'imports' => []];
            $namespace = $context['namespace'];
            $declaredRelationships = $relationships->extract($nextIndex);
            $symbols[] = [
                'name' => '' === $namespace ? $next->text : $namespace . '\\' . $next->text,
                'kind' => $kind,
                'path' => $source['path'],
                'line' => $token->line,
                'sha256' => $source['sha256'],
                ...$details->metadata($index),
                'methods' => $details->methods($nextIndex),
                'members' => $members->extract($nextIndex),
                'relationships' => $declaredRelationships,
                'resolvedRelationships' => $resolver->relationships($declaredRelationships, $context),
            ];
        }

        return $symbols;
    }
}
