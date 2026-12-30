<?php

declare(strict_types=1);

namespace KaririCode\Devkit\ValueObject;

/**
 * Makes a text that came from outside safe to repeat in a message: it stays as it is when it is short and printable,
 * and a fixed text takes its place otherwise, so that no control character reaches a terminal or a log.
 *
 * @internal
 */
final readonly class PrintableText
{
    private const string IDENTIFIER = '/\A[A-Za-z0-9._-]{1,64}\z/';

    private const string PATH = '/\A\P{C}{1,1024}\z/u';

    private function __construct(public string $text) {}

    /** What stands for a name, such as the one of a setting, a rule or a benchmark. */
    public static function ofIdentifier(string $name): self
    {
        return new self(1 === preg_match(self::IDENTIFIER, $name) ? $name : '(invalid identifier)');
    }

    /** What stands for the path of a file or a directory. */
    public static function ofPath(string $path): self
    {
        return new self(1 === preg_match(self::PATH, $path) ? $path : '(unprintable path)');
    }
}
