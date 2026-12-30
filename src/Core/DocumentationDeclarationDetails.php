<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Documentation\DeclarationPrefix;
use KaririCode\Devkit\Documentation\Method;
use KaririCode\Devkit\Documentation\Modifier;
use KaririCode\Devkit\Documentation\Punctuation;
use KaririCode\Devkit\Exception\InvalidDocumentationDeclarationException;
use PhpToken;

/**
 * Reads what a PHP source writes before a declaration, and the methods that a type declares in its body. The source is
 * read as tokens, and no code of it runs.
 *
 * @internal
 */
final readonly class DocumentationDeclarationDetails
{
    /** @param list<PhpToken> $tokens */
    public function __construct(private array $tokens, private string $bytes) {}

    /**
     * The modifiers, attributes and docblock written before a declaration. The tokens are read backwards and
     * collected in that order, then reversed once, so each list keeps the order of the source.
     */
    public function prefix(int $index): DeclarationPrefix
    {
        $modifiers = [];
        $attributes = [];
        $doc = null;
        for ($i = $index - 1; $i >= 0; --$i) {
            $token = $this->tokens[$i];
            if ($token->is([T_PUBLIC, T_PROTECTED, T_PRIVATE, T_STATIC, T_FINAL, T_ABSTRACT, T_READONLY])) {
                $modifiers[] = Modifier::from(strtolower($token->text));

                continue;
            }
            if ($token->is(T_DOC_COMMENT)) {
                $doc = new DocumentationPhpDoc()->read($token->text);

                break;
            }
            if ($token->is(Punctuation::CLOSING_BRACKET)) {
                $start = $this->attributeStart($i);
                if (null === $start) {
                    break;
                }
                $attributes[] = $this->slice($start, $i);
                $i = $start;

                continue;
            }

            break;
        }

        return new DeclarationPrefix(array_reverse($modifiers), array_reverse($attributes), $doc);
    }

    /** @return list<Method> */
    public function methods(int $nameIndex): array
    {
        $opening = $this->opening($nameIndex);
        $depth = 1;
        $methods = [];
        for ($i = $opening + 1, $count = \count($this->tokens); $i < $count && $depth > 0; ++$i) {
            $token = $this->tokens[$i];
            $depth += Punctuation::braceDepthChange($token);
            if (1 === $depth && $token->is(T_FUNCTION)) {
                $method = $this->method($i);
                if ($method instanceof Method) {
                    $methods[] = $method;
                }
            }
        }

        return $methods;
    }

    private function method(int $index): ?Method
    {
        $nameIndex = $this->skipDocs($index + 1);
        $byReference = '&' === ($this->tokens[$nameIndex]->text ?? '');
        if ($byReference) {
            $nameIndex = $this->skipDocs($nameIndex + 1);
        }
        $name = $this->tokens[$nameIndex]->text ?? '';
        if (1 !== preg_match('~^[a-z_\x80-\xff][a-z0-9_\x80-\xff]*$~iD', $name)) {
            return null;
        }

        $open = $this->skipDocs($nameIndex + 1);
        if ('(' !== ($this->tokens[$open]->text ?? '')) {
            return null;
        }
        $close = $this->matchingParenthesis($open);
        $end = $this->signatureEnd($close + 1);
        $return = trim(substr($this->bytes, $this->tokens[$close]->pos + 1, $this->tokens[$end]->pos - $this->tokens[$close]->pos - 1));

        return new Method(
            name: $name,
            line: $this->tokens[$index]->line,
            signature: rtrim(substr($this->bytes, $this->tokens[$index]->pos, $this->tokens[$end]->pos - $this->tokens[$index]->pos)),
            parameterList: substr($this->bytes, $this->tokens[$open]->pos + 1, $this->tokens[$close]->pos - $this->tokens[$open]->pos - 1),
            parameters: new DocumentationParameters($this->tokens, $this->bytes)->extract($open, $close),
            returnType: str_starts_with($return, ':') ? trim(substr($return, 1)) : null,
            returnsByReference: $byReference,
            prefix: $this->prefix($index),
        );
    }

    private function skipDocs(int $index): int
    {
        while (isset($this->tokens[$index]) && $this->tokens[$index]->is(T_DOC_COMMENT)) {
            ++$index;
        }

        return $index;
    }

    private function matchingParenthesis(int $open): int
    {
        $depth = 1;
        for ($i = $open + 1, $count = \count($this->tokens); $i < $count; ++$i) {
            if ($this->tokens[$i]->is(Punctuation::OPENING_PARENTHESIS)) {
                ++$depth;
            }
            if ($this->tokens[$i]->is(Punctuation::CLOSING_PARENTHESIS) && 0 === --$depth) {
                return $i;
            }
        }

        throw InvalidDocumentationDeclarationException::unclosedParameterList();
    }

    private function signatureEnd(int $start): int
    {
        for ($i = $start, $count = \count($this->tokens); $i < $count; ++$i) {
            if ($this->tokens[$i]->is([Punctuation::OPENING_BRACE, Punctuation::SEMICOLON])) {
                return $i;
            }
        }

        throw InvalidDocumentationDeclarationException::unclosedSignature();
    }

    /** The brace that opens the body of the type whose name is at the index. */
    private function opening(int $nameIndex): int
    {
        for ($i = $nameIndex + 1, $count = \count($this->tokens); $i < $count; ++$i) {
            if ($this->tokens[$i]->is(Punctuation::OPENING_BRACE)) {
                return $i;
            }
        }

        throw InvalidDocumentationDeclarationException::missingBody();
    }

    private function attributeStart(int $end): ?int
    {
        $depth = 1;
        for ($i = $end - 1; $i >= 0; --$i) {
            $token = $this->tokens[$i];
            if ($token->is(Punctuation::CLOSING_BRACKET)) {
                ++$depth;
            }
            if ($token->is([Punctuation::OPENING_BRACKET, T_ATTRIBUTE]) && 0 === --$depth) {
                return $token->is(T_ATTRIBUTE) ? $i : null;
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
