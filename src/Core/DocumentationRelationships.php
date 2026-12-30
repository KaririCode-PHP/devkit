<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Documentation\Punctuation;
use KaririCode\Devkit\Documentation\Relationships;
use KaririCode\Devkit\Documentation\TraitUse;
use KaririCode\Devkit\Exception\InvalidDocumentationDeclarationException;
use PhpToken;

/**
 * Reads what a PHP type extends, implements and uses, and the type that backs an enum, by the names that the source
 * writes. DocumentationNamespaceResolver turns them into full names.
 *
 * @internal
 */
final readonly class DocumentationRelationships
{
    /** @param list<PhpToken> $tokens */
    public function __construct(private array $tokens, private string $bytes) {}

    public function extract(int $nameIndex): Relationships
    {
        $extends = [];
        $implements = [];
        $backingType = null;
        $clause = null;
        for ($i = $nameIndex + 1, $count = \count($this->tokens); $i < $count; ++$i) {
            $token = $this->tokens[$i];
            if ($token->is(Punctuation::OPENING_BRACE)) {
                return new Relationships($extends, $implements, $this->traitUses($i), $backingType);
            }
            if ($token->is([T_EXTENDS, T_IMPLEMENTS, Punctuation::COLON])) {
                $clause = $token->id;
            } elseif ($this->isName($token)) {
                match ($clause) {
                    T_EXTENDS => $extends[] = $token->text,
                    T_IMPLEMENTS => $implements[] = $token->text,
                    Punctuation::COLON => $backingType = $token->text,
                    default => null,
                };
            }
        }

        throw InvalidDocumentationDeclarationException::missingRelationshipBody();
    }

    /** @return list<TraitUse> */
    private function traitUses(int $opening): array
    {
        $uses = [];
        $depth = 0;
        for ($i = $opening + 1, $count = \count($this->tokens); $i < $count; ++$i) {
            $token = $this->tokens[$i];
            if (0 === $depth && $token->is(Punctuation::CLOSING_BRACE)) {
                return $uses;
            }
            if (0 === $depth && $token->is(T_USE)) {
                $delimiter = $this->delimiter($i);
                $end = $this->tokens[$delimiter]->is(Punctuation::OPENING_BRACE) ? $this->adaptationEnd($delimiter) : $delimiter;
                $uses[] = $this->traitUse($i, $delimiter, $end);
                $i = $end;

                continue;
            }
            $depth += Punctuation::depthChange($token);
        }

        throw InvalidDocumentationDeclarationException::unclosedRelationshipBody();
    }

    /** The token after the names of a `use` statement: a brace when an adaptation block follows them. */
    private function delimiter(int $start): int
    {
        for ($i = $start + 1, $count = \count($this->tokens); $i < $count; ++$i) {
            if ($this->tokens[$i]->is([Punctuation::SEMICOLON, Punctuation::OPENING_BRACE])) {
                return $i;
            }
        }

        throw InvalidDocumentationDeclarationException::unclosedTraitUse();
    }

    private function traitUse(int $start, int $delimiter, int $end): TraitUse
    {
        $names = [];
        for ($i = $start + 1; $i < $delimiter; ++$i) {
            if ($this->isName($this->tokens[$i])) {
                $names[] = $this->tokens[$i]->text;
            }
        }
        $opening = $this->tokens[$delimiter]->pos;
        $adaptations = $end > $delimiter ? substr($this->bytes, $opening, $this->tokens[$end]->pos + 1 - $opening) : null;

        return new TraitUse($names, $this->tokens[$start]->line, $adaptations);
    }

    private function adaptationEnd(int $start): int
    {
        $depth = 1;
        for ($i = $start + 1, $count = \count($this->tokens); $i < $count; ++$i) {
            $depth += Punctuation::depthChange($this->tokens[$i]);
            if (0 === $depth) {
                return $i;
            }
        }

        throw InvalidDocumentationDeclarationException::unclosedTraitAdaptation();
    }

    private function isName(PhpToken $token): bool
    {
        return $token->is([T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE]);
    }
}
