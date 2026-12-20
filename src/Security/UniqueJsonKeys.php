<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use InvalidArgumentException;

/** Reject ambiguous JSON before a decoder silently overwrites an earlier member. */
final class UniqueJsonKeys
{
    /** @param positive-int $depth */
    public static function check(string $json, int $depth): void
    {
        if (! json_validate($json, $depth)) {
            throw new InvalidArgumentException('Invalid security configuration JSON.');
        }
        $stack = [];
        $length = \strlen($json);
        for ($i = 0; $i < $length; ++$i) {
            $char = $json[$i];
            if ('{' === $char || '[' === $char) {
                $stack[] = [];
            } elseif ('}' === $char || ']' === $char) {
                array_pop($stack);
            } elseif ('"' === $char) {
                $start = $i;
                $i = self::closingQuote($json, $start);
                self::remember($stack, self::memberName($json, $start, $i));
            }
        }
    }

    /** Position of the quote that ends the string token opening at `$start`. */
    private static function closingQuote(string $json, int $start): int
    {
        $i = $start + 1;
        while ('"' !== $json[$i]) {
            if ('\\' === $json[$i]) {
                ++$i;
            }
            ++$i;
        }

        return $i;
    }

    /** The decoded name, marked with a colon, when the string token is a member name; null when it is a value. */
    private static function memberName(string $json, int $start, int $end): ?string
    {
        $next = $end + 1 + strspn($json, " \t\r\n", $end + 1);
        if (':' !== ($json[$next] ?? '')) {
            return null;
        }
        $decoded = json_decode(substr($json, $start, $end - $start + 1), false, 16, JSON_THROW_ON_ERROR);
        // The document was validated first, and a string token of valid JSON decodes to a string: this only narrows the type.
        if (! \is_string($decoded)) {
            throw new InvalidArgumentException('Invalid security configuration property.');
        }

        return ':' . $decoded;
    }

    /**
     * Records a member name in the innermost open object; a name it already holds is a duplicate.
     * @param array<int, array<string, true>> $stack The names of each open object or array, innermost last
     */
    private static function remember(array &$stack, ?string $name): void
    {
        if (null === $name) {
            return;
        }
        $index = \count($stack) - 1;
        if (isset($stack[$index][$name])) {
            throw new InvalidArgumentException('Duplicate security configuration property.');
        }
        $stack[$index][$name] = true;
    }
}
