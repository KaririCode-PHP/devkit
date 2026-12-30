<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Documentation\Punctuation;
use KaririCode\Devkit\Documentation\Relationships;
use KaririCode\Devkit\Documentation\TraitUse;
use KaririCode\Devkit\Exception\InvalidDocumentationDeclarationException;
use PhpToken;

/**
 * Declared type relationships without autoloading or alias resolution.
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
                [$use, $i] = $this->traitUse($i);
                $uses[] = $use;

                continue;
            }
            $depth += Punctuation::depthChange($token);
        }

        throw InvalidDocumentationDeclarationException::unclosedRelationshipBody();
    }

    /** @return array{TraitUse, int} */
    private function traitUse(int $start): array
    {
        $names = [];
        for ($i = $start + 1, $count = \count($this->tokens); $i < $count; ++$i) {
            $token = $this->tokens[$i];
            if ($this->isName($token)) {
                $names[] = $token->text;
            } elseif ($token->is([Punctuation::SEMICOLON, Punctuation::OPENING_BRACE])) {
                $end = $token->is(Punctuation::OPENING_BRACE) ? $this->adaptationEnd($i) : $i;
                $adaptations = $end !== $i ? substr($this->bytes, $token->pos, $this->tokens[$end]->pos + 1 - $token->pos) : null;

                return [new TraitUse($names, $this->tokens[$start]->line, $adaptations), $end];
            }
        }

        throw InvalidDocumentationDeclarationException::unclosedTraitUse();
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
