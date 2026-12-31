<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Documentation\DeclarationPrefix;
use KaririCode\Devkit\Documentation\Modifier;
use KaririCode\Devkit\Documentation\Parameter;
use KaririCode\Devkit\Documentation\Punctuation;
use KaririCode\Devkit\Exception\InvalidDocumentationLexicalStructureException;
use PhpToken;

/**
 * Reads the parameters that a method declares: the name, the type, the default, the modifiers and the attributes of
 * each, as the source writes them. No default is evaluated.
 *
 * @internal
 */
final readonly class DocumentationParameters
{
    private const array MODIFIERS = [T_PUBLIC, T_PROTECTED, T_PRIVATE, T_READONLY, T_FINAL, T_PUBLIC_SET, T_PROTECTED_SET, T_PRIVATE_SET];

    /** @param list<PhpToken> $tokens */
    public function __construct(private array $tokens, private string $bytes) {}

    /** @return list<Parameter> */
    public function extract(int $open, int $close): array
    {
        $parameters = [];
        $start = $open + 1;
        $depth = 0;
        for ($i = $start; $i < $close; ++$i) {
            $token = $this->tokens[$i];
            if (0 === $depth && $token->is(Punctuation::COMMA)) {
                $parameters[] = $this->parameter($start, $i - 1, \count($parameters));
                $start = $i + 1;

                continue;
            }
            $depth += Punctuation::depthChange($token);
        }

        if ($start < $close) {
            $parameters[] = $this->parameter($start, $close - 1, \count($parameters));
        }

        return $parameters;
    }

    private function parameter(int $start, int $end, int $position): Parameter
    {
        $typeStart = $this->typeStart($start, $end);
        $prefix = $this->prefix($start, $typeStart);
        $variable = $this->variable($typeStart, $end);
        $name = $this->tokens[$variable];
        $typeEnd = $variable - 1;
        $variadic = $typeEnd >= $typeStart && $this->tokens[$typeEnd]->is(T_ELLIPSIS);
        if ($variadic) {
            --$typeEnd;
        }
        $byReference = $typeEnd >= $typeStart && $this->tokens[$typeEnd]->is(T_AMPERSAND_FOLLOWED_BY_VAR_OR_VARARG);
        if ($byReference) {
            --$typeEnd;
        }

        $equals = $this->nextCode($variable + 1, $end);

        return new Parameter(
            name: substr($name->text, 1),
            position: $position,
            line: $name->line,
            type: $typeEnd >= $typeStart ? $this->slice($typeStart, $typeEnd) : null,
            byReference: $byReference,
            variadic: $variadic,
            default: $equals <= $end && $this->tokens[$equals]->is(Punctuation::EQUALS) ? $this->slice($equals + 1, $end) : null,
            modifiers: $prefix->modifiers,
            attributes: $prefix->attributes,
        );
    }

    /** The token after the attributes and the modifiers of a parameter, where its type starts if it has one. */
    private function typeStart(int $start, int $end): int
    {
        $i = $this->nextCode($start, $end);
        while ($i <= $end && $this->tokens[$i]->is([T_ATTRIBUTE, ...self::MODIFIERS])) {
            $last = $this->tokens[$i]->is(T_ATTRIBUTE) ? $this->attributeEnd($i, $end) : $i;
            $i = $this->nextCode($last + 1, $end);
        }

        return $i;
    }

    /** The attributes and the modifiers of a parameter, which are all its code before its type. */
    private function prefix(int $start, int $typeStart): DeclarationPrefix
    {
        $attributes = [];
        $modifiers = [];
        for ($i = $start; $i < $typeStart; ++$i) {
            $token = $this->tokens[$i];
            if ($token->is(T_ATTRIBUTE)) {
                $last = $this->attributeEnd($i, $typeStart);
                $attributes[] = $this->slice($i, $last);
                $i = $last;
            } elseif ($token->is(self::MODIFIERS)) {
                $modifiers[] = Modifier::from(strtolower($token->text));
            }
        }

        return new DeclarationPrefix($modifiers, $attributes);
    }

    private function attributeEnd(int $start, int $end): int
    {
        $depth = 0;
        for ($i = $start; $i <= $end; ++$i) {
            $depth += Punctuation::depthChange($this->tokens[$i]);
            if (0 === $depth) {
                return $i;
            }
        }

        throw InvalidDocumentationLexicalStructureException::unclosedParameterAttribute();
    }

    private function variable(int $start, int $end): int
    {
        for ($i = $start; $i <= $end; ++$i) {
            if ($this->tokens[$i]->is(T_VARIABLE)) {
                return $i;
            }
        }

        throw InvalidDocumentationLexicalStructureException::missingParameterVariable();
    }

    private function nextCode(int $start, int $end): int
    {
        while ($start <= $end && $this->tokens[$start]->is(T_DOC_COMMENT)) {
            ++$start;
        }

        return $start;
    }

    private function slice(int $start, int $end): string
    {
        $first = $this->tokens[$start];
        $last = $this->tokens[$end];

        return substr($this->bytes, $first->pos, $last->pos + \strlen($last->text) - $first->pos);
    }
}
