<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use InvalidArgumentException;
use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Exception\UnreadableScanDocumentException;
use KaririCode\Devkit\Security\ArtifactAttestation;
use KaririCode\Devkit\Security\ArtifactFile;
use KaririCode\Devkit\Security\DependencyInventory;
use KaririCode\Devkit\Security\DocumentFile;
use KaririCode\Devkit\Security\ExpectedBuild;
use KaririCode\Devkit\Security\ProvenanceEvidence;
use KaririCode\Devkit\Security\ReleaseAdmission;
use KaririCode\Devkit\Security\ReleaseAdmissionRecord;
use KaririCode\Devkit\Security\ReleaseArtifact;
use KaririCode\Devkit\Security\ReleaseProvenance;
use KaririCode\Devkit\Security\ReleaseRecords;
use KaririCode\Devkit\Security\ScanEvidence;
use KaririCode\Devkit\Security\SecurityConfiguration;
use KaririCode\Devkit\Security\SecurityEvidence;
use KaririCode\Devkit\Security\SecurityPolicy;
use KaririCode\Devkit\Security\TrustedPolicyLoader;
use KaririCode\Devkit\ValueObject\GitRevision;
use KaririCode\Devkit\ValueObject\Sha256;
use Override;
use Throwable;

/**
 * Release admission of one built artifact: checksum, build provenance, scan evidence, dependency inventory
 * and license review, as one decision. It publishes nothing and signs nothing; the attestation is verified
 * by a pinned GitHub CLI against the Sigstore trust roots. Everything printed is fixed text, a digest or a
 * validated field: never what a tool, a file or an exception wrote.
 *
 * @internal
 */
final class SecurityReleaseCommand extends AbstractCommand
{
    private const string FILE = '~\A[^\x00]{1,4095}\z~';

    /** The name is printed and looked up in the checksum file, so it is limited to what both can carry safely. */
    private const string ARTIFACT_NAME = '/\A[A-Za-z0-9][A-Za-z0-9._+-]{0,254}\z/';

    /** The largest checksum file that is read: 64 KiB. */
    private const int CHECKSUM_BYTES = 65_536;

    /** The largest provenance bundle that is read: 4 MiB. */
    private const int PROVENANCE_BYTES = 4_194_304;

    private const array REQUIRED = [
        'artifact' => self::FILE,
        'checksum' => self::FILE,
        'provenance' => self::FILE,
        'gh' => '~\A/[^\x00]{1,4094}\z~',
        'gh-sha256' => Sha256::PATTERN,
        'repository' => '~\A[A-Za-z0-9](?:[A-Za-z0-9-]{0,37}[A-Za-z0-9])?/[A-Za-z0-9._-]{1,100}\z~',
        'revision' => GitRevision::SHA1_PATTERN,
        'ref' => '~\Arefs/(?:heads|tags|pull)/[A-Za-z0-9._/+-]{1,200}\z~',
        'workflow' => '~\A\.github/workflows/[A-Za-z0-9._-]{1,100}\.ya?ml\z~',
        'sbom' => self::FILE,
        'evidence' => self::FILE,
        'evidence-sha256' => Sha256::PATTERN,
        'config' => self::FILE,
        'config-sha256' => Sha256::PATTERN,
        'policy' => self::FILE,
        'policy-sha256' => Sha256::PATTERN,
    ];

    private const array OPTIONAL = ['json' => self::FILE];

    #[Override]
    public function name(): string
    {
        return 'security:release';
    }

    #[Override]
    public function description(): string
    {
        return 'Release admission of a built artifact: checksum, build provenance, scan evidence and dependency inventory (Linux host)';
    }

    #[Override]
    public function execute(Devkit $devkit, array $arguments): int
    {
        $options = $this->options($arguments);
        if (null === $options || 1 !== preg_match(self::ARTIFACT_NAME, basename($options['artifact']))) {
            $this->error('Invalid arguments; see kcode security:release --help.');

            return 2;
        }
        if (isset($options['json']) && ! DocumentFile::writable($options['json'])) {
            $this->error('--json must name a file in an existing directory, not a directory or a symbolic link.');

            return 2;
        }

        try {
            $admission = $this->admission($options);
        } catch (Throwable) {
            $this->error('The release admission could not be evaluated; verify the supplied files and the temporary directory.');

            return 2;
        }
        $this->line(rtrim($admission->summary()));
        if (isset($options['json']) && ! DocumentFile::write($options['json'], json_encode(ReleaseAdmissionRecord::fields($admission), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) . "\n")) {
            $this->error('The report file could not be written; the result above is not recorded.');

            return 2;
        }

        return $admission->exitCode();
    }

    /** @param array<string, string> $options */
    private function admission(array $options): ReleaseAdmission
    {
        $file = $this->artifact($options['artifact']);
        $expected = new ExpectedBuild(repository: $options['repository'], revision: $options['revision'], ref: $options['ref'], workflow: $options['workflow']);
        $bundle = DocumentFile::read($options['provenance'], self::PROVENANCE_BYTES);

        return ReleaseAdmission::evaluate(new ReleaseArtifact(basename($options['artifact']), $file), $expected, new ReleaseRecords(
            DocumentFile::read($options['checksum'], self::CHECKSUM_BYTES),
            new ProvenanceEvidence(
                toolSha256: $options['gh-sha256'],
                bundleSha256: null === $bundle ? null : hash('sha256', $bundle),
                verification: ! $file instanceof ArtifactFile || null === $bundle
                    ? null
                    : new ReleaseProvenance()->verify($options['gh'], $options['gh-sha256'], new ArtifactAttestation($file->path, $file->sha256, $bundle), $expected),
            ),
            DocumentFile::read($options['sbom'], DependencyInventory::MAX_BYTES),
            new ScanEvidence(
                bytes: DocumentFile::read($options['evidence'], SecurityEvidence::MAX_BYTES),
                sha256: $options['evidence-sha256'],
                configuration: $this->configuration($options['config'], $options['config-sha256']),
                policy: $this->policy($options['policy'], $options['policy-sha256']),
            ),
        ));
    }

    /** The artifact file by its canonical path; null when it cannot be read. */
    private function artifact(string $given): ?ArtifactFile
    {
        $path = realpath($given);
        if (false === $path || ! is_file($path)) {
            return null;
        }
        $digest = @hash_file('sha256', $path);
        $size = @filesize($path);

        return false === $digest || false === $size ? null : new ArtifactFile($path, $digest, $size);
    }

    private function configuration(string $path, string $digest): ?SecurityConfiguration
    {
        try {
            return TrustedPolicyLoader::configuration(DocumentFile::read($path, TrustedPolicyLoader::MAX_BYTES) ?? throw UnreadableScanDocumentException::ownerDocument(), $digest);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    private function policy(string $path, string $digest): ?SecurityPolicy
    {
        try {
            return TrustedPolicyLoader::policy(DocumentFile::read($path, TrustedPolicyLoader::MAX_BYTES) ?? throw UnreadableScanDocumentException::ownerDocument(), $digest);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    /**
     * @param list<string> $arguments
     * @return array<string, string>|null Every required option once and any optional one at most once, each in its format
     */
    private function options(array $arguments): ?array
    {
        $options = [];
        foreach ($arguments as $argument) {
            if (1 !== preg_match('/\A--([a-z0-9-]+)=(.*)\z/s', $argument, $match)) {
                return null;
            }
            [, $key, $value] = $match;
            $pattern = self::REQUIRED[$key] ?? self::OPTIONAL[$key] ?? null;
            if (null === $pattern || isset($options[$key]) || 1 !== preg_match($pattern, $value)) {
                return null;
            }
            $options[$key] = $value;
        }

        return [] === array_diff_key(self::REQUIRED, $options) ? $options : null;
    }

    #[Override]
    public function help(): void
    {
        $this->line(<<<'TEXT'
            Usage: kcode security:release --artifact=<file> --checksum=<file> --provenance=<file> --gh=<file> --gh-sha256=<sha256>
                     --repository=<owner>/<name> --revision=<commit> --ref=<ref> --workflow=<file>
                     --sbom=<file> --evidence=<file> --evidence-sha256=<sha256>
                     --config=<file> --config-sha256=<sha256> --policy=<file> --policy-sha256=<sha256> [--json=<file>]

            Decides whether a built artifact may be released as the build of an expected source revision. It
            publishes nothing and signs nothing. Options are given once, as --name=value; all but --json are required.

              --artifact          File to be released. Its name may hold letters, digits, ".", "_", "+" and "-".
              --checksum          sha256sum output with exactly one entry named as the artifact file.
              --provenance        Sigstore bundle with the GitHub artifact attestation (SLSA build provenance) of
                                  the artifact: the bundle-path output of actions/attest, or a "gh attestation
                                  download" file.
              --gh, --gh-sha256   GitHub CLI executable that verifies the attestation, as a canonical absolute
                                  path, and its SHA-256. Validated with GitHub CLI 2.106.1.
              --repository        Repository the artifact has to come from, on github.com.
              --revision          Commit the artifact has to be built from: 40 lowercase hexadecimal characters.
              --ref               Ref of that build, such as refs/heads/main or refs/tags/v1.4.0.
              --workflow          Workflow file of that repository that has to have signed the attestation,
                                  such as .github/workflows/release.yml.
              --sbom              CycloneDX 1.5 SBOM written by kcode sbom for that revision.
              --evidence          Evidence JSON of kcode security:scan for that revision, with --state=clean.
              --evidence-sha256   SHA-256 of that evidence, carried apart from the file.
              --config, --policy and their SHA-256: the owner documents the scan ran with.
              --json              Write the admission report as JSON to this file.

            Controls: artifact-integrity (the artifact matches the checksum), provenance (the attestation verifies
            against the Sigstore trust roots and names the repository, revision, ref and workflow, on a
            GitHub-hosted runner), security-scan (the evidence verifies, no finding blocks under the policy and it
            holds a completed dependency audit for each lock), dependency-inventory (the SBOM is admitted, has no
            unresolved requirement and agrees with the evidence) and license-review (reported, never judged).

            The command needs Linux and HTTPS access to tuf-repo-cdn.sigstore.dev and tuf-repo.github.com for the
            trust roots. It uses no GitHub token.

            Exit codes: 0 admitted; 1 rejected: every control was evaluated and at least one failed; 2 incomplete:
            a control could not be evaluated, or the input is invalid.
            TEXT);
    }
}
