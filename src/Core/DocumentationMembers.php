<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Documentation\DeclarationPrefix;
use KaririCode\Devkit\Documentation\Member;
use KaririCode\Devkit\Documentation\MemberKind;
use KaririCode\Devkit\Documentation\Modifier;
use KaririCode\Devkit\Documentation\Punctuation;
use KaririCode\Devkit\Exception\InvalidDocumentationLexicalStructureException;
use PhpToken;

/**
 * Reads the properties, constants and enum cases that a PHP type declares in its body. The source is read as tokens: no
 * code of it runs, and no value is evaluated.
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
            if (0 === $depth && $token->is(Punctuation::CLOSING_BRACE)) {
                break;
            }
            if (0 === $depth && $token->is([Punctuation::SEMICOLON, Punctuation::OPENING_BRACE])) {
                $end = $token->is(Punctuation::OPENING_BRACE) ? $this->blockEnd($i) : $i;
                array_push($members, ...$this->declaration($start, $i, $end));
                $i = $end;
                $start = $end + 1;

                continue;
            }
            $depth += Punctuation::depthChange($token);
        }

        return $members;
    }

    private function opening(int $index): int
    {
        for ($i = $index + 1, $count = \count($this->tokens); $i < $count; ++$i) {
            if ($this->tokens[$i]->is(Punctuation::OPENING_BRACE)) {
                return $i;
            }
        }

        throw InvalidDocumentationLexicalStructureException::missingTypeBody();
    }

    private function blockEnd(int $start): int
    {
        $depth = 1;
        for ($i = $start + 1, $count = \count($this->tokens); $i < $count; ++$i) {
            $depth += Punctuation::depthChange($this->tokens[$i]);
            if (0 === $depth) {
                return $i;
            }
        }

        throw InvalidDocumentationLexicalStructureException::unclosedMemberBody();
    }

    /**
     * The members that one statement declares, which share its prefix, its type and its hooks.
     *
     * @return list<Member>
     */
    private function declaration(int $start, int $delimiter, int $end): array
    {
        $ends = $this->ends($start, $delimiter);
        $first = $this->topLevel($start, $ends[0] ?? $delimiter);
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
        $from = $start;
        foreach ($ends as $stop) {
            $top = $this->topLevel($from, $stop);
            $token = $this->tokens[$this->nameIndex($top, $kind)];
            $equals = $this->equals($top);
            $members[] = new Member(
                kind: $kind,
                name: MemberKind::Property === $kind ? substr($token->text, 1) : $token->text,
                line: $token->line,
                type: $type,
                prefix: $prefix,
                value: null !== $equals ? $this->slice($equals + 1, $stop - 1) : null,
                declaration: $declaration,
                hookBlock: $hookBlock,
                hooks: $hooks,
            );
            $from = $stop + 1;
        }

        return $members;
    }

    /** @return list<int> The token that ends each name of a statement: the comma after it, or the delimiter after the last one */
    private function ends(int $start, int $delimiter): array
    {
        $ends = [];
        $from = $start;
        $depth = 0;
        for ($i = $start; $i < $delimiter; ++$i) {
            if (0 === $depth && $this->tokens[$i]->is(Punctuation::COMMA)) {
                $ends[] = $i;
                $from = $i + 1;
            }
            $depth += Punctuation::depthChange($this->tokens[$i]);
        }

        return $from < $delimiter ? [...$ends, $delimiter] : $ends;
    }

    /** @return list<int> The tokens before the end that are outside any bracket */
    private function topLevel(int $start, int $end): array
    {
        $top = [];
        $depth = 0;
        for ($i = $start; $i < $end; ++$i) {
            if (0 === $depth) {
                $top[] = $i;
            }
            $depth += Punctuation::depthChange($this->tokens[$i]);
        }

        return $top;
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
                if ($this->tokens[$index]->is(Punctuation::EQUALS)) {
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
            if ($this->tokens[$index]->is(Punctuation::EQUALS)) {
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
