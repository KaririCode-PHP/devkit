<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Documentation\DeclarationPrefix;
use KaririCode\Devkit\Documentation\Member;
use KaririCode\Devkit\Documentation\MemberKind;
use KaririCode\Devkit\Documentation\Modifier;
use KaririCode\Devkit\Exception\InvalidDocumentationLexicalStructureException;
use PhpToken;

/**
 * Lexical inventory of directly declared non-method members.
 *
 * @internal
 */
final readonly class DocumentationMembers
{
    private const array MODIFIERS = [T_PUBLIC, T_PROTECTED, T_PRIVATE, T_STATIC, T_FINAL, T_ABSTRACT, T_READONLY, T_VAR, T_PUBLIC_SET, T_PROTECTED_SET, T_PRIVATE_SET];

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

    /**
     * The members that one statement declares, which share its prefix, its type and its hooks.
     *
     * @return list<Member>
     */
    private function declaration(int $start, int $delimiter, int $end): array
    {
        $segments = $this->segments($start, $delimiter);
        if ([] === $segments) {
            return [];
        }
        [$first] = $segments[0];
        $kind = $this->kind($first);
        if (! $kind instanceof MemberKind) {
            return [];
        }

        $name = $this->nameIndex($first, $kind);
        $prefix = $this->prefix($first, $name);
        $type = $this->type($first, $kind, $name);
        $declaration = $this->slice($start, $end);
        $hookBlock = MemberKind::Property === $kind && $end > $delimiter ? $this->slice($delimiter, $end) : null;
        $hooks = new DocumentationPropertyHooks()->extract($hookBlock);
        $members = [];
        foreach ($segments as [$top, $last]) {
            $token = $this->tokens[$this->nameIndex($top, $kind)];
            $equals = $this->equals($top);
            $members[] = new Member(
                kind: $kind,
                name: MemberKind::Property === $kind ? substr($token->text, 1) : $token->text,
                line: $token->line,
                type: $type,
                prefix: $prefix,
                value: null !== $equals ? $this->slice($equals + 1, $last) : null,
                declaration: $declaration,
                hookBlock: $hookBlock,
                hooks: $hooks,
            );
        }

        return $members;
    }

    /** @return list<array{list<int>, int}> For each name of a statement, its tokens outside any bracket, and its last token */
    private function segments(int $start, int $delimiter): array
    {
        $segments = [];
        $top = [];
        $depth = 0;
        for ($i = $start; $i < $delimiter; ++$i) {
            $token = $this->tokens[$i];
            if (0 === $depth && $token->is(44)) {
                $segments[] = [$top, $i - 1];
                $top = [];

                continue;
            }
            if (0 === $depth) {
                $top[] = $i;
            }
            $depth += $this->depthChange($token);
        }
        if ([] !== $top) {
            $segments[] = [$top, $delimiter - 1];
        }

        return $segments;
    }

    /** @param list<int> $top */
    private function kind(array $top): ?MemberKind
    {
        foreach ($top as $index) {
            $token = $this->tokens[$index];
            if ($token->is([T_FUNCTION, T_USE])) {
                return null;
            }
            if ($token->is(T_CONST)) {
                return MemberKind::Constant;
            }
            if ($token->is(T_CASE)) {
                return MemberKind::EnumCase;
            }
            if ($token->is(T_VARIABLE)) {
                return MemberKind::Property;
            }
        }

        return null;
    }

    /** @param list<int> $top */
    private function nameIndex(array $top, MemberKind $kind): int
    {
        if (MemberKind::Property === $kind) {
            foreach ($top as $index) {
                if ($this->tokens[$index]->is(T_VARIABLE)) {
                    return $index;
                }
            }
        } else {
            $candidate = null;
            foreach ($top as $index) {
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

    /** @param list<int> $top */
    private function equals(array $top): ?int
    {
        foreach ($top as $index) {
            if ($this->tokens[$index]->is(61)) {
                return $index;
            }
        }

        return null;
    }

    /** @param list<int> $top */
    private function prefix(array $top, int $name): DeclarationPrefix
    {
        $modifiers = [];
        $attributes = [];
        $doc = null;
        foreach ($top as $index) {
            if ($index >= $name) {
                break;
            }
            $token = $this->tokens[$index];
            if ($token->is(T_DOC_COMMENT)) {
                $doc = new DocumentationPhpDoc()->read($token->text);
            } elseif ($token->is(T_ATTRIBUTE)) {
                $attributes[] = $this->slice($index, $this->blockEnd($index));
            } elseif ($token->is(self::MODIFIERS)) {
                $modifiers[] = Modifier::from(strtolower($token->text));
            }
        }

        return new DeclarationPrefix($modifiers, $attributes, $doc);
    }

    /**
     * The declared type of a member: the tokens from the first one that is no part of its prefix to its
     * name. An enum case has none.
     *
     * @param list<int> $top
     */
    private function type(array $top, MemberKind $kind, int $name): ?string
    {
        if (MemberKind::EnumCase === $kind) {
            return null;
        }
        foreach ($top as $index) {
            if ($index >= $name) {
                break;
            }
            if (! $this->tokens[$index]->is([T_DOC_COMMENT, T_ATTRIBUTE, T_CONST, ...self::MODIFIERS])) {
                return $this->slice($index, $name - 1);
            }
        }

        return null;
    }

    private function slice(int $start, int $end): string
    {
        $first = $this->tokens[$start];
        $last = $this->tokens[$end];

        return substr($this->bytes, $first->pos, $last->pos + \strlen($last->text) - $first->pos);
    }
}
