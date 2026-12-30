<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Documentation\NamespaceContext;
use KaririCode\Devkit\Documentation\Punctuation;
use KaririCode\Devkit\Documentation\Relationships;
use KaririCode\Devkit\Documentation\TraitUse;
use KaririCode\Devkit\Exception\InvalidDocumentationLexicalStructureException;
use PhpToken;

/**
 * Gives the names of types in a PHP source their full form, by the namespace and the imports in force where they are
 * written. Imports of functions and constants are left out.
 *
 * @internal
 */
final readonly class DocumentationNamespaceResolver
{
    /** What starts a name that is relative to the namespace it is written in. */
    private const string RELATIVE = 'namespace\\';

    /** @param list<PhpToken> $tokens */
    public function __construct(private array $tokens) {}

    /** @return array<int, NamespaceContext> The context of each declaration, by the index of its keyword */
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
                $end = $this->declarationEnd($i);
                $namespace = $this->namespaceName($i, $end);
                $namespaceDepth = $this->tokens[$end]->is(Punctuation::OPENING_BRACE) ? 1 : 0;
                $depth = $namespaceDepth;
                $imports = [];
                $i = $end;

                continue;
            }
            if ($depth === $namespaceDepth && $this->startsImport($i)) {
                $end = $this->importEnd($i);
                $imports = array_replace($imports, $this->imports($i, $end));
                $i = $end;

                continue;
            }
            if ($token->is([T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM])) {
                $contexts[$i] = new NamespaceContext($namespace, $imports);
            }
            $depth += Punctuation::braceDepthChange($token);
            if (1 === $namespaceDepth && 0 === $depth) {
                $namespace = '';
                $imports = [];
                $namespaceDepth = 0;
            }
        }

        return $contexts;
    }

    public function resolve(string $name, NamespaceContext $context): string
    {
        if (str_starts_with($name, '\\')) {
            return ltrim($name, '\\');
        }
        if (str_starts_with(strtolower($name), self::RELATIVE)) {
            return $this->qualify(substr($name, \strlen(self::RELATIVE)), $context->namespace);
        }

        $parts = explode('\\', $name, 2);
        $alias = $context->imports[strtolower($parts[0])] ?? null;
        if (null !== $alias) {
            return isset($parts[1]) ? $alias . '\\' . $parts[1] : $alias;
        }

        return $this->qualify($name, $context->namespace);
    }

    /** The same relationships with every declaration they name under its full name. */
    public function relationships(Relationships $relationships, NamespaceContext $context): Relationships
    {
        $resolve = fn(string $name): string => $this->resolve($name, $context);

        return new Relationships(
            extends: array_map($resolve, $relationships->extends),
            implements: array_map($resolve, $relationships->implements),
            traitUses: array_map(static fn(TraitUse $use): TraitUse => new TraitUse(array_map($resolve, $use->names), $use->line, $use->adaptations), $relationships->traitUses),
            backingType: $relationships->backingType,
        );
    }

    private function qualify(string $name, string $namespace): string
    {
        return '' === $namespace ? $name : $namespace . '\\' . $name;
    }

    /** The token that ends the declaration of a namespace: a brace when it has a block. */
    private function declarationEnd(int $index): int
    {
        return $this->next($index, [Punctuation::SEMICOLON, Punctuation::OPENING_BRACE]) ?? throw InvalidDocumentationLexicalStructureException::unclosedNamespaceDeclaration();
    }

    private function importEnd(int $index): int
    {
        return $this->next($index, [Punctuation::SEMICOLON]) ?? throw InvalidDocumentationLexicalStructureException::unclosedNamespaceImport();
    }

    /**
     * The first token after the given one that is of one of the kinds; null when there is none.
     *
     * @param list<int> $kinds
     */
    private function next(int $index, array $kinds): ?int
    {
        for ($i = $index + 1, $count = \count($this->tokens); $i < $count; ++$i) {
            if ($this->tokens[$i]->is($kinds)) {
                return $i;
            }
        }

        return null;
    }

    /** The name in the declaration of a namespace; empty in one of the global namespace. */
    private function namespaceName(int $index, int $end): string
    {
        $name = '';
        for ($i = $index + 1; $i < $end; ++$i) {
            if ($this->tokens[$i]->is([T_STRING, T_NAME_QUALIFIED])) {
                $name = $this->tokens[$i]->text;
            }
        }

        return $name;
    }

    /** Whether a use statement starts at the token: an import, not the variables of a closure. */
    private function startsImport(int $index): bool
    {
        return $this->tokens[$index]->is(T_USE) && ! ($this->tokens[$index + 1] ?? null)?->is(Punctuation::OPENING_PARENTHESIS);
    }

    /** @return array<string, string> The names that a statement imports, by lower-case alias */
    private function imports(int $index, int $end): array
    {
        $aliases = [];
        $prefix = '';
        $kind = '';
        $entry = [];
        for ($i = $index + 1; $i <= $end; ++$i) {
            $token = $this->tokens[$i];
            if ($token->is(T_DOC_COMMENT)) {
                continue;
            }
            if ($token->is(Punctuation::OPENING_BRACE)) {
                $prefix = implode('', $entry);
                $entry = [];

                continue;
            }
            if ($token->is([Punctuation::COMMA, Punctuation::SEMICOLON, Punctuation::CLOSING_BRACE])) {
                $this->addImport($aliases, $prefix, $kind, $entry);
                $entry = [];
                if ($token->is(Punctuation::CLOSING_BRACE)) {
                    $prefix = '';
                }

                continue;
            }
            if ($this->importsFunctionsOrConstants($token, $entry, $prefix)) {
                $kind = strtolower($token->text);

                continue;
            }
            $entry[] = $this->entryText($token);
        }

        return $aliases;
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
}
