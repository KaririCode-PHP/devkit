<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use const DIRECTORY_SEPARATOR;

/**
 * Names the tool configurations a project may commit at its root, per tool, in the order each tool looks for them. With
 * `root_configs` set, the runners hand the first that exists to the tool (ADR-009), and `kcode spec:check` reads the
 * same file.
 *
 * @internal
 */
final class RootConfigs
{
    public const array PHPSTAN = ['phpstan.neon', 'phpstan.neon.dist', 'phpstan.dist.neon'];

    public const array PSALM = ['psalm.xml', 'psalm.xml.dist'];

    public const array PHPUNIT = ['phpunit.xml', 'phpunit.xml.dist'];

    public const array PHP_CS_FIXER = ['.php-cs-fixer.php', '.php-cs-fixer.dist.php'];

    /**
     * The first candidate that is a file at the root of the project, or null when there is none.
     *
     * @param list<string> $candidates
     */
    public static function find(string $projectRoot, array $candidates): ?string
    {
        foreach ($candidates as $name) {
            if (is_file($projectRoot . DIRECTORY_SEPARATOR . $name)) {
                return $name;
            }
        }

        return null;
    }
}
