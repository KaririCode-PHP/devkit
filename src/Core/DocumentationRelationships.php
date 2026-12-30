<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Exception\InvalidDocumentationDeclarationException;
use PhpToken;

/**
 * Declared type relationships without autoloading or alias resolution.
 *
 * @internal
 *
 * @phpstan-type TraitUse array{names: list<string>, line: int, adaptations: ?string}
 * @phpstan-type Relationships array{extends: list<string>, implements: list<string>, traitUses: list<TraitUse>, backingType: ?string}
 */
final readonly class DocumentationRelationships
{
    /** @param list<PhpToken> $tokens */
    public function __construct(private array $tokens, private string $bytes) {}

    /** @return Relationships */
    public function extract(int $nameIndex): array
    {
        $extends = [];
        $implements = [];
        $backingType = null;
        $mode = '';
        for ($i = $nameIndex + 1, $count = \count($this->tokens); $i < $count; ++$i) {
            $token = $this->tokens[$i];
            if ($token->is(123)) {
                return [
                    'extends' => $extends,
                    'implements' => $implements,
                    'traitUses' => $this->traitUses($i),
                    'backingType' => $backingType,
                ];
            }
            if ($token->is(T_EXTENDS)) {
                $mode = 'extends';
            } elseif ($token->is(T_IMPLEMENTS)) {
                $mode = 'implements';
            } elseif ($token->is(58)) {
                $mode = 'backing';
            } elseif ($this->isName($token)) {
                match ($mode) {
                    'extends' => $extends[] = $token->text,
                    'implements' => $implements[] = $token->text,
                    'backing' => $backingType = $token->text,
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
            if (0 === $depth && $token->is(125)) {
                return $uses;
            }
            if (0 === $depth && $token->is(T_USE)) {
                [$use, $i] = $this->traitUse($i);
                $uses[] = $use;

                continue;
            }
            $depth += $this->depthChange($token);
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
            } elseif ($token->is([59, 123])) {
                $end = $token->is(123) ? $this->adaptationEnd($i) : $i;
                $adaptations = $end !== $i ? substr($this->bytes, $token->pos, $this->tokens[$end]->pos + 1 - $token->pos) : null;

                return [['names' => $names, 'line' => $this->tokens[$start]->line, 'adaptations' => $adaptations], $end];
            }
        }

        throw InvalidDocumentationDeclarationException::unclosedTraitUse();
    }

    private function adaptationEnd(int $start): int
    {
        $depth = 1;
        for ($i = $start + 1, $count = \count($this->tokens); $i < $count; ++$i) {
            $depth += $this->depthChange($this->tokens[$i]);
            if (0 === $depth) {
                return $i;
            }
        }

        throw InvalidDocumentationDeclarationException::unclosedTraitAdaptation();
    }

    private function depthChange(PhpToken $token): int
    {
        return match (true) {
            $token->is([40, 91, 123, T_ATTRIBUTE, T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES]) => 1,
            $token->is([41, 93, 125]) => -1,
            default => 0,
        };
    }

    private function isName(PhpToken $token): bool
    {
        return $token->is([T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE]);
    }
}
