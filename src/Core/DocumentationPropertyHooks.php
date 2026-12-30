<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Documentation\HookBody;
use KaririCode\Devkit\Documentation\HookKind;
use KaririCode\Devkit\Documentation\Modifier;
use KaririCode\Devkit\Documentation\PropertyHook;
use KaririCode\Devkit\Documentation\Punctuation;
use PhpToken;

/**
 * Reads the hooks of a PHP property: the access that each one replaces, its header and the form of its body. What a
 * body does is not read.
 *
 * @internal
 */
final class DocumentationPropertyHooks
{
    /** What makes the block a source on its own; positions in it are ahead of those in the block by its length. */
    private const string OPENING_TAG = '<?php ';

    /** @return list<PropertyHook> */
    public function extract(?string $block): array
    {
        if (null === $block) {
            return [];
        }

        $tokens = array_values(array_filter(PhpToken::tokenize(self::OPENING_TAG . $block), static fn(PhpToken $token): bool => ! $token->isIgnorable()));
        $hooks = [];
        $start = 1;
        $count = \count($tokens);
        while ($start < $count && ! $tokens[$start]->is(Punctuation::CLOSING_BRACE)) {
            $name = $this->name($tokens, $start);
            $delimiter = null === $name ? null : $this->delimiter($tokens, $name);
            if (null === $name || null === $delimiter) {
                break;
            }
            $words = $this->wordsBefore($tokens, $start, $name);
            $hook = new PropertyHook(
                kind: HookKind::from(strtolower($tokens[$name]->text)),
                signature: trim(substr($block, $tokens[$start]->pos - \strlen(self::OPENING_TAG), $tokens[$delimiter]->pos - $tokens[$start]->pos)),
                body: $this->body($tokens[$delimiter]),
                final: \in_array(Modifier::Final->value, $words, true),
                returnsByReference: \in_array('&', $words, true),
            );
            $hooks[] = $hook;
            $start = $this->next($tokens, $delimiter, $hook->body);
        }

        return $hooks;
    }

    /**
     * The token that names the hook, get or set; null when the block ends first.
     *
     * @param list<PhpToken> $tokens
     */
    private function name(array $tokens, int $start): ?int
    {
        $depth = 0;
        for ($i = $start, $count = \count($tokens); $i < $count; ++$i) {
            if (0 === $depth && HookKind::tryFrom(strtolower($tokens[$i]->text)) instanceof HookKind) {
                return $i;
            }
            $depth += Punctuation::depthChange($tokens[$i]);
        }

        return null;
    }

    /**
     * The token that ends the header of a hook, after its name; null when the block ends first.
     *
     * @param list<PhpToken> $tokens
     */
    private function delimiter(array $tokens, int $name): ?int
    {
        $depth = 0;
        for ($i = $name, $count = \count($tokens); $i < $count; ++$i) {
            if (0 === $depth && $tokens[$i]->is([T_DOUBLE_ARROW, Punctuation::OPENING_BRACE, Punctuation::SEMICOLON])) {
                return $i;
            }
            $depth += Punctuation::depthChange($tokens[$i]);
        }

        return null;
    }

    /**
     * The words before the name of a hook, outside any bracket and in lower case. In any order, they can be `final`
     * and the by-reference marker.
     *
     * @param list<PhpToken> $tokens
     * @return list<string>
     */
    private function wordsBefore(array $tokens, int $start, int $name): array
    {
        $words = [];
        $depth = 0;
        for ($i = $start; $i < $name; ++$i) {
            if (0 === $depth) {
                $words[] = strtolower($tokens[$i]->text);
            }
            $depth += Punctuation::depthChange($tokens[$i]);
        }

        return $words;
    }

    /** The body that the token after the header of a hook starts. */
    private function body(PhpToken $delimiter): HookBody
    {
        return match ($delimiter->id) {
            T_DOUBLE_ARROW => HookBody::Expression,
            Punctuation::OPENING_BRACE => HookBody::Block,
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
            if (HookBody::Expression === $body && 0 === $depth && $token->is(Punctuation::SEMICOLON)) {
                return $i + 1;
            }
            $depth += Punctuation::depthChange($token);
            if (HookBody::Block === $body && 0 === $depth) {
                return $i + 1;
            }
        }

        return \count($tokens);
    }
}
