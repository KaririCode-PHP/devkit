<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use Closure;

use const DIRECTORY_SEPARATOR;

use ParseError;
use PhpToken;

use const T_CONSTANT_ENCAPSED_STRING;
use const TOKEN_PARSE;

/**
 * The quality gate of the configuration a project commits at its root, checked against the specification
 * that kcode bundles (§29.1 of the KaririCode Specification): the PHPStan level and baseline, the Psalm
 * error level and baseline, the PHP-CS-Fixer rule set and the PHPUnit attributes that fail a run. kcode runs
 * that configuration only when devkit.php sets `root_configs`, so the setting is checked as well.
 *
 * Each file is read, never run. A value that only a file it includes could set is not seen, and the check
 * is then incomplete rather than a guess.
 *
 * @internal
 *
 * @phpstan-import-type Result from SpecificationDeclarations
 *
 * @phpstan-type Verdict array{'passed'|'warning'|'failed'|'incomplete', string}
 */
final readonly class SpecificationQualityGate
{
    public function __construct(private Specification $specification) {}

    /** @return list<Result> */
    public function check(ProjectContext $context): array
    {
        $root = $context->projectRoot;

        return [
            $context->rootConfigs
                ? $this->result('root_configs', ['passed', 'kcode runs the configuration committed at the root'])
                : $this->result('root_configs', ['failed', "kcode runs its generated configuration; set 'root_configs' => true in devkit.php"]),
            $this->file($root, 'phpstan', RootConfigs::PHPSTAN, $this->phpstan(...)),
            $this->file($root, 'psalm', RootConfigs::PSALM, $this->psalm(...)),
            $this->file($root, 'php-cs-fixer', RootConfigs::PHP_CS_FIXER, $this->codeStyle(...)),
            $this->file($root, 'phpunit', RootConfigs::PHPUNIT, $this->phpunit(...)),
        ];
    }

    /** @return Verdict */
    private function phpstan(string $name, string $contents): array
    {
        $neon = (string) preg_replace('/(?:^|\s)#.*$/m', '', $contents);
        $level = 1 === preg_match('/^\s*level:\s*[\'"]?(\w+)[\'"]?\s*$/m', $neon, $match) ? $match[1] : null;
        $baseline = 1 === preg_match('/^\s*-\s*[\'"]?[^\s\'"]*baseline[^\s\'"]*\.(?:neon|php)[\'"]?\s*$/mi', $neon);
        $expected = $this->specification->phpstanLevel;
        $problems = array_keys(array_filter([
            'includes a baseline, which the specification does not allow' => $baseline && ! $this->specification->phpstanBaseline,
            \sprintf('sets level %s where the specification asks for %s', $level ?? 'none', $expected) => null !== $level && $level !== $expected,
        ]));

        return $this->verdict($name, $problems, null === $level ? 'sets no level itself, which a file it includes may set' : null, \sprintf('level %s, no baseline', $expected));
    }

    /** @return Verdict */
    private function psalm(string $name, string $contents): array
    {
        $element = $this->element($contents, 'psalm');
        if (null === $element) {
            return ['incomplete', $name . ' has no psalm element'];
        }
        $level = self::attribute($element, 'errorLevel');
        $expected = (string) $this->specification->psalmErrorLevel;
        $problems = array_keys(array_filter([
            'names an error baseline, which the specification does not allow' => null !== self::attribute($element, 'errorBaseline') && ! $this->specification->psalmBaseline,
            \sprintf('sets errorLevel %s where the specification asks for %s', $level ?? 'none', $expected) => $level !== $expected,
        ]));

        return $this->verdict($name, $problems, null, \sprintf('errorLevel %s, no baseline', $expected));
    }

    /** @return Verdict */
    private function codeStyle(string $name, string $contents): array
    {
        try {
            $strings = $this->strings($contents);
        } catch (ParseError) {
            return ['incomplete', $name . ' is not valid PHP'];
        }
        $ruleSet = $this->specification->csRuleSets[0];
        $aliases = array_values(array_intersect(\array_slice($this->specification->csRuleSets, 1), $strings));
        $alias = $aliases[0] ?? null;

        return match (true) {
            \in_array($ruleSet, $strings, true) => ['passed', $name . ' enables ' . $ruleSet],
            null !== $alias => ['warning', \sprintf('%s enables %s, which the specification accepts in place of %s', $name, $alias, $ruleSet)],
            default => ['failed', \sprintf('%s does not enable %s', $name, $ruleSet)],
        };
    }

    /** @return Verdict */
    private function phpunit(string $name, string $contents): array
    {
        $element = $this->element($contents, 'phpunit');
        if (null === $element) {
            return ['incomplete', $name . ' has no phpunit element'];
        }
        $flags = $this->specification->phpunitFlags;
        $missing = array_values(array_filter($flags, static fn(string $flag): bool => ! \in_array(self::attribute($element, $flag), ['true', '1'], true)));

        return [] === $missing
            ? ['passed', \sprintf('%s sets %s to true', $name, implode(', ', $flags))]
            : ['failed', \sprintf('%s does not set %s to true', $name, implode(', ', $missing))];
    }

    /**
     * Incomplete when something could not be read, failed when the file breaks a rule, passed otherwise.
     *
     * @param list<string> $problems What the file does against the specification
     *
     * @return Verdict
     */
    private function verdict(string $name, array $problems, ?string $unread, string $conforming): array
    {
        $breaks = implode(', and ', $problems);

        return match (true) {
            null !== $unread => ['incomplete', $name . ' ' . $unread . ('' === $breaks ? '' : '; it also ' . $breaks)],
            '' !== $breaks => ['failed', $name . ' ' . $breaks],
            default => ['passed', $name . ': ' . $conforming],
        };
    }

    /**
     * The verdict on the first configuration of a tool committed at the root.
     *
     * @param list<string>                      $candidates
     * @param Closure(string, string): Verdict $check      The check of the name and the contents of the file
     *
     * @return Result
     */
    private function file(string $root, string $tool, array $candidates, Closure $check): array
    {
        $name = RootConfigs::find($root, $candidates);
        if (null === $name) {
            return $this->result($tool, ['failed', 'no configuration committed at the root: ' . implode(', ', $candidates)]);
        }
        $contents = file_get_contents($root . DIRECTORY_SEPARATOR . $name);

        return $this->result($tool, false === $contents ? ['incomplete', $name . ' cannot be read'] : $check($name, $contents));
    }

    /** The attributes of the first element of that name, outside comments; null when there is none. */
    private function element(string $xml, string $name): ?string
    {
        $uncommented = (string) preg_replace('/<!--.*?-->/s', '', $xml);

        return 1 === preg_match('/<' . $name . '(\s[^>]*)?>/', $uncommented, $match) ? $match[1] ?? '' : null;
    }

    private static function attribute(string $attributes, string $name): ?string
    {
        return 1 === preg_match('/(?:^|\s)' . $name . '\s*=\s*(["\'])(.*?)\1/s', $attributes, $match) ? $match[2] : null;
    }

    /**
     * The string literals of a PHP file, without their quotes.
     *
     * @return list<string>
     */
    private function strings(string $php): array
    {
        $literals = array_filter(PhpToken::tokenize($php, TOKEN_PARSE), static fn(PhpToken $token): bool => $token->is(T_CONSTANT_ENCAPSED_STRING));

        return array_values(array_map(static fn(PhpToken $token): string => substr($token->text, 1, -1), $literals));
    }

    /**
     * @param Verdict $verdict
     *
     * @return Result
     */
    private function result(string $check, array $verdict): array
    {
        return ['check' => $check, 'status' => $verdict[0], 'message' => $verdict[1]];
    }
}
