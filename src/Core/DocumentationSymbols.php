<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use PhpToken;
use RuntimeException;

/** Named PHP declaration inventory; does not load application code. */
final readonly class DocumentationSymbols
{
    public function __construct(private DocumentationInventory $inventory = new DocumentationInventory())
    {
    }

    /** @return array{schemaVersion: string, symbols: list<array{name: string, kind: string, path: string, line: int, sha256: string}>} */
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

        return ['schemaVersion' => '1.0', 'symbols' => $symbols];
    }

    /**
     * @param array{path: string, role: string, sha256: string} $source
     * @return list<array{name: string, kind: string, path: string, line: int, sha256: string}>
     */
    private function declarations(string $bytes, array $source): array
    {
        $tokens = array_values(array_filter(PhpToken::tokenize($bytes, TOKEN_PARSE), static fn (PhpToken $token): bool => ! $token->isIgnorable()));
        $namespace = '';
        $symbols = [];
        foreach ($tokens as $index => $token) {
            if ($token->is(T_NAMESPACE)) {
                $namespace = $this->namespaceName($tokens[$index + 1] ?? null);
            }

            $kind = match ($token->id) {
                T_CLASS => 'class',
                T_INTERFACE => 'interface',
                T_TRAIT => 'trait',
                T_ENUM => 'enum',
                default => null,
            };
            $next = $tokens[$index + 1] ?? null;
            if (null === $kind || null === $next || ! $next->is(T_STRING)) {
                continue;
            }

            $symbols[] = [
                'name' => '' === $namespace ? $next->text : $namespace . '\\' . $next->text,
                'kind' => $kind,
                'path' => $source['path'],
                'line' => $token->line,
                'sha256' => $source['sha256'],
            ];
        }

        return $symbols;
    }

    private function namespaceName(?PhpToken $token): string
    {
        return null !== $token && $token->is([T_STRING, T_NAME_QUALIFIED]) ? $token->text : '';
    }
}
