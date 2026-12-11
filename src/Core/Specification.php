<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use const JSON_THROW_ON_ERROR;

use JsonException;
use RuntimeException;

/**
 * The KaririCode Specification that this build of kcode checks against.
 *
 * The specification repository generates manifest.json from its own text. kcode bundles that file byte
 * for byte, at the commit that pin.json names, in resources/specification/, and keeps no copy of the text
 * and no rule of its own: the complexity budgets, the declarations of a component and the quality gate
 * come from the manifest. The manifest is checked against the SHA-256 of its pin before anything reads
 * it, and a manifest that differs from its pin, or that lacks a rule kcode reads, stops the command.
 */
final readonly class Specification
{
    /** Where the manifest and its pin are bundled. */
    public const string DIRECTORY = __DIR__ . '/../../resources/specification';

    /**
     * @param array<int, string>                              $arfaLevels              ARFA level number => level name
     * @param list<int>                                       $asvsLevels              The ASVS levels a component may declare
     * @param list<string>                                    $requiredDeclarations    Paths under the declaration key, such as `arfa.level`
     * @param list<string>                                    $recommendedDeclarations Paths under the declaration key, such as `spec`
     * @param non-empty-list<string>                          $csRuleSets              The PHP-CS-Fixer set the gate names, then the names it accepts in its place
     * @param list<string>                                    $phpunitFlags            The `phpunit.xml` attributes the gate requires to be true
     * @param array{passed: int, failed: int, incomplete: int} $exitStatus              The exit status of each verdict
     */
    private function __construct(
        public string $repository,
        public string $revision,
        public string $version,
        public string $status,
        public string $arfaVersion,
        public array $arfaLevels,
        public array $asvsLevels,
        public string $declarationKey,
        public array $requiredDeclarations,
        public array $recommendedDeclarations,
        public string $phpstanLevel,
        public bool $phpstanBaseline,
        public int $psalmErrorLevel,
        public bool $psalmBaseline,
        public array $csRuleSets,
        public array $phpunitFlags,
        public array $exitStatus,
        public string $manifest,
    ) {}

    /** The specification bundled with this build of kcode. */
    public static function bundled(): self
    {
        return self::load(self::DIRECTORY);
    }

    /** The manifest and the pin of a directory, once the manifest matches the pin. */
    public static function load(string $directory): self
    {
        $pin = self::document(self::read($directory . '/pin.json'), 'pin.json');
        $manifest = self::read($directory . '/manifest.json');
        if (! hash_equals(self::need($pin->string('manifestSha256'), 'pin.json manifestSha256'), hash('sha256', $manifest))) {
            throw new RuntimeException('The bundled specification manifest does not match the SHA-256 of its pin.');
        }

        $document = self::document($manifest, 'manifest.json');
        $kariricode = self::node(self::node($document, 'specifications'), 'kariricode', 'specifications.kariricode');
        $rules = self::node($document, 'rules');
        $declarations = self::node($rules, 'declarations', 'rules.declarations');
        $gate = self::node($rules, 'qualityGate', 'rules.qualityGate');
        $security = self::node($rules, 'security', 'rules.security');
        $phpstan = self::node($gate, 'phpstan', 'rules.qualityGate.phpstan');
        $psalm = self::node($gate, 'psalm', 'rules.qualityGate.psalm');
        $codeStyle = self::node($gate, 'phpCsFixer', 'rules.qualityGate.phpCsFixer');

        return new self(
            repository: self::need($pin->string('repository'), 'pin.json repository'),
            revision: self::need($pin->string('revision'), 'pin.json revision'),
            version: self::need($kariricode->string('version'), 'specifications.kariricode.version'),
            status: self::need($kariricode->string('status'), 'specifications.kariricode.status'),
            arfaVersion: self::need($kariricode->string('arfa'), 'specifications.kariricode.arfa'),
            arfaLevels: self::levels($rules->list('arfaLevels')),
            asvsLevels: self::integers($security->list('asvsLevels'), 'rules.security.asvsLevels'),
            declarationKey: self::need($declarations->string('composerKey'), 'rules.declarations.composerKey'),
            requiredDeclarations: self::strings($declarations->list('required'), 'rules.declarations.required'),
            recommendedDeclarations: self::strings($declarations->list('recommended'), 'rules.declarations.recommended'),
            phpstanLevel: self::need($phpstan->string('level'), 'rules.qualityGate.phpstan.level'),
            phpstanBaseline: self::flag($phpstan->value('baseline'), 'rules.qualityGate.phpstan.baseline'),
            psalmErrorLevel: self::need($psalm->int('errorLevel'), 'rules.qualityGate.psalm.errorLevel'),
            psalmBaseline: self::flag($psalm->value('baseline'), 'rules.qualityGate.psalm.baseline'),
            csRuleSets: [
                self::need($codeStyle->string('ruleSet'), 'rules.qualityGate.phpCsFixer.ruleSet'),
                ...self::strings($codeStyle->list('acceptedAliases'), 'rules.qualityGate.phpCsFixer.acceptedAliases'),
            ],
            phpunitFlags: self::trueFlags(self::need($gate->array('phpunit'), 'rules.qualityGate.phpunit')),
            exitStatus: self::exitStatus(self::node($security, 'exitStatus', 'rules.security.exitStatus')),
            manifest: $manifest,
        );
    }

    /** The name of an ARFA level of the specification, or null when it defines no such level. */
    public function arfaLevel(int $level): ?string
    {
        return $this->arfaLevels[$level] ?? null;
    }

    /** `KaririCode-PHP/specification@3ba6023`: where the bundled manifest comes from. */
    public function source(): string
    {
        return $this->repository . '@' . substr($this->revision, 0, 7);
    }

    private static function read(string $path): string
    {
        $bytes = is_file($path) ? file_get_contents($path) : false;
        if (false === $bytes) {
            throw new RuntimeException('The bundled specification is missing ' . basename($path) . '.');
        }

        return $bytes;
    }

    private static function document(string $bytes, string $name): DocumentationJsonFields
    {
        try {
            $decoded = Decoded::array(json_decode($bytes, true, 64, JSON_THROW_ON_ERROR));
        } catch (JsonException) {
            throw new RuntimeException('The bundled specification ' . $name . ' is not valid JSON.');
        }

        return self::need(null !== $decoded && ! array_is_list($decoded) ? new DocumentationJsonFields($decoded) : null, $name);
    }

    private static function node(DocumentationJsonFields $fields, string $key, ?string $path = null): DocumentationJsonFields
    {
        $value = $fields->array($key);

        return self::need(null !== $value && ! array_is_list($value) ? new DocumentationJsonFields($value) : null, $path ?? $key);
    }

    /**
     * @template T
     *
     * @param T|null $value
     *
     * @return T
     */
    private static function need(mixed $value, string $field): mixed
    {
        return $value ?? throw new RuntimeException('The bundled specification has no valid ' . $field . '.');
    }

    private static function flag(mixed $value, string $field): bool
    {
        return \is_bool($value) ? $value : throw new RuntimeException('The bundled specification has no valid ' . $field . '.');
    }

    /**
     * @param list<mixed>|null $levels
     *
     * @return array<int, string>
     */
    private static function levels(?array $levels): array
    {
        $names = [];
        foreach (array_map(DocumentationJsonFields::of(...), self::need($levels, 'rules.arfaLevels')) as $level) {
            $names[self::need($level?->int('level'), 'rules.arfaLevels')] = self::need($level?->string('name'), 'rules.arfaLevels');
        }

        return self::need([] === $names ? null : $names, 'rules.arfaLevels');
    }

    /**
     * @param list<mixed>|null $values
     *
     * @return list<int>
     */
    private static function integers(?array $values, string $field): array
    {
        $values = self::need($values, $field);
        $integers = [];
        foreach (array_keys($values) as $index) {
            if (\is_int($values[$index])) {
                $integers[] = $values[$index];
            }
        }

        return self::need(\count($integers) === \count($values) && [] !== $integers ? $integers : null, $field);
    }

    /**
     * @param list<mixed>|null $values
     *
     * @return list<string>
     */
    private static function strings(?array $values, string $field): array
    {
        $strings = Decoded::strings(self::need($values, $field));

        return self::need(\count($strings) === \count($values ?? []) ? $strings : null, $field);
    }

    /**
     * The attributes the gate requires to be true, in the order of the manifest.
     *
     * @param array<array-key, mixed> $flags
     *
     * @return list<string>
     */
    private static function trueFlags(array $flags): array
    {
        $named = self::need(Decoded::map($flags), 'rules.qualityGate.phpunit');

        return array_keys(array_filter($named, static fn(mixed $value): bool => self::flag($value, 'rules.qualityGate.phpunit')));
    }

    /** @return array{passed: int, failed: int, incomplete: int} */
    private static function exitStatus(DocumentationJsonFields $status): array
    {
        return [
            'passed' => self::need($status->int('passed'), 'rules.security.exitStatus.passed'),
            'failed' => self::need($status->int('failed'), 'rules.security.exitStatus.failed'),
            'incomplete' => self::need($status->int('incomplete'), 'rules.security.exitStatus.incomplete'),
        ];
    }
}
