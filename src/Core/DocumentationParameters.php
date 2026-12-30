<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Documentation\DeclarationPrefix;
use KaririCode\Devkit\Documentation\Modifier;
use KaririCode\Devkit\Documentation\Parameter;
use KaririCode\Devkit\Exception\InvalidDocumentationLexicalStructureException;
use PhpToken;

/**
 * Extract explicitly declared parameter metadata without evaluating expressions.
 *
 * @internal
 */
final readonly class DocumentationParameters
{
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
            if (0 === $depth && $token->is(44)) {
                $parameters[] = $this->parameter($start, $i - 1, \count($parameters));
                $start = $i + 1;

                continue;
            }
            $depth += $this->depthChange($token);
        }

        if ($start < $close) {
            $parameters[] = $this->parameter($start, $close - 1, \count($parameters));
        }

        return $parameters;
    }

    private function depthChange(PhpToken $token): int
    {
        return match (true) {
            $token->is([40, 91, 123, T_ATTRIBUTE, T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES]) => 1,
            $token->is([41, 93, 125]) => -1,
            default => 0,
        };
    }

    private function parameter(int $start, int $end, int $position): Parameter
    {
        [$prefix, $typeStart] = $this->prefix($start, $end);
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
            default: $equals <= $end && $this->tokens[$equals]->is(61) ? $this->slice($equals + 1, $end) : null,
            modifiers: $prefix->modifiers,
            attributes: $prefix->attributes,
        );
    }

    /** @return array{DeclarationPrefix, int} The attributes and modifiers of a parameter, and the token its type starts at */
    private function prefix(int $start, int $end): array
    {
        $attributes = [];
        $modifiers = [];
        $i = $this->nextCode($start, $end);
        while ($i <= $end) {
            $token = $this->tokens[$i];
            if ($token->is(T_ATTRIBUTE)) {
                $last = $this->attributeEnd($i, $end);
                $attributes[] = $this->slice($i, $last);
                $i = $this->nextCode($last + 1, $end);

                continue;
            }
            if (! $token->is([T_PUBLIC, T_PROTECTED, T_PRIVATE, T_READONLY, T_FINAL, T_PUBLIC_SET, T_PROTECTED_SET, T_PRIVATE_SET])) {
                break;
            }

            $modifiers[] = Modifier::from(strtolower($token->text));
            $i = $this->nextCode($i + 1, $end);
        }

        return [new DeclarationPrefix($modifiers, $attributes), $i];
    }

    private function attributeEnd(int $start, int $end): int
    {
        $depth = 0;
        for ($i = $start; $i <= $end; ++$i) {
            $depth += $this->depthChange($this->tokens[$i]);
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
