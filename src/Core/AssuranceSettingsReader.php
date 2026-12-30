<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Exception\InvalidAssurancePlanException;

/**
 * Reads the `assurance` entry of devkit.php. Every profile is checked, so a mistake in one does not wait for the day that
 * profile is selected.
 *
 * @internal
 */
final class AssuranceSettingsReader
{
    private const string ARGUMENT = '/\A[^\x00-\x1f\x7f]{1,1024}\z/u';
    private const int MAX_ARGUMENTS = 32;

    /**
     * @param array<array-key, mixed> $input
     *
     * @throws InvalidAssurancePlanException With fixed text that names the entry that is not accepted
     */
    public static function read(array $input): AssuranceSettings
    {
        self::known($input, ['profile', 'profiles'], 'assurance');
        $input += ['profile' => AssuranceProfile::Standard->value, 'profiles' => []];
        $default = AssuranceProfile::tryFrom(Decoded::string($input['profile']) ?? '');
        $profiles = Decoded::array($input['profiles']);
        if (! $default instanceof AssuranceProfile || null === $profiles) {
            throw InvalidAssurancePlanException::invalidProfileSettings();
        }
        $names = array_map(static fn(AssuranceProfile $profile): string => $profile->value, AssuranceProfile::cases());
        self::known($profiles, $names, 'assurance.profiles');
        $profiles += array_fill_keys($names, []);
        $changes = [];
        foreach ($names as $name) {
            $changes[$name] = self::changes($profiles[$name], 'assurance.profiles.' . $name);
        }

        return new AssuranceSettings($default, $changes);
    }

    /** @return array<string, ControlChange> By control */
    private static function changes(mixed $value, string $path): array
    {
        $entries = Decoded::array($value) ?? throw InvalidAssurancePlanException::invalidControlMap($path);
        self::known($entries, array_map(static fn(AssuranceControl $control): string => $control->value, AssuranceControl::cases()), $path);
        $changes = [];
        foreach (array_keys($entries) as $id) {
            $changes[(string) $id] = self::change($entries[$id], $path . '.' . $id);
        }

        return $changes;
    }

    private static function change(mixed $value, string $path): ControlChange
    {
        if (\is_bool($value)) {
            return new ControlChange(selected: $value);
        }
        $entry = Decoded::array($value) ?? throw InvalidAssurancePlanException::invalidControlSwitch($path);
        self::known($entry, ['required', 'arguments'], $path);

        return new ControlChange(
            required: \array_key_exists('required', $entry) ? Decoded::bool($entry['required']) ?? throw InvalidAssurancePlanException::invalidRequiredFlag($path . '.required') : null,
            arguments: \array_key_exists('arguments', $entry) ? self::arguments($entry['arguments'], $path . '.arguments') : [],
        );
    }

    /** @return list<string> */
    private static function arguments(mixed $value, string $path): array
    {
        $entries = Decoded::array($value);
        if (null === $entries || ! array_is_list($entries) || \count($entries) > self::MAX_ARGUMENTS) {
            throw InvalidAssurancePlanException::invalidArgumentList($path);
        }
        $arguments = Decoded::stringList($entries);
        if (null === $arguments || ! array_all($arguments, static fn(string $argument): bool => 1 === preg_match(self::ARGUMENT, $argument))) {
            throw InvalidAssurancePlanException::invalidArgument($path);
        }

        return $arguments;
    }

    /**
     * @param array<array-key, mixed> $entries
     * @param list<string>            $names
     */
    private static function known(array $entries, array $names, string $path): void
    {
        // The key is project text: it is named by its position, never repeated.
        if ([] !== array_diff_key($entries, array_flip($names))) {
            throw InvalidAssurancePlanException::unknownEntry($path);
        }
    }
}
