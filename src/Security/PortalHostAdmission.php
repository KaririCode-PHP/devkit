<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use JsonException;
use KaririCode\Devkit\Core\Decoded;
use KaririCode\Devkit\Exception\InvalidTrustedPolicyException;
use stdClass;

/** Protected host adapter for §17.7. The request digest must arrive over an authenticated channel. */
final readonly class PortalHostAdmission
{
    private const int MAX_DOCUMENT_BYTES = 65_536;
    private const int MAX_REPORT_BYTES = 16_777_216;
    private const int MAX_ACQUISITION_BYTES = 8_388_608;
    private const array SCOPE_KEYS = ['schema_version', 'repository', 'pristine', 'built', 'revision', 'tree', 'run_id', 'policy_sha256', 'registry_sha256', 'tools'];
    private const array BUILD_KEYS = [...self::SCOPE_KEYS, 'repeat', 'context_sha256', 'verifier', 'arguments', 'environment', 'timeout_ms', 'output_bytes', 'plan_sha256'];
    private const array DEPENDENCY_KEYS = [...self::SCOPE_KEYS, 'dependency_checkout', 'verifier', 'driver', 'driver_sha256', 'configuration', 'configuration_sha256', 'evidence_directory', 'toolchain_manifest_sha256', 'toolchain_lock_sha256', 'environment', 'timeout_ms', 'output_bytes', 'plan_sha256'];
    private const array REVIEW_KEYS = [...self::SCOPE_KEYS, 'control', 'verifier', 'arguments', 'environment', 'timeout_ms', 'output_bytes', 'plan_sha256'];
    private const array PRE_KEYS = ['schema_version', 'repository', 'pristine', 'built', 'revision', 'tree', 'run_id', 'policy_sha256', 'registry_sha256', 'applicability_sha256', 'expected_set_sha256', 'tools', 'records'];
    private const array ACQUISITION_KEYS = ['prior_decision_sha256', 'published', 'acquisition_sha256'];
    private const array POST_KEYS = [...self::ACQUISITION_KEYS, 'publication_record_sha256'];

    public function prepare(string $requestPath, string $expectedDigest): PortalAdmissionDecision
    {
        return $this->evaluate($requestPath, $expectedDigest, false);
    }

    public function complete(string $requestPath, string $expectedDigest): PortalAdmissionDecision
    {
        return $this->evaluate($requestPath, $expectedDigest, true);
    }

    /** Produce the post-promotion byte report before a separate record is authenticated. */
    public function publicationReport(string $requestPath, string $expectedDigest): string
    {
        $data = self::request($requestPath, $expectedDigest, [...self::PRE_KEYS, ...self::ACQUISITION_KEYS]);
        $directory = \dirname($requestPath);
        [, $scope, $context, $tools] = $this->context($data, $directory);
        $evidence = $this->promotionEvidence($data, $directory, $context);

        return new PortalAdmissionGate()->publicationReport($scope, $context, $tools, new PortalAcquiredPublication($evidence, self::field($data, 'prior_decision_sha256'), $this->acquisition($data, $directory)));
    }

    /** Returns only a recomputed scope report, never an authenticated record or admission decision. */
    public function scopeReport(string $requestPath, string $expectedDigest): string
    {
        $data = self::request($requestPath, $expectedDigest, self::SCOPE_KEYS);
        [$sourceScope, $scope, $context, $tools] = $this->context($data, \dirname($requestPath));
        $context->source->verifyAfterBuild($scope, $tools['git']);

        return new PortalScopeVerifier()->verify($sourceScope, $context, $tools, $scope->output);
    }

    /** Executes only the independently pinned review plan; never authenticates a result. */
    public function reviewReport(string $requestPath, string $expectedDigest): string
    {
        $data = self::request($requestPath, $expectedDigest, self::REVIEW_KEYS);
        [, $scope, $context, $tools] = $this->context($data, \dirname($requestPath));
        [$arguments, $environment, $budget] = self::execution($data);
        $plan = new PortalReviewPlan(self::field($data, 'control'), self::field($data, 'verifier'), $arguments, $environment, $budget);

        return new PortalReviewVerifier($plan, self::field($data, 'plan_sha256'))->verify($scope, $context, $tools);
    }

    /** Repeats the build in a third isolated checkout, matching the independently measured artifact. */
    public function buildReport(string $requestPath, string $expectedDigest): string
    {
        $data = self::request($requestPath, $expectedDigest, self::BUILD_KEYS);
        $directory = \dirname($requestPath);
        [$pristine, $built, $context, $tools] = $this->context($data, $directory);
        if (! hash_equals($context->digest, self::field($data, 'context_sha256'))) {
            throw InvalidTrustedPolicyException::invalidProperty();
        }
        $repeat = $this->independentScope($data, $directory, $tools, 'repeat');
        [$arguments, $environment, $budget] = self::execution($data);
        $plan = new PortalBuildPlan(self::field($data, 'verifier'), $arguments, $environment, $budget);
        $context->source->verifyAfterBuild($built, $tools['git']);
        $report = new PortalBuildVerifier($plan, self::field($data, 'plan_sha256'))->verify($repeat, $context, $tools);
        $context->source->verifyAfterBuild($built, $tools['git']);
        new PortalScopeVerifier()->verify($pristine, $context, $tools, $built->output);

        return $report;
    }

    /** Runs the independently pinned dependency driver in an isolated pristine checkout. */
    public function dependencyReport(string $requestPath, string $expectedDigest): string
    {
        $data = self::request($requestPath, $expectedDigest, self::DEPENDENCY_KEYS);
        $directory = \dirname($requestPath);
        [$pristine, $built, $context, $tools] = $this->context($data, $directory);
        $dependencyScope = $this->independentScope($data, $directory, $tools, 'dependency_checkout');
        [$environment, $budget] = self::executionSettings($data);
        $plan = $this->dependencyPlan($data, $budget);
        $context->source->verifyAfterBuild($built, $tools['git']);
        $report = new PortalDependencyVerifier($plan, self::field($data, 'plan_sha256'))->verify($dependencyScope, $context, $tools, $environment);
        $context->source->verifyAfterBuild($built, $tools['git']);
        new PortalScopeVerifier()->verify($pristine, $context, $tools, $built->output);

        return $report;
    }

    /** @param array<string, mixed> $data */
    private function dependencyPlan(array $data, ExecutionBudget $budget): PortalDependencyPlan
    {
        $driver = self::field($data, 'driver');
        $configuration = self::field($data, 'configuration');
        $evidence = self::field($data, 'evidence_directory');
        foreach ([self::field($data, 'pristine'), self::field($data, 'built'), self::field($data, 'dependency_checkout')] as $checkout) {
            foreach ([$driver, $configuration, $evidence] as $path) {
                if (self::inside($path, $checkout) || self::inside($checkout, $path)) {
                    throw InvalidTrustedPolicyException::invalidProperty();
                }
            }
        }

        return new PortalDependencyPlan(
            self::field($data, 'verifier'),
            $driver,
            self::field($data, 'driver_sha256'),
            $configuration,
            self::field($data, 'configuration_sha256'),
            $evidence,
            self::field($data, 'toolchain_manifest_sha256'),
            self::field($data, 'toolchain_lock_sha256'),
            $budget,
        );
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, string> $tools
     */
    private function independentScope(array $data, string $directory, array $tools, string $field): PortalScope
    {
        $repeat = self::field($data, $field);
        $this->verifySeparateDirectory($repeat, [self::field($data, 'pristine'), self::field($data, 'built'), $directory]);
        foreach ($tools as $path) {
            if (self::inside($path, $repeat)) {
                throw InvalidTrustedPolicyException::invalidProperty();
            }
        }

        return PortalScope::resolve(self::read($directory . '/policy.json', self::MAX_DOCUMENT_BYTES), self::field($data, 'policy_sha256'), $repeat, self::field($data, 'repository'));
    }

    /**
     * @param array<string, mixed> $data
     * @return array{list<string>, array<string, string>, ExecutionBudget}
     */
    private static function execution(array $data): array
    {
        $arguments = Decoded::stringList($data['arguments']);
        if (null === $arguments) {
            throw InvalidTrustedPolicyException::invalidProperty();
        }
        [$environment, $budget] = self::executionSettings($data);

        return [$arguments, $environment, $budget];
    }

    /**
     * @param array<string, mixed> $data
     * @return array{array<string, string>, ExecutionBudget}
     */
    private static function executionSettings(array $data): array
    {
        $environment = Decoded::stringMap($data['environment']) ?? throw InvalidTrustedPolicyException::invalidProperty();
        $timeout = Decoded::int($data['timeout_ms']) ?? throw InvalidTrustedPolicyException::invalidProperty();
        $output = Decoded::int($data['output_bytes']) ?? throw InvalidTrustedPolicyException::invalidProperty();

        return [$environment, new ExecutionBudget($timeout, $output)];
    }

    private function evaluate(string $requestPath, string $expectedDigest, bool $postPromotion): PortalAdmissionDecision
    {
        $data = self::request($requestPath, $expectedDigest, $postPromotion ? [...self::PRE_KEYS, ...self::POST_KEYS] : self::PRE_KEYS);
        $directory = \dirname($requestPath);
        [, $scope, $context, $tools] = $this->context($data, $directory);
        $evidence = $this->promotionEvidence($data, $directory, $context);

        $gate = new PortalAdmissionGate();
        if (! $postPromotion) {
            return $gate->prepare($scope, $context, $tools, $evidence);
        }

        return $gate->complete($scope, $context, $tools, $this->postEvidence($data, $directory, $evidence));
    }

    /** @param array<string, mixed> $data */
    private function promotionEvidence(array $data, string $directory, PortalEvidenceContext $context): PortalPromotionEvidence
    {
        $applicability = PortalApplicability::load($context, self::read($directory . '/applicability.json', self::MAX_DOCUMENT_BYTES), self::field($data, 'applicability_sha256'));

        return new PortalPromotionEvidence($this->controls($context, $data, $directory), self::field($data, 'expected_set_sha256'), $applicability);
    }

    /**
     * @param array<string, mixed> $data
     * @return array{PortalScope, PortalScope, PortalEvidenceContext, array<string, string>}
     */
    private function context(array $data, string $directory): array
    {
        $pristine = self::field($data, 'pristine');
        $built = self::field($data, 'built');
        $this->verifyBoundaries($pristine, $built, $directory);
        $repository = self::field($data, 'repository');
        $policy = self::read($directory . '/policy.json', self::MAX_DOCUMENT_BYTES);
        $pin = self::field($data, 'policy_sha256');
        $sourceScope = PortalScope::resolve($policy, $pin, $pristine, $repository);
        $scope = PortalScope::resolve($policy, $pin, $built, $repository);
        $tools = Decoded::stringMap($data['tools'] ?? null);
        if (null === $tools || ! isset($tools['git'])) {
            throw InvalidTrustedPolicyException::invalidProperty();
        }
        foreach ($tools as $path) {
            if (self::inside($path, $pristine) || self::inside($path, $built)) {
                throw InvalidTrustedPolicyException::invalidProperty();
            }
        }
        new PortalScopeVerifier()->verifyTools($scope, $tools);
        $source = PortalInventory::capture($sourceScope, self::field($data, 'revision'), self::field($data, 'tree'), $tools['git']);
        $registry = PortalVerifierRegistry::load($scope, self::read($directory . '/registry.json', self::MAX_DOCUMENT_BYTES), self::field($data, 'registry_sha256'));
        $context = PortalEvidenceContext::bind($source, PortalOutputInventory::capture($scope, $source), $registry, self::field($data, 'run_id'));

        return [$sourceScope, $scope, $context, $tools];
    }

    /**
     * @param list<string> $keys
     * @return array<string, mixed>
     */
    private static function request(string $path, string $expectedDigest, array $keys): array
    {
        $request = self::read($path, self::MAX_DOCUMENT_BYTES);
        if (! hash_equals($expectedDigest, hash('sha256', $request))) {
            throw InvalidTrustedPolicyException::ownerDocumentIntegrityFailed();
        }

        return self::decode($request, $keys);
    }

    /** @param array<string, mixed> $data */
    private function postEvidence(array $data, string $directory, PortalPromotionEvidence $pre): PortalPostPromotionEvidence
    {
        $acquisition = $this->acquisition($data, $directory);
        $publication = new PortalControlEvidence(
            self::read($directory . '/publication.post.record.json', self::MAX_DOCUMENT_BYTES),
            self::field($data, 'publication_record_sha256'),
            self::read($directory . '/publication.post.report.json', self::MAX_REPORT_BYTES),
        );

        return new PortalPostPromotionEvidence($pre, self::field($data, 'prior_decision_sha256'), $acquisition, $publication);
    }

    /** @param array<string, mixed> $data */
    private function acquisition(array $data, string $directory): PortalAcquisitionReceipt
    {
        $published = self::field($data, 'published');
        $this->verifySeparateDirectory($published, [self::field($data, 'pristine'), self::field($data, 'built'), $directory]);

        return new PortalAcquisitionReceipt(
            $published,
            self::read($directory . '/acquisition.receipt', self::MAX_ACQUISITION_BYTES),
            self::field($data, 'acquisition_sha256'),
        );
    }

    /** @param list<string> $protected */
    private function verifySeparateDirectory(string $directory, array $protected): void
    {
        if ('/' === $directory || ! is_dir($directory) || realpath($directory) !== $directory) {
            throw InvalidTrustedPolicyException::invalidProperty();
        }
        foreach ($protected as $path) {
            if (self::inside($directory, $path) || self::inside($path, $directory)) {
                throw InvalidTrustedPolicyException::invalidProperty();
            }
        }
    }

    /**
     * @param list<string> $keys
     * @return array<string, mixed>
     */
    private static function decode(string $bytes, array $keys): array
    {
        try {
            $value = Decoded::object(json_decode($bytes, false, 16, JSON_THROW_ON_ERROR));
            $canonical = json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
            $data = Decoded::map(json_decode($bytes, true, 16, JSON_THROW_ON_ERROR));
        } catch (JsonException $failure) {
            throw InvalidTrustedPolicyException::invalidJson($failure);
        }
        if (null === $data || ! hash_equals($bytes, $canonical)
            || '1.0' !== ($data['schema_version'] ?? null)
            || $keys !== array_keys($data)) {
            throw InvalidTrustedPolicyException::invalidDocument();
        }

        self::verifyExecutionShape($value, $keys);

        return $data;
    }

    /** @param list<string> $keys */
    private static function verifyExecutionShape(?stdClass $value, array $keys): void
    {
        if (! \in_array($keys, [self::REVIEW_KEYS, self::BUILD_KEYS, self::DEPENDENCY_KEYS], true)) {
            return;
        }
        if (! $value instanceof stdClass || ! Decoded::object($value->environment ?? null) instanceof stdClass
            || (self::DEPENDENCY_KEYS !== $keys && ! \is_array($value->arguments ?? null))) {
            throw InvalidTrustedPolicyException::invalidDocument();
        }
    }

    /** @param array<string, mixed> $data */
    private static function field(array $data, string $name): string
    {
        return Decoded::string($data[$name] ?? null) ?? throw InvalidTrustedPolicyException::invalidProperty();
    }

    private function verifyBoundaries(string $pristine, string $built, string $directory): void
    {
        foreach ([$pristine, $built, $directory] as $path) {
            if ('/' === $path || '' === $path || ! is_dir($path) || realpath($path) !== $path) {
                throw InvalidTrustedPolicyException::invalidProperty();
            }
        }
        if (self::inside($pristine, $built) || self::inside($built, $pristine)
            || self::inside($directory, $pristine) || self::inside($directory, $built)) {
            throw InvalidTrustedPolicyException::invalidProperty();
        }
    }

    private static function inside(string $path, string $root): bool
    {
        return $root === $path || str_starts_with($path, $root . '/');
    }

    /**
     * @param array<string, mixed> $data
     * @return list<PortalControlEvidence>
     */
    private function controls(PortalEvidenceContext $context, array $data, string $directory): array
    {
        $pins = Decoded::stringMap($data['records'] ?? null);
        if (null === $pins || [] !== array_diff_key($context->registry->bindings, $pins)
            || [] !== array_diff_key($pins, $context->registry->bindings)) {
            throw InvalidTrustedPolicyException::invalidProperty();
        }
        $controls = [];
        foreach ($pins as $control => $pin) {
            $record = self::read($directory . '/' . $control . '.record.json', self::MAX_DOCUMENT_BYTES);
            $report = self::read($directory . '/' . $control . '.report.json', self::MAX_REPORT_BYTES);
            $evidence = new PortalControlEvidence($record, $pin, $report);
            if ($control !== $evidence->verify($context)->control) {
                throw InvalidTrustedPolicyException::invalidProperty();
            }
            $controls[] = $evidence;
        }

        return $controls;
    }

    /** @param int<0, max> $limit */
    private static function read(string $path, int $limit): string
    {
        clearstatcache(true);
        $status = @lstat($path);
        if (false === $status || 0o100000 !== ($status['mode'] & 0o170000) || 1 !== $status['nlink']
            || realpath($path) !== $path || ! DocumentFile::fits($limit, 4)) {
            throw InvalidTrustedPolicyException::invalidProperty();
        }

        return DocumentFile::read($path, $limit) ?? throw InvalidTrustedPolicyException::invalidDocument();
    }
}
