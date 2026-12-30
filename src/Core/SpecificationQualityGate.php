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
 */
final readonly class SpecificationQualityGate
{
    public function __construct(private Specification $specification) {}

    /** @return list<SpecificationResult> */
    public function check(ProjectContext $context): array
    {
        $root = $context->projectRoot;

        return [
            $context->rootConfigs
                ? SpecificationResult::passed('root_configs', 'kcode runs the configuration committed at the root')
                : SpecificationResult::failed('root_configs', "kcode runs its generated configuration; set 'root_configs' => true in devkit.php"),
            $this->file($root, 'phpstan', RootConfigs::PHPSTAN, $this->phpstan(...)),
            $this->file($root, 'psalm', RootConfigs::PSALM, $this->psalm(...)),
            $this->file($root, 'php-cs-fixer', RootConfigs::PHP_CS_FIXER, $this->codeStyle(...)),
            $this->file($root, 'phpunit', RootConfigs::PHPUNIT, $this->phpunit(...)),
        ];
    }

    private function phpstan(CommittedConfiguration $file): SpecificationResult
    {
        $neon = (string) preg_replace('/(?:^|\s)#.*$/m', '', $file->contents);
        $level = 1 === preg_match('/^\s*level:\s*[\'"]?(\w+)[\'"]?\s*$/m', $neon, $match) ? $match[1] : null;
        $baseline = 1 === preg_match('/^\s*-\s*[\'"]?[^\s\'"]*baseline[^\s\'"]*\.(?:neon|php)[\'"]?\s*$/mi', $neon);
        $expected = $this->specification->phpstanLevel;
        $problems = array_keys(array_filter([
            'includes a baseline, which the specification does not allow' => $baseline && ! $this->specification->phpstanBaseline,
            \sprintf('sets level %s where the specification asks for %s', $level ?? 'none', $expected) => null !== $level && $level !== $expected,
        ]));

        return $this->verdict($file, $problems, null === $level ? 'sets no level itself, which a file it includes may set' : null, \sprintf('level %s, no baseline', $expected));
    }

    private function psalm(CommittedConfiguration $file): SpecificationResult
    {
        $element = $this->element($file->contents, 'psalm');
        if (null === $element) {
            return SpecificationResult::incomplete($file->tool, $file->name . ' has no psalm element');
        }
        $level = self::attribute($element, 'errorLevel');
        $expected = (string) $this->specification->psalmErrorLevel;
        $problems = array_keys(array_filter([
            'names an error baseline, which the specification does not allow' => null !== self::attribute($element, 'errorBaseline') && ! $this->specification->psalmBaseline,
            \sprintf('sets errorLevel %s where the specification asks for %s', $level ?? 'none', $expected) => $level !== $expected,
        ]));

        return $this->verdict($file, $problems, null, \sprintf('errorLevel %s, no baseline', $expected));
    }

    private function codeStyle(CommittedConfiguration $file): SpecificationResult
    {
        try {
            $strings = $this->strings($file->contents);
        } catch (ParseError) {
            return SpecificationResult::incomplete($file->tool, $file->name . ' is not valid PHP');
        }
        $ruleSet = $this->specification->csRuleSets[0];
        $aliases = array_values(array_intersect(\array_slice($this->specification->csRuleSets, 1), $strings));
        $alias = $aliases[0] ?? null;

        return match (true) {
            \in_array($ruleSet, $strings, true) => SpecificationResult::passed($file->tool, $file->name . ' enables ' . $ruleSet),
            null !== $alias => SpecificationResult::warning($file->tool, \sprintf('%s enables %s, which the specification accepts in place of %s', $file->name, $alias, $ruleSet)),
            default => SpecificationResult::failed($file->tool, \sprintf('%s does not enable %s', $file->name, $ruleSet)),
        };
    }

    private function phpunit(CommittedConfiguration $file): SpecificationResult
    {
        $element = $this->element($file->contents, 'phpunit');
        if (null === $element) {
            return SpecificationResult::incomplete($file->tool, $file->name . ' has no phpunit element');
        }
        $flags = $this->specification->phpunitFlags;
        $missing = array_values(array_filter($flags, static fn(string $flag): bool => ! \in_array(self::attribute($element, $flag), ['true', '1'], true)));

        return [] === $missing
            ? SpecificationResult::passed($file->tool, \sprintf('%s sets %s to true', $file->name, implode(', ', $flags)))
            : SpecificationResult::failed($file->tool, \sprintf('%s does not set %s to true', $file->name, implode(', ', $missing)));
    }

    /**
     * Incomplete when something could not be read, failed when the file breaks a rule, passed otherwise.
     *
     * @param list<string> $problems What the file does against the specification
     */
    private function verdict(CommittedConfiguration $file, array $problems, ?string $unread, string $conforming): SpecificationResult
    {
        $breaks = implode(', and ', $problems);

        return match (true) {
            null !== $unread => SpecificationResult::incomplete($file->tool, $file->name . ' ' . $unread . ('' === $breaks ? '' : '; it also ' . $breaks)),
            '' !== $breaks => SpecificationResult::failed($file->tool, $file->name . ' ' . $breaks),
            default => SpecificationResult::passed($file->tool, $file->name . ': ' . $conforming),
        };
    }

    /**
     * The result for the first configuration of a tool committed at the root.
     *
     * @param list<string>                                         $candidates
     * @param Closure(CommittedConfiguration): SpecificationResult $check      The check of the tool
     */
    private function file(string $root, string $tool, array $candidates, Closure $check): SpecificationResult
    {
        $name = RootConfigs::find($root, $candidates);
        if (null === $name) {
            return SpecificationResult::failed($tool, 'no configuration committed at the root: ' . implode(', ', $candidates));
        }
        $contents = file_get_contents($root . DIRECTORY_SEPARATOR . $name);

        return false === $contents ? SpecificationResult::incomplete($tool, $name . ' cannot be read') : $check(new CommittedConfiguration($tool, $name, $contents));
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
}
