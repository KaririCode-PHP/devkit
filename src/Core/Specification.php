<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use const JSON_THROW_ON_ERROR;

use JsonException;
use KaririCode\Devkit\Exception\BundledSpecificationException;
use KaririCode\Devkit\ValueObject\GitRevision;
use KaririCode\Devkit\ValueObject\Sha256;

/**
 * Gives kcode the rules of the KaririCode Specification that this build checks against.
 *
 * The specification repository generates manifest.json from its own text. kcode bundles that file byte for byte, at the
 * commit that pin.json names, in resources/specification/, and keeps no copy of the text and no rule of its own: the
 * complexity budgets, the declarations of a component, the quality gate and the performance rules with the defaults of
 * the instruction gate come from the manifest. The manifest is checked against the SHA-256 of its pin before anything
 * reads it, and a manifest that differs from its pin, or that lacks a rule kcode reads, stops the command.
 *
 * @internal
 */
final readonly class Specification
{
    /** Where the manifest and its pin are bundled. */
    public const string DIRECTORY = __DIR__ . '/../../resources/specification';

    /** The deepest nesting that is decoded. */
    private const int MAX_DEPTH = 64;

    /** The digits of a revision that a person reads, as Git shortens it. */
    private const int SHORT_REVISION = 7;

    /**
     * @param array<int, string>       $arfaLevels              ARFA level number => level name
     * @param list<int>                $asvsLevels              The ASVS levels a component may declare
     * @param list<string>             $requiredDeclarations    Paths under the declaration key, such as `arfa.level`
     * @param list<string>             $recommendedDeclarations Paths under the declaration key, such as `spec`
     * @param non-empty-list<string>   $csRuleSets              The PHP-CS-Fixer set the gate names, then the names it accepts in its place
     * @param list<string>             $phpunitFlags            The `phpunit.xml` attributes the gate requires to be true
     * @param SpecificationPerformance $performance             The algorithmic cost and the instruction gate
     */
    private function __construct(
        public string $repository,
        public GitRevision $revision,
        public string $version,
        public string $status,
        public string $arfaVersion,
        public array $arfaLevels,
        public array $asvsLevels,
        public ?SpecificationAsvsMinimums $asvsMinimums,
        public string $declarationKey,
        public array $requiredDeclarations,
        public array $recommendedDeclarations,
        public string $phpstanLevel,
        public bool $phpstanBaseline,
        public int $psalmErrorLevel,
        public bool $psalmBaseline,
        public array $csRuleSets,
        public array $phpunitFlags,
        public SpecificationExitStatus $exitStatus,
        public SpecificationPerformance $performance,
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
        $digest = Sha256::tryFrom(self::need($pin->string('manifestSha256'), 'pin.json manifestSha256'));
        if (true !== $digest?->matches($manifest)) {
            throw BundledSpecificationException::pinMismatch();
        }

        $document = self::document($manifest, 'manifest.json');
        $kariricode = self::node(self::node($document, 'specifications'), 'kariricode', 'specifications.kariricode');
        $rules = self::node($document, 'rules');
        $declarations = self::node($rules, 'declarations', 'rules.declarations');
        $gate = self::node($rules, 'qualityGate', 'rules.qualityGate');
        $securityData = self::need(Decoded::array($rules->value('security')), 'rules.security');
        $security = self::node($rules, 'security', 'rules.security');
        $asvsLevels = self::integers($security->list('asvsLevels'), 'rules.security.asvsLevels');
        $phpstan = self::node($gate, 'phpstan', 'rules.qualityGate.phpstan');
        $psalm = self::node($gate, 'psalm', 'rules.qualityGate.psalm');
        $codeStyle = self::node($gate, 'phpCsFixer', 'rules.qualityGate.phpCsFixer');

        return new self(
            repository: self::need($pin->string('repository'), 'pin.json repository'),
            revision: self::need(GitRevision::tryFrom($pin->string('revision') ?? ''), 'pin.json revision'),
            version: self::need($kariricode->string('version'), 'specifications.kariricode.version'),
            status: self::need($kariricode->string('status'), 'specifications.kariricode.status'),
            arfaVersion: self::need($kariricode->string('arfa'), 'specifications.kariricode.arfa'),
            arfaLevels: self::levels($rules->list('arfaLevels')),
            asvsLevels: $asvsLevels,
            asvsMinimums: SpecificationAsvsMinimums::read($securityData, $asvsLevels),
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
            phpunitFlags: self::trueFlags(self::need(Decoded::array($gate->value('phpunit')), 'rules.qualityGate.phpunit')),
            exitStatus: self::exitStatus(self::node($security, 'exitStatus', 'rules.security.exitStatus')),
            performance: self::performance(self::node($rules, 'performance', 'rules.performance')),
            manifest: $manifest,
        );
    }

    /** The name of an ARFA level of the specification, or null when it defines no such level. */
    public function arfaLevel(int $level): ?string
    {
        return $this->arfaLevels[$level] ?? null;
    }

    /** The repository and pinned revision of the bundled manifest. */
    public function source(): string
    {
        return $this->repository . '@' . substr($this->revision->digits, 0, self::SHORT_REVISION);
    }

    private static function read(string $path): string
    {
        $bytes = is_file($path) ? @file_get_contents($path) : false;
        if (false === $bytes) {
            throw BundledSpecificationException::missingDocument(basename($path));
        }

        return $bytes;
    }

    private static function document(string $bytes, string $name): DocumentationJsonFields
    {
        try {
            $decoded = Decoded::array(json_decode($bytes, true, self::MAX_DEPTH, JSON_THROW_ON_ERROR));
        } catch (JsonException $failure) {
            throw BundledSpecificationException::invalidJson($name, $failure);
        }

        return self::need(null !== $decoded && ! array_is_list($decoded) ? new DocumentationJsonFields($decoded) : null, $name);
    }

    private static function node(DocumentationJsonFields $fields, string $key, ?string $path = null): DocumentationJsonFields
    {
        $value = Decoded::array($fields->value($key));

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
        return $value ?? throw BundledSpecificationException::invalidField($field);
    }

    private static function flag(mixed $value, string $field): bool
    {
        return \is_bool($value) ? $value : throw BundledSpecificationException::invalidField($field);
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

    private static function exitStatus(DocumentationJsonFields $status): SpecificationExitStatus
    {
        return new SpecificationExitStatus(
            passed: self::need($status->int('passed'), 'rules.security.exitStatus.passed'),
            failed: self::need($status->int('failed'), 'rules.security.exitStatus.failed'),
            incomplete: self::need($status->int('incomplete'), 'rules.security.exitStatus.incomplete'),
        );
    }

    /**
     * §13.3 and §13.4. A remedy's exponent must stay below the flagged form's, and the default tolerance
     * within its ceiling, or the manifest is refused as one that lacks the rule.
     */
    private static function performance(DocumentationJsonFields $performance): SpecificationPerformance
    {
        $cost = self::node($performance, 'algorithmicCost', 'rules.performance.algorithmicCost');
        $proof = self::node($cost, 'proof', 'rules.performance.algorithmicCost.proof');
        $gate = self::node($performance, 'instructionGate', 'rules.performance.instructionGate');
        $tolerance = self::node($gate, 'tolerance', 'rules.performance.instructionGate.tolerance');
        $quadratic = self::positive($proof->value('quadraticAtLeast'), 'rules.performance.algorithmicCost.proof.quadraticAtLeast');
        $linear = self::positive($proof->value('linearAtMost'), 'rules.performance.algorithmicCost.proof.linearAtMost');
        $ceiling = self::positive($tolerance->value('max'), 'rules.performance.instructionGate.tolerance.max');
        $default = self::positive($tolerance->value('default'), 'rules.performance.instructionGate.tolerance.default');
        $warmup = self::node($gate, 'steadyPass', 'rules.performance.instructionGate.steadyPass')->int('warmup');

        return new SpecificationPerformance(
            rules: self::ruleIds($cost->list('rules')),
            quadraticAtLeast: $quadratic,
            linearAtMost: self::need($linear < $quadratic ? $linear : null, 'rules.performance.algorithmicCost.proof.linearAtMost'),
            proofModes: self::names($proof->list('modes'), 'rules.performance.algorithmicCost.proof.modes'),
            modes: self::names($gate->list('modes'), 'rules.performance.instructionGate.modes'),
            defaultModes: self::names($gate->list('defaultModes'), 'rules.performance.instructionGate.defaultModes'),
            tolerance: self::need($default <= $ceiling ? $default : null, 'rules.performance.instructionGate.tolerance.default'),
            toleranceCeiling: $ceiling,
            warmup: self::need(null !== $warmup && $warmup >= 0 ? $warmup : null, 'rules.performance.instructionGate.steadyPass.warmup'),
            auditCommand: self::need($cost->string('command'), 'rules.performance.algorithmicCost.command'),
            auditBaselineSetting: self::need(self::node($cost, 'baseline', 'rules.performance.algorithmicCost.baseline')->string('setting'), 'rules.performance.algorithmicCost.baseline.setting'),
            gateCommand: self::need($gate->string('command'), 'rules.performance.instructionGate.command'),
            benchmarksSetting: self::need($gate->string('benchmarks'), 'rules.performance.instructionGate.benchmarks'),
        );
    }

    /** A number above 0, written in the manifest as an integer or a fraction. */
    private static function positive(mixed $value, string $field): float
    {
        return self::need((\is_int($value) || \is_float($value)) && $value > 0 ? (float) $value : null, $field);
    }

    /**
     * @param list<mixed>|null $values
     *
     * @return non-empty-list<string>
     */
    private static function names(?array $values, string $field): array
    {
        $names = self::strings($values, $field);

        return self::need([] === $names ? null : $names, $field);
    }

    /**
     * The identifiers of the rules of §13.3, in the order of the manifest.
     *
     * @param list<mixed>|null $rules
     *
     * @return non-empty-list<string>
     */
    private static function ruleIds(?array $rules): array
    {
        $field = 'rules.performance.algorithmicCost.rules';
        $ids = [];
        foreach (array_map(DocumentationJsonFields::of(...), self::need($rules, $field)) as $rule) {
            $ids[] = self::need($rule?->string('id'), $field);
        }

        return self::need([] === $ids ? null : $ids, $field);
    }
}
