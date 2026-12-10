<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use InvalidArgumentException;

/**
 * The effective plan of `kcode assure`: the controls a profile selects and what the project changes in it.
 * A control is one existing kcode command; nothing here runs it.
 *
 * @phpstan-type Control array{id: string, category: string, command: list<string>, required: bool, origin: string}
 */
final readonly class AssurancePlan
{
    public const string DEFAULT_PROFILE = 'standard';

    /** Files a control leaves in the evidence directory: its standard output, or what one of its options writes. */
    public const array REPORTS = [
        'security-scan' => ['security-evidence.json' => '--json', 'security.sarif' => '--sarif'],
        'performance' => ['performance-evidence.json' => 'stdout', 'performance.sarif' => '--sarif'],
        'architecture' => ['architecture.json' => 'stdout'],
        'documentation' => ['knowledge.json' => 'stdout'],
    ];

    /**
     * Every control, in the order of a run: its category, the kcode command it is, the tool runners that
     * command needs, the exit statuses with which it reports findings, and whether it always runs on the host.
     */
    private const array CONTROLS = [
        'style' => ['quality', ['cs:fix', '--check'], ['cs-fixer'], [4, 8, 12], false],
        'static-analysis' => ['quality', ['analyse'], ['phpstan', 'psalm'], [1, 2], false],
        'tests' => ['quality', ['test'], ['phpunit'], [1, 2], false],
        'mutation' => ['quality', ['run', 'infection'], [], [1], false],
        'complexity' => ['complexity', ['complexity'], [], [1], false],
        'performance' => ['performance', ['perf:audit', '--json'], [], [1], false],
        'architecture' => ['architecture', ['docs:architecture'], [], [1], true],
        'documentation' => ['documentation', ['docs:export'], [], [1], true],
        'dependencies' => ['security', ['security'], ['composer-audit'], [1, 2, 3], false],
        'secrets' => ['security', ['secret:scan'], [], [1], false],
        'security-scan' => ['security', ['security:scan'], [], [1], true],
    ];

    /** The controls each profile selects; the value says whether the control is required. */
    private const array PROFILES = [
        'fast' => ['style' => true, 'static-analysis' => true],
        'standard' => ['style' => true, 'static-analysis' => true, 'tests' => true, 'dependencies' => true, 'security-scan' => false],
    ];

    private const string ARGUMENT = '/\A[^\x00-\x1f\x7f]{1,1024}\z/u';

    /**
     * @param list<Control> $controls In the order of the run
     * @param list<string> $disabled Controls of the profile that the project configuration removes
     */
    private function __construct(public string $profile, public array $controls, public array $disabled) {}

    /**
     * @param array<array-key, mixed> $settings The `assurance` entry of devkit.php
     * @param string|null $profile The profile the caller asks for; the project default applies without one
     * @throws InvalidArgumentException With fixed text that names the entry that is not accepted
     */
    public static function resolve(array $settings, ?string $profile = null): self
    {
        [$default, $changes] = self::configuration($settings);
        $profile ??= $default;
        if (! isset(self::PROFILES[$profile])) {
            throw new InvalidArgumentException('Unknown profile: the profiles are fast and standard.');
        }

        [$controls, $disabled] = self::selection($profile, $changes[$profile] ?? []);

        return new self($profile, $controls, $disabled);
    }

    /**
     * The default profile of the project and what it changes in each profile. Every profile is checked, so a
     * mistake in one does not wait for the day that profile is selected.
     *
     * @param array<array-key, mixed> $settings The `assurance` entry of devkit.php
     *
     * @return array{string, array<string, array<string, false|array{required?: bool, arguments?: list<string>}>>}
     */
    private static function configuration(array $settings): array
    {
        self::known($settings, ['profile', 'profiles'], 'assurance');
        $default = $settings['profile'] ?? self::DEFAULT_PROFILE;
        $profiles = $settings['profiles'] ?? [];
        if (! \is_string($default) || ! isset(self::PROFILES[$default]) || ! \is_array($profiles)) {
            throw new InvalidArgumentException('assurance: "profile" is fast or standard, and "profiles" is an array.');
        }
        self::known($profiles, array_keys(self::PROFILES), 'assurance.profiles');
        $changes = [];
        foreach (array_keys(self::PROFILES) as $name) {
            $changes[$name] = self::changes($profiles[$name] ?? [], 'assurance.profiles.' . $name);
        }

        return [$default, $changes];
    }

    /**
     * The controls of the profile after the changes of the project, in the order of a run, and the controls of
     * the profile that the project removes.
     *
     * @param array<string, false|array{required?: bool, arguments?: list<string>}> $changes
     *
     * @return array{list<Control>, list<string>}
     */
    private static function selection(string $profile, array $changes): array
    {
        $controls = [];
        $disabled = [];
        foreach (self::CONTROLS as $id => $definition) {
            $preset = self::PROFILES[$profile][$id] ?? null;
            $change = $changes[$id] ?? null;
            if (false === $change) {
                if (null !== $preset) {
                    $disabled[] = $id;
                }

                continue;
            }
            if (null === $preset && null === $change) {
                continue;
            }
            $controls[] = self::control($id, $definition, $preset, $change);
        }

        return [$controls, $disabled];
    }

    /**
     * @param array{string, list<string>, list<string>, list<int>, bool} $definition The entry of the control in CONTROLS
     * @param array{required?: bool, arguments?: list<string>}|null $change What the project changes, if anything
     *
     * @return Control
     */
    private static function control(string $id, array $definition, ?bool $preset, ?array $change): array
    {
        [$category, $command] = $definition;

        return [
            'id' => $id,
            'category' => $category,
            'command' => [...$command, ...($change['arguments'] ?? [])],
            // A control the project adds is required unless the project says otherwise.
            'required' => $change['required'] ?? $preset ?? true,
            'origin' => null === $change ? 'profile' : 'project',
        ];
    }

    /** @return array{runners: list<string>, findings: list<int>, host: bool} */
    public static function execution(string $id): array
    {
        [, , $runners, $findings, $host] = self::CONTROLS[$id] ?? throw new InvalidArgumentException('Unknown control.');

        return ['runners' => $runners, 'findings' => $findings, 'host' => $host];
    }

    /** @return list<string> */
    public static function profiles(): array
    {
        return array_keys(self::PROFILES);
    }

    public static function category(string $id): ?string
    {
        return self::CONTROLS[$id][0] ?? null;
    }

    /**
     * @return array<string, false|array{required?: bool, arguments?: list<string>}> What the project changes, by control
     */
    private static function changes(mixed $entries, string $path): array
    {
        if (! \is_array($entries)) {
            throw new InvalidArgumentException($path . ': expected an array of controls.');
        }
        self::known($entries, array_keys(self::CONTROLS), $path);
        $changes = [];
        foreach (array_keys($entries) as $id) {
            $changes[(string) $id] = self::change($entries[$id], $path . '.' . $id);
        }

        return $changes;
    }

    /** @return false|array{required?: bool, arguments?: list<string>} What the project changes in one control */
    private static function change(mixed $entry, string $where): false|array
    {
        if (\is_bool($entry)) {
            return $entry ? [] : false;
        }
        if (! \is_array($entry)) {
            throw new InvalidArgumentException($where . ': expected true, false or an array.');
        }
        self::known($entry, ['required', 'arguments'], $where);
        $change = [];
        if (\array_key_exists('required', $entry)) {
            $change['required'] = \is_bool($entry['required']) ? $entry['required'] : throw new InvalidArgumentException($where . '.required: expected true or false.');
        }
        if (\array_key_exists('arguments', $entry)) {
            $change['arguments'] = self::arguments($entry['arguments'], $where . '.arguments');
        }

        return $change;
    }

    /** @return list<string> */
    private static function arguments(mixed $arguments, string $path): array
    {
        if (! \is_array($arguments) || ! array_is_list($arguments) || \count($arguments) > 32) {
            throw new InvalidArgumentException($path . ': expected a list of at most 32 strings.');
        }
        $accepted = [];
        foreach ($arguments as $argument) {
            if (! \is_string($argument) || 1 !== preg_match(self::ARGUMENT, $argument)) {
                throw new InvalidArgumentException($path . ': each argument is a UTF-8 string of 1 to 1024 characters without control characters.');
            }
            $accepted[] = $argument;
        }

        return $accepted;
    }

    /**
     * @param array<array-key, mixed> $entries
     * @param list<string> $names
     */
    private static function known(array $entries, array $names, string $path): void
    {
        foreach (array_keys($entries) as $key) {
            if (! \in_array($key, $names, true)) {
                // The key is project text: it is named by its position, never repeated.
                throw new InvalidArgumentException(\sprintf('%s: unknown entry; the accepted entries are %s.', $path, implode(', ', $names)));
            }
        }
    }
}
