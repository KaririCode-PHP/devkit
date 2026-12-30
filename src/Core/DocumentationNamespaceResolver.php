<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Exception\InvalidDocumentationLexicalStructureException;
use PhpToken;

/**
 * Resolve declared class-like names in their lexical namespace/import context.
 *
 * @internal
 *
 * @phpstan-type Context array{namespace: string, imports: array<string, string>}
 * @phpstan-import-type Relationships from DocumentationRelationships
 * @phpstan-type Resolved array{extends: list<string>, implements: list<string>, traitUses: list<list<string>>}
 */
final readonly class DocumentationNamespaceResolver
{
    /** @param list<PhpToken> $tokens */
    public function __construct(private array $tokens) {}

    /** @return array<int, Context> */
    public function contexts(): array
    {
        $namespace = '';
        $imports = [];
        $depth = 0;
        $namespaceDepth = 0;
        $contexts = [];
        for ($i = 0, $count = \count($this->tokens); $i < $count; ++$i) {
            $token = $this->tokens[$i];
            if ($token->is(T_NAMESPACE) && 0 === $depth) {
                [$namespace, $i, $namespaceDepth] = $this->namespaceDeclaration($i);
                $depth = $namespaceDepth;
                $imports = [];

                continue;
            }
            if ($depth === $namespaceDepth && $this->startsImport($i)) {
                [$aliases, $i] = $this->imports($i);
                $imports = array_replace($imports, $aliases);

                continue;
            }
            if ($token->is([T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM])) {
                $contexts[$i] = ['namespace' => $namespace, 'imports' => $imports];
            }
            $depth += $this->braceChange($token);
            if (1 === $namespaceDepth && 0 === $depth) {
                $namespace = '';
                $imports = [];
                $namespaceDepth = 0;
            }
        }

        return $contexts;
    }

    /** @param Context $context */
    public function resolve(string $name, array $context): string
    {
        if (str_starts_with($name, '\\')) {
            return ltrim($name, '\\');
        }
        if (str_starts_with(strtolower($name), 'namespace\\')) {
            return $this->qualify(substr($name, 10), $context['namespace']);
        }

        $parts = explode('\\', $name, 2);
        $alias = $context['imports'][strtolower($parts[0])] ?? null;
        if (null !== $alias) {
            return isset($parts[1]) ? $alias . '\\' . $parts[1] : $alias;
        }

        return $this->qualify($name, $context['namespace']);
    }

    /**
     * @param Relationships $relationships
     * @param Context $context
     * @return Resolved
     */
    public function relationships(array $relationships, array $context): array
    {
        $resolve = fn(string $name): string => $this->resolve($name, $context);

        return [
            'extends' => array_map($resolve, $relationships['extends']),
            'implements' => array_map($resolve, $relationships['implements']),
            'traitUses' => array_map(static fn(array $use): array => array_map($resolve, $use['names']), $relationships['traitUses']),
        ];
    }

    private function qualify(string $name, string $namespace): string
    {
        return '' === $namespace ? $name : $namespace . '\\' . $name;
    }

    /** @return array{string, int, int} */
    private function namespaceDeclaration(int $index): array
    {
        $name = '';
        for ($i = $index + 1, $count = \count($this->tokens); $i < $count; ++$i) {
            $token = $this->tokens[$i];
            if ($token->is([59, 123])) {
                return [$name, $i, $token->is(123) ? 1 : 0];
            }
            if ($token->is([T_STRING, T_NAME_QUALIFIED])) {
                $name = $token->text;
            }
        }

        throw InvalidDocumentationLexicalStructureException::unclosedNamespaceDeclaration();
    }

    /** Whether a use statement starts at the token: an import, not the variables of a closure. */
    private function startsImport(int $index): bool
    {
        return $this->tokens[$index]->is(T_USE) && ! ($this->tokens[$index + 1] ?? null)?->is(40);
    }

    /** @return array{array<string, string>, int} */
    private function imports(int $index): array
    {
        $aliases = [];
        $prefix = '';
        $kind = '';
        $entry = [];
        for ($i = $index + 1, $count = \count($this->tokens); $i < $count; ++$i) {
            $token = $this->tokens[$i];
            if ($token->is(T_DOC_COMMENT)) {
                continue;
            }
            if ($token->is(123)) {
                $prefix = implode('', $entry);
                $entry = [];

                continue;
            }
            if ($token->is([44, 59, 125])) {
                $this->addImport($aliases, $prefix, $kind, $entry);
                $entry = [];
                if ($token->is(125)) {
                    $prefix = '';
                }
                if ($token->is(59)) {
                    return [$aliases, $i];
                }

                continue;
            }
            if ($this->importsFunctionsOrConstants($token, $entry, $prefix)) {
                $kind = strtolower($token->text);

                continue;
            }
            $entry[] = $this->entryText($token);
        }

        throw InvalidDocumentationLexicalStructureException::unclosedNamespaceImport();
    }

    /**
     * Whether the token makes the whole statement import functions or constants: `use function` or
     * `use const`, before any name.
     *
     * @param list<string> $entry
     */
    private function importsFunctionsOrConstants(PhpToken $token, array $entry, string $prefix): bool
    {
        return [] === $entry && '' === $prefix && $token->is([T_FUNCTION, T_CONST]);
    }

    /**
     * The text a token adds to an import entry; a function or const keyword inside a group keeps a
     * space after it.
     */
    private function entryText(PhpToken $token): string
    {
        return match (true) {
            $token->is(T_AS) => ' as ',
            $token->is([T_FUNCTION, T_CONST]) => strtolower($token->text) . ' ',
            default => $token->text,
        };
    }

    /**
     * @param array<string, string> $aliases
     * @param list<string> $entry
     */
    private function addImport(array &$aliases, string $prefix, string $kind, array $entry): void
    {
        $text = implode('', $entry);
        if ('' === $text || '' !== $kind || str_starts_with($text, 'function ') || str_starts_with($text, 'const ')) {
            return;
        }
        $parts = explode(' as ', $text, 2);
        $name = ltrim($prefix . $parts[0], '\\');
        $segments = explode('\\', $name);
        $alias = $parts[1] ?? end($segments);
        $aliases[strtolower($alias)] = $name;
    }

    private function braceChange(PhpToken $token): int
    {
        return match (true) {
            $token->is([123, T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES]) => 1,
            $token->is(125) => -1,
            default => 0,
        };
    }
}
