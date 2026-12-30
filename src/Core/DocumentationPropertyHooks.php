<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Documentation\HookBody;
use KaririCode\Devkit\Documentation\HookKind;
use KaririCode\Devkit\Documentation\PropertyHook;
use PhpToken;

/**
 * Lexical property hook headers; bodies remain opaque.
 *
 * @internal
 */
final class DocumentationPropertyHooks
{
    /** @return list<PropertyHook> */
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
            $header = $this->header($block, $tokens, $start);
            if (null === $header) {
                break;
            }
            [$hook, $delimiter] = $header;
            $hooks[] = $hook;
            $start = $this->next($tokens, $delimiter, $hook->body);
        }

        return $hooks;
    }

    /**
     * The hook that starts at a token: its name, get or set, and before it, in any order, `final` and the
     * by-reference marker; null when the block ends first.
     *
     * @param list<PhpToken> $tokens
     *
     * @return array{PropertyHook, int}|null The hook, and the token that ends its header
     */
    private function header(string $block, array $tokens, int $start): ?array
    {
        $depth = 0;
        $kind = null;
        $words = [];
        for ($i = $start, $count = \count($tokens); $i < $count; ++$i) {
            $token = $tokens[$i];
            if (0 === $depth && $kind instanceof HookKind && $token->is([T_DOUBLE_ARROW, 123, 59])) {
                $signature = trim(substr($block, $tokens[$start]->pos - 6, $token->pos - $tokens[$start]->pos));

                return [new PropertyHook($kind, $signature, $this->body($token), isset($words['final']), isset($words['&'])), $i];
            }
            if (0 === $depth && null === $kind) {
                $word = strtolower($token->text);
                $kind = HookKind::tryFrom($word);
                $words[$word] = true;
            }
            $depth += $this->depthChange($token);
        }

        return null;
    }

    /** The body that the token after the header of a hook starts. */
    private function body(PhpToken $delimiter): HookBody
    {
        return match ($delimiter->id) {
            T_DOUBLE_ARROW => HookBody::Expression,
            123 => HookBody::Block,
            default => HookBody::Abstract,
        };
    }

    /** @param list<PhpToken> $tokens */
    private function next(array $tokens, int $delimiter, HookBody $body): int
    {
        if (HookBody::Abstract === $body) {
            return $delimiter + 1;
        }
        $depth = HookBody::Block === $body ? 1 : 0;
        for ($i = $delimiter + 1, $count = \count($tokens); $i < $count; ++$i) {
            $token = $tokens[$i];
            if (HookBody::Expression === $body && 0 === $depth && $token->is(59)) {
                return $i + 1;
            }
            $depth += $this->depthChange($token);
            if (HookBody::Block === $body && 0 === $depth) {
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
