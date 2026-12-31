<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Integration;

use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;

use KaririCode\Devkit\Command\SecurityReleaseCommand;
use KaririCode\Devkit\Security\EvidenceContext;
use KaririCode\Devkit\Security\ProviderScanReport;
use KaririCode\Devkit\Security\ReportOrigin;
use KaririCode\Devkit\Security\RunId;
use KaririCode\Devkit\Security\ScannedSource;
use KaririCode\Devkit\Security\ScanStatus;
use KaririCode\Devkit\Security\SecurityConfiguration;
use KaririCode\Devkit\Security\SecurityEvidence;
use KaririCode\Devkit\Security\SecurityFinding;
use KaririCode\Devkit\Security\SecurityFindingReader;
use KaririCode\Devkit\Security\SecurityPolicyReader;
use KaririCode\Devkit\Tests\Integration\Support\KcodeTestCase;
use KaririCode\Devkit\Tests\Unit\Support\Versions;
use KaririCode\Devkit\ValueObject\GitRevision;
use KaririCode\Devkit\ValueObject\Sha256;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * CLI contract of `security:release` for a candidate made of a small artifact, the SBOM `kcode sbom`
 * writes for a project with clean locks, evidence built by the evidence writer, and a stand-in for the
 * GitHub CLI. What the real CLI verifies is covered by tests/supply-chain-real.php with --gh and --archive.
 */
#[CoversClass(SecurityReleaseCommand::class)]
final class SecurityReleaseCommandTest extends KcodeTestCase
{
    private const string REVISION = 'eb14bc4cb0cf759a6d22870cbfe545a08c69852e';
    private const string REPOSITORY = 'https://github.com/acme/shop';
    private const string SIGNER = self::REPOSITORY . '/.github/workflows/ci.yml@refs/heads/main';
    private const string RUN = self::REPOSITORY . '/actions/runs/48110666323/attempts/1';
    private const string INVALID = 'Invalid arguments; see kcode security:release --help.';
    private const string POLICY = '{"minimum_blocking_severity":"high","schema_version":"1.0"}';
    private const array PASSED = [
        'artifact-integrity' => 'passed sha256-match',
        'provenance' => 'passed verified',
        'security-scan' => 'passed no-blocking-findings',
        'dependency-inventory' => 'passed complete',
        'license-review' => 'reported all-identified',
    ];

    private string $candidate;
    private string $tool;
    private string $out;
    private string $digest;

    protected function setUp(): void
    {
        parent::setUp();
        if ('Linux' !== PHP_OS_FAMILY) {
            $this->markTestSkipped('Release admission supports Linux only.');
        }
        $sandbox = \dirname($this->projectRoot);
        $fixture = __DIR__ . '/../Fixtures/composer-audit/clean/';
        mkdir($this->projectRoot . '/.kcode', 0o700);
        foreach (['' => $this->projectRoot, '.kcode/' => $this->projectRoot] as $directory => $root) {
            copy($fixture . 'manifest.json', $root . '/' . $directory . 'composer.json');
            copy($fixture . 'lock.json', $root . '/' . $directory . 'composer.lock');
        }
        [$this->candidate, $this->tool, $this->out] = [$sandbox . '/candidate', $sandbox . '/tool', $sandbox . '/out'];
        foreach ([$this->candidate, $this->tool, $this->out] as $directory) {
            mkdir($directory, 0o700);
        }
        $result = $this->kcode(['sbom', $this->candidate . '/sbom.cdx.json'], environment: ['COMPOSER_ROOT_VERSION' => '1.4.0']);
        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);

        file_put_contents($this->candidate . '/kcode.phar', "<?php // release candidate\n");
        $this->digest = (string) hash_file('sha256', $this->candidate . '/kcode.phar');
        file_put_contents($this->candidate . '/kcode.phar.sha256', $this->digest . "  kcode.phar\n");
        file_put_contents($this->candidate . '/attestation.json', '{"mediaType":"application/vnd.dev.sigstore.bundle.v0.3+json"}');
        file_put_contents($this->candidate . '/policy.json', self::POLICY);
        $this->evidence(['composer-audit' => [], 'composer-audit-toolchain' => []]);

        // Arguments of `attestation verify`: $3 artifact, $5 repository, $7 bundle, $9 trust roots.
        file_put_contents($this->tool . '/gh', <<<'SH'
            #!/bin/sh
            here=$(dirname "$0")
            printf '%s\n' "$*" >> "$here/calls"
            echo 'TOOL-MARKER on stderr' >&2
            case "$1 $2" in
              'attestation trusted-root')
                if [ -f "$here/roots.status" ]; then echo 'TOOL-MARKER on stdout'; exit "$(cat "$here/roots.status")"; fi
                echo '{"mediaType":"application/vnd.dev.sigstore.trustedroot+json;version=0.1"}'
                ;;
              'attestation verify')
                cp "$7" "$here/$(basename "$7")"
                if [ -f "$here/verify.status" ]; then echo 'TOOL-MARKER on stdout'; exit "$(cat "$here/verify.status")"; fi
                cat "$here/verify.json"
                ;;
            esac
            exit 0

            SH);
        chmod($this->tool . '/gh', 0o700);
        $this->attest();
    }

    #[Test]
    public function printsItsUsageWithoutAProject(): void
    {
        foreach (['--help', '-h'] as $flag) {
            $result = $this->kcode(['security:release', $flag], \dirname($this->projectRoot));

            $this->assertSame(0, $result['exitCode']);
            $this->assertStringStartsWith('Usage: kcode security:release --artifact=<file> --checksum=<file> --provenance=<file> --gh=<file> --gh-sha256=<sha256>', $result['stdout']);
            $this->assertStringContainsString('It uses no GitHub token.', $result['stdout']);
            $this->assertStringContainsString('Exit codes: 0 admitted; 1 rejected: every control was evaluated and at least one failed; 2 incomplete:', $result['stdout']);
            $this->assertSame('', $result['stderr']);
        }
        $this->assertFileDoesNotExist($this->tool . '/calls');
    }

    #[Test]
    public function isListedNextToTheOtherSecurityCommands(): void
    {
        $listing = (string) preg_replace('/\x1b\[[0-9;]*m/', '', $this->kcode(['--help'])['stdout']);

        $this->assertMatchesRegularExpression('/^  security:dependencies +[A-Z].*\n  security:release +Release admission of a built artifact/m', $listing);
    }

    #[Test]
    public function admitsACandidateFromOutsideAProjectAndRecordsTheAdmission(): void
    {
        $result = $this->release(['json' => $this->out . '/admission.json'], directory: \dirname($this->projectRoot));

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertSame('', $result['stderr']);
        $evidence = hash_file('sha256', $this->candidate . '/evidence.json');
        $sbom = hash_file('sha256', $this->candidate . '/sbom.cdx.json');
        $this->assertStringStartsWith(
            "Release admission of kcode.phar\n"
            . \sprintf("Artifact: SHA-256 %s, 27 bytes.\n", $this->digest)
            . \sprintf("Expected: acme/shop at revision %s on refs/heads/main, built by .github/workflows/ci.yml.\n", self::REVISION)
            . \sprintf("Attested: revision %s on refs/heads/main, signed by %s, run %s.\n", self::REVISION, self::SIGNER, self::RUN)
            . \sprintf("Evidence: SHA-256 %s, 0 finding(s), 0 blocking.\n", $evidence)
            . \sprintf("Inventory: kcode-fixture/clean 1.4.0, 1 package(s), toolchain inventoried; SBOM SHA-256 %s.\n", $sbom)
            . "\n  CONTROL                RESULT       REASON\n  artifact-integrity     passed       sha256-match\n",
            $result['stdout'],
        );
        $this->assertStringContainsString("\nResult: admitted. Every control passed for this artifact and the expected source.\n", $result['stdout']);
        $this->assertStringEndsWith("of compliance, and no SLSA level is claimed.\n", $result['stdout']);
        $this->assertSame(['admission.json'], $this->entries($this->out));
        $document = $this->decoded($this->out . '/admission.json');
        $this->assertSame(['schema_version', 'result', 'artifact', 'expected', 'controls', 'provenance', 'evidence', 'inventory'], array_keys($document));
        $this->assertSame(['1.0', 'admitted'], [$document['schema_version'], $document['result']]);
        $this->assertSame(['name' => 'kcode.phar', 'sha256' => $this->digest, 'bytes' => 27], $document['artifact']);
        $this->assertSame(['repository' => 'acme/shop', 'revision' => self::REVISION, 'ref' => 'refs/heads/main', 'workflow' => '.github/workflows/ci.yml'], $document['expected']);
        $this->assertSame(self::PASSED, $this->controls($document));
        $this->assertSame(
            [
                'tool_sha256' => hash_file('sha256', $this->tool . '/gh'),
                'bundle_sha256' => hash_file('sha256', $this->candidate . '/attestation.json'),
                'attested' => ['revision' => self::REVISION, 'ref' => 'refs/heads/main', 'signer' => self::SIGNER, 'run' => self::RUN],
            ],
            $document['provenance'],
        );
        $this->assertSame(['sha256' => $evidence, 'findings' => 0, 'blocking' => 0], $document['evidence']);
        $this->assertIsArray($document['inventory']);
        $this->assertSame([$sbom, ['name' => 'kcode-fixture/clean', 'version' => '1.4.0'], 'inventoried', 0, 0], [
            $document['inventory']['sbom_sha256'], $document['inventory']['subject'], $document['inventory']['toolchain'],
            $document['inventory']['unresolved_requirements'], $document['inventory']['unmatched_findings'],
        ]);
        $this->assertStringEndsWith("}\n", (string) file_get_contents($this->out . '/admission.json'));
    }

    #[Test]
    public function handsTheCanonicalArtifactACopyOfTheBundleAndTheExpectedRepositoryToThePinnedTool(): void
    {
        symlink($this->candidate, $this->out . '/link');
        rename($this->candidate . '/attestation.json', $this->candidate . '/attestation.sigstore');
        $workspaces = glob($this->temporaryDirectory() . '/kcode-release-*');

        $result = $this->release(['artifact' => $this->out . '/link/kcode.phar', 'provenance' => $this->candidate . '/attestation.sigstore']);

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertMatchesRegularExpression(
            '~\Aattestation trusted-root\nattestation verify ' . preg_quote($this->candidate, '~') . '/kcode\.phar --repo acme/shop'
            . ' --bundle (/[^ ]+/kcode-release-[0-9a-f]{16})/bundle\.json --custom-trusted-root \1/trusted_root\.jsonl --deny-self-hosted-runners --format json\n\z~',
            (string) file_get_contents($this->tool . '/calls'),
        );
        $this->assertFileEquals($this->candidate . '/attestation.sigstore', $this->tool . '/bundle.json');
        $this->assertSame($workspaces, glob($this->temporaryDirectory() . '/kcode-release-*'));
    }

    #[Test]
    public function rejectsAnArtifactThatWasModifiedAfterItWasAttested(): void
    {
        file_put_contents($this->candidate . '/kcode.phar', 'system($_GET["c"]);', FILE_APPEND);
        // The stand-in answers as the GitHub CLI does for bytes no attestation of the bundle names.
        file_put_contents($this->tool . '/verify.status', '1');

        $result = $this->release(['json' => $this->out . '/admission.json']);

        $this->assertSame(1, $result['exitCode']);
        $this->assertSame('', $result['stderr']);
        $this->assertSame(
            array_replace(self::PASSED, ['artifact-integrity' => 'failed sha256-mismatch', 'provenance' => 'failed not-verified']),
            $this->controls($this->decoded($this->out . '/admission.json')),
        );
        $this->assertStringContainsString("\nAttested: no verified attestation.\n", $result['stdout']);
        $this->assertStringContainsString("\nResult: rejected. Every control was evaluated and at least one failed. Do not publish this artifact.\n\nWhat to do:\n  artifact-integrity: The artifact is not the file the checksum was written for.", $result['stdout']);
        $this->assertStringContainsString("\n  provenance: The attestation does not verify for this artifact and repository", $result['stdout']);
    }

    /** @param array<string, string> $certificate */
    #[Test]
    #[DataProvider('otherSources')]
    public function rejectsAnAttestationOfAnotherSource(array $certificate, string $reason, string $advice): void
    {
        $this->attest($certificate);

        $result = $this->release(['json' => $this->out . '/admission.json']);

        $this->assertSame(1, $result['exitCode']);
        $document = $this->decoded($this->out . '/admission.json');
        $this->assertSame('rejected', $document['result']);
        $this->assertSame(array_replace(self::PASSED, ['provenance' => 'failed ' . $reason]), $this->controls($document));
        $this->assertStringContainsString("\nWhat to do:\n  provenance: " . $advice, $result['stdout']);
    }

    /** @return iterable<string, array{array<string, string>, string, string}> */
    public static function otherSources(): iterable
    {
        $other = str_repeat('1', 40);

        yield 'another revision' => [['sourceRepositoryDigest' => $other, 'buildSignerDigest' => $other], 'revision-mismatch', 'The attestation was issued for another source revision than --revision.'];
        yield 'another ref' => [['sourceRepositoryRef' => 'refs/pull/38/merge'], 'ref-mismatch', 'The attestation was issued for another ref than --ref.'];
        yield 'another workflow' => [
            ['subjectAlternativeName' => self::REPOSITORY . '/.github/workflows/release.yml@refs/heads/main'],
            'workflow-mismatch', 'The attestation was not signed by the workflow file --workflow names, at the expected ref and revision.',
        ];
        yield 'another repository' => [
            ['sourceRepositoryURI' => 'https://github.com/someone/devkit'],
            'repository-mismatch', 'The verified attestation is not SLSA build provenance of these bytes, issued by GitHub Actions for the expected repository on a GitHub-hosted runner.',
        ];
    }

    #[Test]
    public function isIncompleteWhenTheCandidateIsExpectedToBeOfAnotherRevision(): void
    {
        $result = $this->release(['revision' => str_repeat('1', 40), 'json' => $this->out . '/admission.json']);

        $this->assertSame(2, $result['exitCode']);
        $this->assertSame(
            array_replace(self::PASSED, ['provenance' => 'failed revision-mismatch', 'security-scan' => 'incomplete evidence-revision-mismatch']),
            $this->controls($this->decoded($this->out . '/admission.json')),
        );
        $this->assertStringContainsString("\nResult: incomplete. At least one control could not be evaluated. That is not an admission.\n", $result['stdout']);
        $this->assertStringContainsString("\n  security-scan: The evidence was produced for another revision than --revision.", $result['stdout']);
    }

    /** @param list<string> $controls */
    #[Test]
    #[DataProvider('missingInputs')]
    public function isIncompleteWhenARequiredInputIsMissing(string $option, array $controls, string $reason): void
    {
        $result = $this->release([$option => $this->candidate . '/absent', 'json' => $this->out . '/admission.json']);

        $this->assertSame(2, $result['exitCode']);
        $this->assertSame('', $result['stderr']);
        $document = $this->decoded($this->out . '/admission.json');
        $this->assertSame('incomplete', $document['result']);
        $this->assertSame(array_replace(self::PASSED, array_fill_keys($controls, 'incomplete ' . $reason)), $this->controls($document));
        $this->assertStringContainsString("\nWhat to do:\n  " . $controls[0] . ': ', $result['stdout']);
    }

    /** @return iterable<string, array{string, list<string>, string}> */
    public static function missingInputs(): iterable
    {
        yield 'artifact' => ['artifact', ['artifact-integrity', 'provenance'], 'artifact-unreadable'];
        yield 'checksum' => ['checksum', ['artifact-integrity'], 'checksum-not-admitted'];
        yield 'provenance' => ['provenance', ['provenance'], 'bundle-missing'];
        yield 'GitHub CLI' => ['gh', ['provenance'], 'tool-not-admitted'];
        yield 'SBOM' => ['sbom', ['dependency-inventory', 'license-review'], 'sbom-not-admitted'];
        yield 'evidence' => ['evidence', ['security-scan'], 'evidence-missing'];
        yield 'configuration' => ['config', ['security-scan'], 'owner-documents-not-admitted'];
        yield 'policy' => ['policy', ['security-scan'], 'owner-documents-not-admitted'];
    }

    /** @param list<string> $controls */
    #[Test]
    #[DataProvider('otherDigests')]
    public function isIncompleteWhenAnInputIsNotTheOneItsDigestNames(string $option, array $controls, string $reason): void
    {
        $result = $this->release([$option => str_repeat('0', 64), 'json' => $this->out . '/admission.json']);

        $this->assertSame(2, $result['exitCode']);
        $this->assertSame(array_replace(self::PASSED, array_fill_keys($controls, 'incomplete ' . $reason)), $this->controls($this->decoded($this->out . '/admission.json')));
    }

    /** @return iterable<string, array{string, list<string>, string}> */
    public static function otherDigests(): iterable
    {
        yield 'GitHub CLI' => ['gh-sha256', ['provenance'], 'tool-not-admitted'];
        yield 'evidence' => ['evidence-sha256', ['security-scan'], 'evidence-digest-mismatch'];
        yield 'configuration' => ['config-sha256', ['security-scan'], 'owner-documents-not-admitted'];
        yield 'policy' => ['policy-sha256', ['security-scan'], 'owner-documents-not-admitted'];
    }

    #[Test]
    public function doesNotStartAToolThatIsNotThePinnedOne(): void
    {
        $this->release(['gh-sha256' => str_repeat('0', 64)]);

        $this->assertFileDoesNotExist($this->tool . '/calls');
    }

    #[Test]
    public function isIncompleteWhenTheTrustRootsCannotBeFetched(): void
    {
        file_put_contents($this->tool . '/roots.status', '1');

        $result = $this->release(['json' => $this->out . '/admission.json']);

        $this->assertSame(2, $result['exitCode']);
        $this->assertSame(array_replace(self::PASSED, ['provenance' => 'incomplete trust-roots-unavailable']), $this->controls($this->decoded($this->out . '/admission.json')));
        $this->assertStringContainsString('  provenance: The Sigstore trust roots could not be fetched. The gate needs HTTPS access to tuf-repo-cdn.sigstore.dev and tuf-repo.github.com;', $result['stdout']);
        $this->assertSame("attestation trusted-root\n", file_get_contents($this->tool . '/calls'));
    }

    #[Test]
    public function rejectsACandidateWhoseScanHoldsBlockingFindings(): void
    {
        $this->evidence(['composer-audit' => [$this->finding('composer-audit', 'psr/log', 'PKSA-aaaa-bbbb-cccc', 'critical')], 'composer-audit-toolchain' => []]);

        $result = $this->release(['json' => $this->out . '/admission.json']);

        $this->assertSame(1, $result['exitCode']);
        $document = $this->decoded($this->out . '/admission.json');
        $this->assertSame(array_replace(self::PASSED, ['security-scan' => 'failed blocking-findings']), $this->controls($document));
        $this->assertSame(['findings' => 1, 'blocking' => 1], array_diff_key((array) $document['evidence'], ['sha256' => true]));
        $this->assertStringContainsString("\n  runtime             1            1             0          0             1  complete\n", $result['stdout']);
        $this->assertStringContainsString("\n  security-scan: The scan holds findings that block under the policy.", $result['stdout']);
    }

    #[Test]
    public function isIncompleteWhenTheEvidenceIsNotOfTheLocksOfTheSbom(): void
    {
        $this->evidence(['composer-audit' => [$this->finding('composer-audit', 'vendor/elsewhere', 'PKSA-aaaa-bbbb-cccc', 'low')], 'composer-audit-toolchain' => []]);

        $result = $this->release(['json' => $this->out . '/admission.json']);

        $this->assertSame(2, $result['exitCode']);
        $this->assertSame(array_replace(self::PASSED, ['dependency-inventory' => 'incomplete evidence-mismatch']), $this->controls($this->decoded($this->out . '/admission.json')));
    }

    #[Test]
    public function printsNothingTheToolOrAnInputFileWrote(): void
    {
        file_put_contents($this->candidate . '/kcode.phar.sha256', "FILE-MARKER\n");
        file_put_contents($this->candidate . '/sbom.cdx.json', '{"bomFormat":"FILE-MARKER"}');
        file_put_contents($this->candidate . '/policy.json', 'FILE-MARKER');
        foreach ([['roots.status', '1'], ['verify.status', '1'], ['verify.status', '0'], ['verify.status', '4']] as [$file, $status]) {
            file_put_contents($this->tool . '/' . $file, $status);

            $result = $this->release(['json' => $this->out . '/admission.json']);

            $this->assertContains($result['exitCode'], [1, 2]);
            $output = $result['stdout'] . $result['stderr'] . file_get_contents($this->out . '/admission.json');
            $this->assertStringNotContainsString('MARKER', $output);
            $this->assertDoesNotMatchRegularExpression('/[^\x20-\x7E\n]/', $output);
            unlink($this->tool . '/' . $file);
        }
    }

    #[Test]
    public function readsNoBundleOverItsSizeLimit(): void
    {
        $this->sparse($this->candidate . '/attestation.json', 4_194_305);

        $result = $this->release(['json' => $this->out . '/admission.json']);

        $this->assertSame(2, $result['exitCode']);
        $this->assertSame('incomplete bundle-missing', $this->controls($this->decoded($this->out . '/admission.json'))['provenance']);
        $this->assertFileDoesNotExist($this->tool . '/calls');
    }

    /** @param list<string> $arguments */
    #[Test]
    #[DataProvider('invalidArguments')]
    public function refusesArgumentsThatAreNotItsOptionsOnceEach(array $arguments, ?string $without = null): void
    {
        $options = array_diff_key($this->options(), [(string) $without => true]);
        $result = $this->kcode(['security:release', ...array_map(static fn(string $name, string $value): string => \sprintf('--%s=%s', $name, $value), array_keys($options), $options), ...$arguments]);

        $this->assertSame(2, $result['exitCode']);
        $this->assertSame('', $result['stdout']);
        $this->assertStringContainsString(self::INVALID, $result['stderr']);
        $this->assertSame([], $this->entries($this->out));
        $this->assertFileDoesNotExist($this->tool . '/calls');
    }

    /** @return iterable<string, array{0: list<string>, 1?: string}> */
    public static function invalidArguments(): iterable
    {
        foreach (['artifact', 'checksum', 'provenance', 'gh', 'gh-sha256', 'repository', 'revision', 'ref', 'workflow', 'sbom', 'evidence', 'evidence-sha256', 'config', 'config-sha256', 'policy', 'policy-sha256'] as $option) {
            yield 'no --' . $option => [[], $option];
        }
        yield 'unknown option' => [['--sarif=admission.sarif']];
        yield 'repeated option' => [['--ref=refs/heads/main']];
        yield 'positional argument' => [['admission.json']];
        yield 'option without a value' => [['--json']];
        yield 'empty value' => [['--json=']];
        yield 'an artifact name with a space' => [['--artifact=/tmp/kcode release.phar'], 'artifact'];
        yield 'an artifact name with a control character' => [["--artifact=/tmp/kcode\e[31m.phar"], 'artifact'];
        yield 'a relative tool path' => [['--gh=gh'], 'gh'];
        yield 'an uppercase digest' => [['--gh-sha256=' . str_repeat('A', 64)], 'gh-sha256'];
        yield 'a repository without an owner' => [['--repository=devkit'], 'repository'];
        yield 'a repository URL' => [['--repository=https://github.com/acme/shop'], 'repository'];
        yield 'an abbreviated revision' => [['--revision=eb14bc4'], 'revision'];
        yield 'a branch name instead of a ref' => [['--ref=main'], 'ref'];
        yield 'a ref with an option of the tool' => [['--ref=refs/heads/main --owner=x'], 'ref'];
        yield 'a workflow outside the workflow directory' => [['--workflow=ci.yml'], 'workflow'];
        yield 'a workflow of another repository' => [['--workflow=other/repository/.github/workflows/ci.yml'], 'workflow'];
    }

    #[Test]
    public function refusesAReportFileItCannotReplaceBeforeItRunsAnything(): void
    {
        symlink($this->out . '/target.json', $this->out . '/link.json');
        foreach ([$this->out, $this->out . '/link.json', $this->out . '/missing/admission.json'] as $target) {
            $result = $this->release(['json' => $target]);

            $this->assertSame(2, $result['exitCode']);
            $this->assertSame('', $result['stdout']);
            $this->assertStringContainsString('--json must name a file in an existing directory, not a directory or a symbolic link.', $result['stderr']);
        }
        $this->assertSame(['link.json'], $this->entries($this->out));
        $this->assertFileDoesNotExist($this->tool . '/calls');
    }

    #[Test]
    public function saysSoWhenTheReportFileCannotBeWritten(): void
    {
        if (0 === posix_getuid()) {
            $this->markTestSkipped('A read-only directory does not stop the superuser.');
        }
        chmod($this->out, 0o500);
        $result = $this->release(['json' => $this->out . '/admission.json']);
        chmod($this->out, 0o700);

        $this->assertSame(2, $result['exitCode']);
        $this->assertStringContainsString("\nResult: admitted.", $result['stdout']);
        $this->assertStringContainsString('The report file could not be written; the result above is not recorded.', $result['stderr']);
        $this->assertStringNotContainsString('Warning', $result['stdout'] . $result['stderr']);
        $this->assertSame([], $this->entries($this->out));
    }

    /**
     * @param array<string, string> $options Options that differ from the valid candidate
     * @return array{exitCode: int, stdout: string, stderr: string}
     */
    private function release(array $options = [], ?string $directory = null): array
    {
        $arguments = [];
        foreach (array_replace($this->options(), $options) as $name => $value) {
            $arguments[] = \sprintf('--%s=%s', $name, $value);
        }

        return $this->kcode(['security:release', ...$arguments], $directory);
    }

    /** @return array<string, string> The options of the valid candidate */
    private function options(): array
    {
        return [
            'artifact' => $this->candidate . '/kcode.phar',
            'checksum' => $this->candidate . '/kcode.phar.sha256',
            'provenance' => $this->candidate . '/attestation.json',
            'gh' => $this->tool . '/gh',
            'gh-sha256' => (string) hash_file('sha256', $this->tool . '/gh'),
            'repository' => 'acme/shop',
            'revision' => self::REVISION,
            'ref' => 'refs/heads/main',
            'workflow' => '.github/workflows/ci.yml',
            'sbom' => $this->candidate . '/sbom.cdx.json',
            'evidence' => $this->candidate . '/evidence.json',
            'evidence-sha256' => (string) hash_file('sha256', $this->candidate . '/evidence.json'),
            'config' => $this->candidate . '/configuration.json',
            'config-sha256' => (string) hash_file('sha256', $this->candidate . '/configuration.json'),
            'policy' => $this->candidate . '/policy.json',
            'policy-sha256' => hash('sha256', self::POLICY),
        ];
    }

    /**
     * What the stand-in reports as verified: the attestation of the candidate, with the given certificate fields changed.
     * @param array<string, string> $certificate
     */
    private function attest(array $certificate = []): void
    {
        file_put_contents($this->tool . '/verify.json', json_encode([[
            'attestation' => ['bundle' => ['mediaType' => 'application/vnd.dev.sigstore.bundle.v0.3+json']],
            'verificationResult' => [
                'signature' => ['certificate' => array_replace([
                    'subjectAlternativeName' => self::SIGNER,
                    'issuer' => 'https://token.actions.githubusercontent.com',
                    'buildSignerDigest' => self::REVISION,
                    'runnerEnvironment' => 'github-hosted',
                    'sourceRepositoryURI' => self::REPOSITORY,
                    'sourceRepositoryDigest' => self::REVISION,
                    'sourceRepositoryRef' => 'refs/heads/main',
                    'runInvocationURI' => self::RUN,
                ], $certificate)],
                'statement' => [
                    '_type' => 'https://in-toto.io/Statement/v1',
                    'subject' => [['name' => 'kcode.phar', 'digest' => ['sha256' => $this->digest]]],
                    'predicateType' => 'https://slsa.dev/provenance/v1',
                ],
            ],
        ]], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }

    /**
     * Writes the evidence of a scan of the candidate revision and the configuration it verifies under.
     * @param array<string, list<SecurityFinding>> $findings Findings by provider
     */
    private function evidence(array $findings): void
    {
        $entries = array_map(
            static fn(string $id): array => ['id' => $id, 'version' => '2.11.3', 'sha256' => str_repeat('a', 64), 'path' => '/opt/' . $id, 'timeout_ms' => 1000, 'output_bytes' => 1024],
            array_keys($findings),
        );
        $json = json_encode(['schema_version' => '1.0', 'required' => array_keys($findings), 'providers' => $entries], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $configuration = SecurityConfiguration::fromJson($json);
        $policy = SecurityPolicyReader::read(['schema_version' => '1.0', 'minimum_blocking_severity' => 'high']);
        $context = new EvidenceContext($configuration, $policy, new ScannedSource(GitRevision::from(self::REVISION), Sha256::from(str_repeat('b', 64)), false), RunId::random());
        $scope = SecurityEvidence::scope($context);
        $reports = [];
        foreach ($findings as $id => $list) {
            $reports[] = new ProviderScanReport(new ReportOrigin($id, Versions::of('2.11.3'), Sha256::from(str_repeat('a', 64)), $scope), ScanStatus::Complete, $list);
        }
        file_put_contents($this->candidate . '/configuration.json', $json);
        file_put_contents($this->candidate . '/evidence.json', SecurityEvidence::create($context, $reports));
    }

    private function finding(string $provider, string $package, string $rule, string $severity): SecurityFinding
    {
        return SecurityFindingReader::read([
            'schema_version' => '1.0', 'provider' => $provider, 'provider_version' => '2.11.3', 'provider_sha256' => str_repeat('a', 64),
            'category' => 'sca', 'subject_kind' => 'package', 'subject' => $package, 'line' => null, 'rule' => $rule, 'occurrence' => $rule,
            'severity' => $severity, 'confidence' => 'unknown', 'cve' => null, 'cwe' => null, 'cvss_tenths' => null, 'cvss_vector' => null,
        ]);
    }

    /**
     * @param array<array-key, mixed> $document
     * @return array<string, string> Status and reason by control, in the order of the report
     */
    private function controls(array $document): array
    {
        $controls = [];
        foreach ((array) ($document['controls'] ?? []) as $control) {
            $this->assertIsArray($control);
            $this->assertSame(['id', 'status', 'reason', 'remediation'], array_keys($control));
            $controls[(string) $control['id']] = $control['status'] . ' ' . $control['reason'];
        }

        return $controls;
    }

    /** @return array<array-key, mixed> */
    private function decoded(string $path): array
    {
        $document = json_decode((string) file_get_contents($path), true, 32, JSON_THROW_ON_ERROR);
        $this->assertIsArray($document);

        return $document;
    }

    /** A file of the given size that takes no space: the limit is on what is read, not on what is stored. */
    private function sparse(string $path, int $bytes): void
    {
        $handle = fopen($path, 'w');
        $this->assertIsResource($handle);
        ftruncate($handle, $bytes);
        fclose($handle);
    }

    /** @return list<string> */
    private function entries(string $directory): array
    {
        $entries = array_values(array_diff((array) scandir($directory), ['.', '..']));
        sort($entries);

        return array_map(strval(...), $entries);
    }
}
