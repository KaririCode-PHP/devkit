<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use PhpToken;

/**
 * Lexical property hook headers; bodies remain opaque.
 *
 * @internal
 *
 * @phpstan-type Hook array{kind: string, signature: string, bodyKind: string, final: bool, returnsByReference: bool}
 */
final class DocumentationPropertyHooks
{
    /** @return list<Hook> */
    public function extract(?string $block): array
    {
        if (null === $block) {
            return [];
        }

        $tokens = array_values(array_filter(PhpToken::tokenize('<?php ' . $block), static fn(PhpToken $token): bool => ! $token->isIgnorable()));
        $hooks = [];
        $start = 1;
        $count = \count($tokens);
        while ($start < $count && ! $tokens[$start]->is(125)) {
            $header = $this->header($tokens, $start);
            if (null === $header) {
                break;
            }
            [$name, $delimiter, $final, $reference] = $header;
            $first = $tokens[$start];
            $last = $tokens[$delimiter];
            $bodyKind = match ($last->id) {
                T_DOUBLE_ARROW => 'expression',
                123 => 'block',
                default => 'abstract',
            };
            $hooks[] = [
                'kind' => $name,
                'signature' => trim(substr($block, $first->pos - 6, $last->pos - $first->pos)),
                'bodyKind' => $bodyKind,
                'final' => $final,
                'returnsByReference' => $reference,
            ];
            $start = $this->next($tokens, $delimiter, $bodyKind);
        }

        return $hooks;
    }

    /**
     * @param list<PhpToken> $tokens
     * @return array{string, int, bool, bool}|null
     */
    private function header(array $tokens, int $start): ?array
    {
        $depth = 0;
        $header = ['name' => null, 'final' => false, 'reference' => false];
        for ($i = $start, $count = \count($tokens); $i < $count; ++$i) {
            $token = $tokens[$i];
            if (0 === $depth) {
                if (null !== $header['name'] && $token->is([T_DOUBLE_ARROW, 123, 59])) {
                    return [$header['name'], $i, $header['final'], $header['reference']];
                }
                if (null === $header['name']) {
                    $header = $this->word($header, strtolower($token->text));
                }
            }
            $depth += $this->depthChange($token);
        }

        return null;
    }

    /**
     * Read one word before the body of a hook: its name, final, or the by-reference marker.
     *
     * @param array{name: ?string, final: bool, reference: bool} $header
     * @return array{name: ?string, final: bool, reference: bool}
     */
    private function word(array $header, string $text): array
    {
        if (\in_array($text, ['get', 'set'], true)) {
            $header['name'] = $text;
        } elseif ('final' === $text) {
            $header['final'] = true;
        } elseif ('&' === $text) {
            $header['reference'] = true;
        }

        return $header;
    }

    /** @param list<PhpToken> $tokens */
    private function next(array $tokens, int $delimiter, string $bodyKind): int
    {
        if ('abstract' === $bodyKind) {
            return $delimiter + 1;
        }
        $depth = 'block' === $bodyKind ? 1 : 0;
        for ($i = $delimiter + 1, $count = \count($tokens); $i < $count; ++$i) {
            $token = $tokens[$i];
            if ('expression' === $bodyKind && 0 === $depth && $token->is(59)) {
                return $i + 1;
            }
            $depth += $this->depthChange($token);
            if ('block' === $bodyKind && 0 === $depth) {
                return $i + 1;
            }
        }

        return \count($tokens);
    }

    private function depthChange(PhpToken $token): int
    {
        return match (true) {
            $token->is([40, 91, 123, T_ATTRIBUTE, T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES]) => 1,
            $token->is([41, 93, 125]) => -1,
            default => 0,
        };
    }
}
