<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Security;

use ArrayObject;
use Closure;
use InvalidArgumentException;
use KaririCode\Devkit\Exception\InvalidSecurityAdapterRegistrationException;
use KaririCode\Devkit\Security\BoundedResult;
use KaririCode\Devkit\Security\DeclaredContext;
use KaririCode\Devkit\Security\ExecutionPlan;
use KaririCode\Devkit\Security\PolicyOutcome;
use KaririCode\Devkit\Security\ProviderScanReport;
use KaririCode\Devkit\Security\ScannedSource;
use KaririCode\Devkit\Security\ScanResult;
use KaririCode\Devkit\Security\ScanStatus;
use KaririCode\Devkit\Security\SecurityConfiguration;
use KaririCode\Devkit\Security\SecurityEvidence;
use KaririCode\Devkit\Security\SecurityFinding;
use KaririCode\Devkit\Security\SecurityFindingReader;
use KaririCode\Devkit\Security\SecurityFindingRecord;
use KaririCode\Devkit\Security\SecurityOrchestrator;
use KaririCode\Devkit\Security\SecurityPolicy;
use KaririCode\Devkit\Security\SecurityPolicyReader;
use KaririCode\Devkit\Security\SecurityProviderAdapter;
use KaririCode\Devkit\ValueObject\GitRevision;
use KaririCode\Devkit\ValueObject\Sha256;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(SecurityOrchestrator::class)]
#[CoversClass(ExecutionPlan::class)]
#[CoversClass(ScanResult::class)]
#[CoversClass(InvalidSecurityAdapterRegistrationException::class)]
final class SecurityOrchestratorTest extends TestCase
{
    private const string REVISION = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
    private const string SOURCE = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';

    private function php(): string
    {
        $path = realpath(PHP_BINARY);
        $this->assertIsString($path);

        return $path;
    }

    /** @param array<string, array{0?: string, 1?: int, 2?: int}> $providers Digest, timeout and output budget by provider id */
    private function configuration(array $providers = ['fixture' => []]): SecurityConfiguration
    {
        $entries = [];
        foreach ($providers as $id => $pin) {
            $entries[] = [
                'id' => $id, 'version' => '1.0', 'path' => $this->php(), 'sha256' => $pin[0] ?? (string) hash_file('sha256', $this->php()),
                'timeout_ms' => $pin[1] ?? 10_000, 'output_bytes' => $pin[2] ?? 4096,
            ];
        }

        return SecurityConfiguration::fromJson(json_encode(['schema_version' => '1.0', 'required' => array_keys($providers), 'providers' => $entries], JSON_THROW_ON_ERROR));
    }

    private function policy(): SecurityPolicy
    {
        return SecurityPolicyReader::read(['schema_version' => '1.0', 'minimum_blocking_severity' => 'high']);
    }

    /**
     * @param array<array-key, mixed>|null $arguments Arguments to return; null makes arguments() throw
     * @param (Closure(BoundedResult): list<SecurityFinding>)|null $normalize
     * @param ArrayObject<int, string>|null $log Receives the id of each adapter asked for its arguments
     */
    private function adapter(string $id = 'fixture', ?array $arguments = ['-n', '-r', 'echo "[]";'], ?Closure $normalize = null, ?ArrayObject $log = null): SecurityProviderAdapter
    {
        return new readonly class ($id, $arguments, $normalize, $log) implements SecurityProviderAdapter {
            /**
             * @param array<array-key, mixed>|null $arguments
             * @param (Closure(BoundedResult): list<SecurityFinding>)|null $normalize
             * @param ArrayObject<int, string>|null $log
             */
            public function __construct(private string $provider, private ?array $arguments, private ?Closure $normalize, private ?ArrayObject $log) {}

            public function id(): string
            {
                return $this->provider;
            }

            public function arguments(): array
            {
                $this->log?->append($this->provider);
                if (null === $this->arguments) {
                    throw new RuntimeException('The adapter refuses its target.');
                }

                return $this->arguments;
            }

            public function normalize(BoundedResult $result): array
            {
                return $this->normalize instanceof Closure ? ($this->normalize)($result) : [];
            }
        };
    }

    /**
     * @param list<mixed> $adapters
     * @param array<string, string> $environment
     */
    private function runPlan(array $adapters, ?SecurityConfiguration $configuration = null, string $directory = __DIR__, array $environment = []): ScanResult
    {
        return new SecurityOrchestrator()->run($configuration ?? $this->configuration(), $this->policy(), new ScannedSource(GitRevision::from(self::REVISION), Sha256::from(self::SOURCE), false), new ExecutionPlan($directory, $adapters, $environment));
    }

    #[Test]
    public function namesTheFirstCheckAnExecutionPlanFails(): void
    {
        $twoProviders = $this->configuration(['fixture' => [], 'other' => []]);
        $cases = [
            [fn(): ScanResult => $this->runPlan([$this->adapter()], directory: 'tests'), 'Invalid security execution plan.'],
            [fn(): ScanResult => $this->runPlan([$this->adapter()], directory: __DIR__ . '/'), 'Invalid security execution plan.'],
            [fn(): ScanResult => $this->runPlan([$this->adapter()], directory: __DIR__ . '/../Security'), 'Invalid security execution plan.'],
            [fn(): ScanResult => $this->runPlan([$this->adapter()], directory: __FILE__), 'Invalid security execution plan.'],
            [fn(): ScanResult => $this->runPlan([$this->adapter()], directory: __DIR__ . '/missing'), 'Invalid security execution plan.'],
            [fn(): ScanResult => $this->runPlan([1 => $this->adapter()]), 'Invalid security execution plan.'],
            [fn(): ScanResult => $this->runPlan(array_fill(0, 65, $this->adapter())), 'Invalid security execution plan.'],
            [fn(): ScanResult => $this->runPlan(['adapter', $this->adapter('unknown')], directory: 'tests'), 'Invalid security execution plan.'],
            [fn(): ScanResult => $this->runPlan(['adapter']), 'Invalid security adapter.'],
            [fn(): ScanResult => $this->runPlan([$this->adapter(), 'adapter']), 'Invalid security adapter.'],
            [fn(): ScanResult => $this->runPlan(['adapter', $this->adapter('unknown')]), 'Invalid security adapter.'],
            [fn(): ScanResult => $this->runPlan([$this->adapter('unknown')]), 'Unknown or duplicate security adapter.'],
            [fn(): ScanResult => $this->runPlan([$this->adapter(), $this->adapter()]), 'Unknown or duplicate security adapter.'],
            [fn(): ScanResult => $this->runPlan([$this->adapter(), $this->adapter('other'), $this->adapter()], $twoProviders), 'Unknown or duplicate security adapter.'],
            [fn(): ScanResult => $this->runPlan([$this->adapter('unknown'), 'adapter']), 'Unknown or duplicate security adapter.'],
        ];
        foreach ($cases as $i => [$run, $message]) {
            try {
                $run();
                $this->fail('An invalid plan ran: case ' . $i);
            } catch (InvalidArgumentException $exception) {
                $this->assertSame($message, $exception->getMessage(), 'case ' . $i);
            }
        }
    }

    #[Test]
    public function runsEachProviderOnceInTheOrderOfItsId(): void
    {
        $log = new ArrayObject();
        $result = $this->runPlan([$this->adapter('zeta', log: $log), $this->adapter('alpha', log: $log), $this->adapter('mid', log: $log)], $this->configuration(['alpha' => [], 'mid' => [], 'zeta' => []]));

        $this->assertSame(['alpha', 'mid', 'zeta'], $log->getArrayCopy());
        $this->assertSame(PolicyOutcome::Passed, $result->decision->outcome());
        $this->assertMatchesRegularExpression('/\A[0-9a-f]{32}\z/', $result->runId->digits);
        $this->assertSame(hash('sha256', $result->evidence), $result->evidenceSha256->digits);
        $this->assertSame(['alpha', 'mid', 'zeta'], array_map(static fn(ProviderScanReport $report): string => $report->provider, $result->reports));
        $this->assertEquals(SecurityEvidence::reports($result->evidence), $result->reports);
        $this->assertEquals(new ScannedSource(GitRevision::from(self::REVISION), Sha256::from(self::SOURCE), false), $result->source);
        $this->assertEquals(new DeclaredContext($result->source, $result->runId), SecurityEvidence::declaredContext($result->evidence));
    }

    #[Test]
    public function recordsHowEachProviderEnded(): void
    {
        $pin = (string) hash_file('sha256', $this->php());
        $finding = static fn(BoundedResult $result): array => [SecurityFindingReader::read([
            'schema_version' => '1.0', 'provider' => 'complete', 'provider_version' => '1.0', 'provider_sha256' => $pin,
            'rule' => 'rule-' . trim($result->stdout), 'category' => 'sast', 'subject_kind' => 'source', 'subject' => 'src/File.php',
            'line' => 1, 'occurrence' => 'case-1', 'severity' => 'high', 'confidence' => 'low',
            'cwe' => null, 'cve' => null, 'cvss_tenths' => null, 'cvss_vector' => null,
        ])];
        $statuses = [
            'complete' => [['-n', '-r', 'echo "x"; exit(3);'], $finding, [], ScanStatus::Complete],
            'empty' => [['-n', '-r', 'echo "[]";'], null, [], ScanStatus::Complete],
            'list' => [[1 => '-n'], null, [], ScanStatus::Error],
            'nul' => [['-n', "-r\0"], null, [], ScanStatus::Error],
            'number' => [['-n', 7], null, [], ScanStatus::Error],
            'refused' => [null, null, [], ScanStatus::Error],
            'rejected' => [['-n', '-r', 'echo "[]";'], static fn(): array => throw new RuntimeException('secret text'), [], ScanStatus::Error],
            'overflow' => [['-n', '-r', 'echo str_repeat("x", 100);'], null, [2 => 16], ScanStatus::Error],
            'slow' => [['-n', '-r', 'usleep(3000000);'], null, [1 => 100], ScanStatus::Timeout],
            'unpinned' => [['-n', '-r', 'echo "[]";'], null, [0 => str_repeat('0', 64)], ScanStatus::Unavailable],
        ];
        $adapters = [];
        $providers = [];
        foreach ($statuses as $id => [$arguments, $normalize, $pin]) {
            $adapters[] = $this->adapter($id, $arguments, $normalize);
            $providers[$id] = $pin;
        }
        $result = $this->runPlan($adapters, $this->configuration($providers));

        $reports = $result->reports;
        $ids = array_keys($statuses);
        sort($ids, SORT_STRING);
        $this->assertSame($ids, array_map(static fn(ProviderScanReport $report): string => $report->provider, $reports));
        foreach ($reports as $report) {
            $this->assertSame($statuses[$report->provider][3], $report->status, $report->provider);
            $this->assertSame('complete' === $report->provider ? 1 : 0, \count($report->findings), $report->provider);
        }
        $this->assertSame('rule-x', SecurityFindingRecord::fields($reports[0]->findings[0])['rule']);
        $this->assertSame(PolicyOutcome::Incomplete, $result->decision->outcome());
        $this->assertStringNotContainsString('secret text', $result->evidence);
    }

    #[Test]
    public function givesEachProviderOnlyTheEnvironmentOfThePlan(): void
    {
        $code = 'echo json_encode(getenv());';
        $seen = new ArrayObject();
        $normalize = static function (BoundedResult $result) use ($seen): array {
            $seen->append($result->stdout);

            return [];
        };
        $this->runPlan([$this->adapter(arguments: ['-n', '-r', $code], normalize: $normalize)], environment: ['KCODE_PLAN' => 'yes']);
        $this->runPlan([$this->adapter(arguments: ['-n', '-r', $code], normalize: $normalize)]);

        $this->assertSame([['KCODE_PLAN' => 'yes'], []], array_map(static fn(string $output): mixed => json_decode($output, true, 4, JSON_THROW_ON_ERROR), $seen->getArrayCopy()));
    }
}
