<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Exception\InvalidDocumentationDeclarationException;
use PhpToken;

/**
 * Declaration metadata and directly declared methods, without reflection or loading code.
 *
 * @internal
 *
 * @phpstan-import-type Parameter from DocumentationParameters
 * @phpstan-type Metadata array{modifiers: list<string>, attributes: list<string>, phpDoc: ?string, internal: bool}
 * @phpstan-type Method array{name: string, line: int, visibility: string, signature: string, parameters: string, parameterDetails: list<Parameter>, returnType: ?string, returnsByReference: bool, modifiers: list<string>, attributes: list<string>, phpDoc: ?string, internal: bool}
 */
final readonly class DocumentationDeclarationDetails
{
    /** @param list<PhpToken> $tokens */
    public function __construct(private array $tokens, private string $bytes) {}

    /**
     * The modifiers, attributes and docblock written before a declaration. The tokens are read backwards and
     * collected in that order, then reversed once, so each list keeps the order of the source.
     *
     * @return Metadata
     */
    public function metadata(int $index): array
    {
        $modifiers = [];
        $attributes = [];
        $doc = null;
        for ($i = $index - 1; $i >= 0; --$i) {
            $token = $this->tokens[$i];
            if ($token->is([T_PUBLIC, T_PROTECTED, T_PRIVATE, T_STATIC, T_FINAL, T_ABSTRACT, T_READONLY])) {
                $modifiers[] = strtolower($token->text);

                continue;
            }
            if ($token->is(T_DOC_COMMENT)) {
                $doc = $token->text;

                break;
            }
            if (']' === $token->text) {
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

        return [
            'modifiers' => array_reverse($modifiers),
            'attributes' => array_reverse($attributes),
            'phpDoc' => $doc,
            'internal' => null !== $doc && 1 === preg_match('~(?:^|\s|\*)@internal(?:\s|\*|$)~i', $doc),
        ];
    }

    /** @return list<Method> */
    public function methods(int $nameIndex): array
    {
        $opening = $this->findText($nameIndex + 1, '{');
        $depth = 1;
        $methods = [];
        for ($i = $opening + 1, $count = \count($this->tokens); $i < $count && $depth > 0; ++$i) {
            $token = $this->tokens[$i];
            if ($token->is([123, T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES])) {
                ++$depth;

                continue;
            }
            if ($token->is(125)) {
                --$depth;

                continue;
            }
            if (1 === $depth && $token->is(T_FUNCTION)) {
                $method = $this->method($i);
                if (null !== $method) {
                    $methods[] = $method;
                }
            }
        }

        return $methods;
    }

    /** @return Method|null */
    private function method(int $index): ?array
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
        $metadata = $this->metadata($index);
        $visibility = match (true) {
            \in_array('private', $metadata['modifiers'], true) => 'private',
            \in_array('protected', $metadata['modifiers'], true) => 'protected',
            default => 'public',
        };
        $return = trim(substr($this->bytes, $this->tokens[$close]->pos + 1, $this->tokens[$end]->pos - $this->tokens[$close]->pos - 1));

        return [
            'name' => $name,
            'line' => $this->tokens[$index]->line,
            'visibility' => $visibility,
            'signature' => rtrim(substr($this->bytes, $this->tokens[$index]->pos, $this->tokens[$end]->pos - $this->tokens[$index]->pos)),
            'parameters' => substr($this->bytes, $this->tokens[$open]->pos + 1, $this->tokens[$close]->pos - $this->tokens[$open]->pos - 1),
            'parameterDetails' => new DocumentationParameters($this->tokens, $this->bytes)->extract($open, $close),
            'returnType' => str_starts_with($return, ':') ? trim(substr($return, 1)) : null,
            'returnsByReference' => $byReference,
            ...$metadata,
        ];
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
            if ($this->tokens[$i]->is(40)) {
                ++$depth;
            }
            if ($this->tokens[$i]->is(41) && 0 === --$depth) {
                return $i;
            }
        }

        throw InvalidDocumentationDeclarationException::unclosedParameterList();
    }

    private function signatureEnd(int $start): int
    {
        for ($i = $start, $count = \count($this->tokens); $i < $count; ++$i) {
            if ($this->tokens[$i]->is([123, 59])) {
                return $i;
            }
        }

        throw InvalidDocumentationDeclarationException::unclosedSignature();
    }

    private function findText(int $start, string $text): int
    {
        for ($i = $start, $count = \count($this->tokens); $i < $count; ++$i) {
            if ($this->tokens[$i]->text === $text) {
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
            if ($token->is(93)) {
                ++$depth;
            }
            if ($token->is([91, T_ATTRIBUTE]) && 0 === --$depth) {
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
