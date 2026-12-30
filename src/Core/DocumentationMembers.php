<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Exception\InvalidDocumentationLexicalStructureException;
use PhpToken;

/**
 * Lexical inventory of directly declared non-method members.
 *
 * @internal
 *
 * @phpstan-import-type Hook from DocumentationPropertyHooks
 * @phpstan-type Member array{kind: string, name: string, line: int, type: ?string, modifiers: list<string>, attributes: list<string>, phpDoc: ?string, internal: bool, hasValue: bool, valueExpression: ?string, declaration: string, hooks: ?string, hookDetails: list<Hook>}
 */
final readonly class DocumentationMembers
{
    /** @param list<PhpToken> $tokens */
    public function __construct(private array $tokens, private string $bytes) {}

    /** @return list<Member> */
    public function extract(int $nameIndex): array
    {
        $opening = $this->opening($nameIndex);
        $start = $opening + 1;
        $depth = 0;
        $members = [];
        for ($i = $start, $count = \count($this->tokens); $i < $count; ++$i) {
            $token = $this->tokens[$i];
            if (0 === $depth && $token->is(125)) {
                break;
            }
            if (0 === $depth && $token->is([59, 123])) {
                $end = $token->is(123) ? $this->blockEnd($i) : $i;
                array_push($members, ...$this->declaration($start, $i, $end));
                $i = $end;
                $start = $end + 1;

                continue;
            }
            $depth += $this->depthChange($token);
        }

        return $members;
    }

    private function opening(int $index): int
    {
        for ($i = $index + 1, $count = \count($this->tokens); $i < $count; ++$i) {
            if ($this->tokens[$i]->is(123)) {
                return $i;
            }
        }

        throw InvalidDocumentationLexicalStructureException::missingTypeBody();
    }

    private function blockEnd(int $start): int
    {
        $depth = 1;
        for ($i = $start + 1, $count = \count($this->tokens); $i < $count; ++$i) {
            $depth += $this->depthChange($this->tokens[$i]);
            if (0 === $depth) {
                return $i;
            }
        }

        throw InvalidDocumentationLexicalStructureException::unclosedMemberBody();
    }

    private function depthChange(PhpToken $token): int
    {
        return match (true) {
            $token->is([40, 91, 123, T_ATTRIBUTE, T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES]) => 1,
            $token->is([41, 93, 125]) => -1,
            default => 0,
        };
    }

    /** @return list<Member> */
    private function declaration(int $start, int $delimiter, int $end): array
    {
        $segments = $this->segments($start, $delimiter);
        if ([] === $segments) {
            return [];
        }
        $first = $segments[0];
        $kind = $this->kind($first);
        if (null === $kind) {
            return [];
        }

        $members = [];
        $name = $this->nameIndex($first, $kind);
        $prefix = $this->prefix($first, $kind, $name);
        foreach ($segments as $segment) {
            $index = $this->nameIndex($segment, $kind);
            $token = $this->tokens[$index];
            $equals = $this->equals($segment);
            $last = $segment['end'];

            $hooks = 'property' === $kind && $end > $delimiter ? $this->slice($delimiter, $end) : null;
            $members[] = [
                'kind' => $kind,
                'name' => 'property' === $kind ? substr($token->text, 1) : $token->text,
                'line' => $token->line,
                ...$prefix,
                'hasValue' => null !== $equals,
                'valueExpression' => null !== $equals ? $this->slice($equals + 1, $last) : null,
                'declaration' => $this->slice($start, $end),
                'hooks' => $hooks,
                'hookDetails' => new DocumentationPropertyHooks()->extract($hooks),
            ];
        }

        return $members;
    }

    /** @return list<array{top: list<int>, end: int}> */
    private function segments(int $start, int $delimiter): array
    {
        $segments = [];
        $top = [];
        $depth = 0;
        for ($i = $start; $i < $delimiter; ++$i) {
            $token = $this->tokens[$i];
            if (0 === $depth && $token->is(44)) {
                $segments[] = ['top' => $top, 'end' => $i - 1];
                $top = [];

                continue;
            }
            if (0 === $depth) {
                $top[] = $i;
            }
            $depth += $this->depthChange($token);
        }
        if ([] !== $top) {
            $segments[] = ['top' => $top, 'end' => $delimiter - 1];
        }

        return $segments;
    }

    /** @param array{top: list<int>, end: int} $segment */
    private function kind(array $segment): ?string
    {
        foreach ($segment['top'] as $index) {
            $token = $this->tokens[$index];
            if ($token->is([T_FUNCTION, T_USE])) {
                return null;
            }
            if ($token->is(T_CONST)) {
                return 'constant';
            }
            if ($token->is(T_CASE)) {
                return 'enum-case';
            }
            if ($token->is(T_VARIABLE)) {
                return 'property';
            }
        }

        return null;
    }

    /** @param array{top: list<int>, end: int} $segment */
    private function nameIndex(array $segment, string $kind): int
    {
        if ('property' === $kind) {
            foreach ($segment['top'] as $index) {
                if ($this->tokens[$index]->is(T_VARIABLE)) {
                    return $index;
                }
            }
        } else {
            $candidate = null;
            foreach ($segment['top'] as $index) {
                if ($this->tokens[$index]->is(61)) {
                    break;
                }
                $candidate = $index;
            }
            if (null !== $candidate) {
                return $candidate;
            }
        }

        throw InvalidDocumentationLexicalStructureException::missingMemberName();
    }

    /** @param array{top: list<int>, end: int} $segment */
    private function equals(array $segment): ?int
    {
        foreach ($segment['top'] as $index) {
            if ($this->tokens[$index]->is(61)) {
                return $index;
            }
        }

        return null;
    }

    /**
     * @param array{top: list<int>, end: int} $segment
     * @return array{type: ?string, modifiers: list<string>, attributes: list<string>, phpDoc: ?string, internal: bool}
     */
    private function prefix(array $segment, string $kind, int $name): array
    {
        $modifiers = [];
        $attributes = [];
        $doc = null;
        $typeStart = null;
        foreach ($segment['top'] as $index) {
            if ($index >= $name) {
                break;
            }
            $token = $this->tokens[$index];
            if ($token->is(T_DOC_COMMENT)) {
                $doc = $token->text;
            } elseif ($token->is(T_ATTRIBUTE)) {
                $attributes[] = $this->slice($index, $this->blockEnd($index));
            } elseif ($token->is([T_PUBLIC, T_PROTECTED, T_PRIVATE, T_STATIC, T_FINAL, T_ABSTRACT, T_READONLY, T_VAR, T_PUBLIC_SET, T_PROTECTED_SET, T_PRIVATE_SET])) {
                $modifiers[] = strtolower($token->text);
            } elseif (! $token->is([T_CONST, T_CASE]) && null === $typeStart) {
                $typeStart = $index;
            }
        }

        return [
            'type' => $this->type($typeStart, $kind, $name),
            'modifiers' => $modifiers,
            'attributes' => $attributes,
            'phpDoc' => $doc,
            'internal' => null !== $doc && 1 === preg_match('~(?:^|\s|\*)@internal(?:\s|\*|$)~i', $doc),
        ];
    }

    /**
     * The declared type of a member: the tokens from the first one after its modifiers to its name.
     * An enum case has none.
     */
    private function type(?int $start, string $kind, int $name): ?string
    {
        return null !== $start && 'enum-case' !== $kind ? $this->slice($start, $name - 1) : null;
    }

    private function slice(int $start, int $end): string
    {
        $first = $this->tokens[$start];
        $last = $this->tokens[$end];

        return substr($this->bytes, $first->pos, $last->pos + \strlen($last->text) - $first->pos);
    }
}
