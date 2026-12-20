<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use InvalidArgumentException;
use KaririCode\Devkit\Core\Decoded;

/** Read-only evidence about a Composer installation. All paths are canonical, regular files. */
final readonly class RecipeInputs
{
    /** @var array<array-key, mixed> */
    private array $recipes;

    /** @var list<string> */
    private array $lines;

    /** @var list<array<array-key, mixed>> */
    private array $locked;

    /** @var list<array<array-key, mixed>> */
    private array $installed;

    public function __construct(private string $root, string $composerDigest, string $recipeDigest)
    {
        $composer = $this->read('composer.lock');
        $recipes = $this->read('kariricode.lock', 262_144);
        if (! hash_equals($composerDigest, hash('sha256', $composer)) || ! hash_equals($recipeDigest, hash('sha256', $recipes))) {
            throw new InvalidArgumentException('Unverified Composer or recipe lock.');
        }
        $this->recipes = self::document($recipes);
        $this->lines = explode("\n", $recipes);
        $this->locked = self::packages($composer);
        $this->installed = self::packages($this->read('vendor/composer/installed.json'));
    }

    /** @param array<array-key, mixed> $entry */
    public function matches(array $entry, int $line, string $occurrence): bool
    {
        $values = Decoded::strings($entry);
        if (array_keys($entry) !== ['line', 'package', 'version', 'reference', 'template', 'target', 'sha256']
            || 6 !== \count($values) || $line !== $entry['line']) {
            return false;
        }
        [$name, $version, $reference, $template, $target, $sha256] = $values;
        if (! self::paths($name, $template, $target) || ! $this->position($line, $occurrence, $target, $sha256)) {
            return false;
        }

        return $this->recorded($name, $version, $target, $sha256)
            && $this->package($name, $version, $reference, [$template, $target])
            && hash_equals($sha256, hash('sha256', $this->read('vendor/' . $name . '/' . $template)));
    }

    private function recorded(string $name, string $version, string $target, string $sha256): bool
    {
        $recipe = Decoded::array($this->recipes[$name] ?? null);
        $files = Decoded::array($recipe['files'] ?? null);

        return ($files[$target] ?? null) === $sha256 && ($recipe['version'] ?? null) === $version;
    }

    private static function paths(string $name, string $template, string $target): bool
    {
        return 1 === preg_match('~\Akariricode/[a-z][a-z0-9-]*\z~', $name)
            && 1 === preg_match('~\Arecipe/[A-Za-z0-9_-]+\.php\z~', $template)
            && 1 === preg_match('~\A(?:config/packages|src/Console|tests)/[A-Za-z0-9_-]+\.php\z~', $target);
    }

    private function position(int $line, string $occurrence, string $target, string $sha256): bool
    {
        $field = '            "' . $target . '": "' . $sha256 . '"';
        $text = $this->lines[$line - 1] ?? '';
        if (($text !== $field && $text !== $field . ',') || 1 !== self::targetCount($this->recipes, $target)) {
            return false;
        }
        // Gitleaks 8.30.1 uses the final path component and includes the closing quote.
        $component = basename($target) . '": "' . $sha256 . '"';
        $column = \strlen($field) - \strlen($component) + 2;

        return $occurrence === \sprintf('%d:%d-%d:%d', $line, $column, $line, \strlen($field) + 1);
    }

    /**
     * Count decoded keys across the whole lock. An escaped spelling in another object
     * must not let a matching line borrow the package's template mapping.
     *
     * @param array<array-key, mixed> $node
     */
    private static function targetCount(array $node, string $target): int
    {
        $count = 0;
        foreach (array_keys($node) as $key) {
            if ($key === $target) {
                ++$count;
            }
            $value = Decoded::array($node[$key]);
            if (null !== $value) {
                $count += self::targetCount($value, $target);
            }
        }

        return $count;
    }

    /** @param array{string, string} $mapping */
    private function package(string $name, string $version, string $reference, array $mapping): bool
    {
        if (1 !== preg_match('/\A[0-9a-f]{40}\z/', $reference) || 1 !== preg_match('/\Av[0-9]+\.[0-9]+\.[0-9]+\z/', $version)) {
            return false;
        }
        foreach ([$this->locked, $this->installed] as $entries) {
            $entry = self::onePackage($entries, $name);
            if (! self::origin($entry, $name, $version, $reference) || ! self::mapping($entry, ...$mapping)) {
                return false;
            }
        }
        $manifest = self::document($this->read('vendor/' . $name . '/composer.json'));

        return ($manifest['name'] ?? null) === $name && self::mapping($manifest, ...$mapping);
    }

    /**
     * @param list<array<array-key, mixed>> $entries
     * @return array<array-key, mixed>
     */
    private static function onePackage(array $entries, string $name): array
    {
        $matches = array_filter($entries, static fn(array $item): bool => ($item['name'] ?? null) === $name);

        return 1 === \count($matches) ? array_values($matches)[0] : [];
    }

    /** @param array<array-key, mixed> $package */
    private static function origin(array $package, string $name, string $version, string $reference): bool
    {
        $source = Decoded::array($package['source'] ?? null);

        return ($package['version'] ?? null) === $version && ($source['reference'] ?? null) === $reference
            && ($source['url'] ?? null) === 'https://github.com/KaririCode-PHP/' . basename($name) . '.git';
    }

    /** @param array<array-key, mixed> $package */
    private static function mapping(array $package, string $template, string $target): bool
    {
        $files = $package;
        foreach (['extra', 'kariricode', 'recipe', 'files'] as $key) {
            $files = Decoded::array($files[$key] ?? null) ?? [];
        }

        return ($files[$template] ?? null) === $target && 1 === \count(array_keys($files, $target, true));
    }

    private function read(string $relative, int $limit = 8_388_608): string
    {
        $file = $this->root . '/' . $relative;
        $bytes = realpath($file) === $file ? DocumentFile::read($file, max(0, $limit)) : null;

        return $bytes ?? throw new InvalidArgumentException('Missing or unsafe recipe input.');
    }

    /** @return list<array<array-key, mixed>> */
    private static function packages(string $json): array
    {
        $packages = Decoded::array(self::document($json)['packages'] ?? null);
        $rows = Decoded::arrays($packages);
        if ($packages !== $rows) {
            throw new InvalidArgumentException('Invalid Composer package list.');
        }

        return $rows;
    }

    /** @return array<array-key, mixed> */
    private static function document(string $json): array
    {
        UniqueJsonKeys::check($json, 64);

        return Decoded::array(json_decode($json, true, 64, JSON_THROW_ON_ERROR)) ?? throw new InvalidArgumentException('Invalid recipe document.');
    }
}
