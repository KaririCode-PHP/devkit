<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Security;

use KaririCode\Devkit\Exception\DocumentationProvenanceException;
use KaririCode\Devkit\Exception\EvidenceIntegrityException;
use KaririCode\Devkit\Exception\InvalidEvidenceContextException;
use KaririCode\Devkit\Exception\InvalidEvidenceReportException;
use KaririCode\Devkit\Exception\InvalidTrustedPolicyException;
use KaririCode\Devkit\Exception\NoncanonicalEvidenceException;
use KaririCode\Devkit\Security\ExecutionBudget;
use KaririCode\Devkit\Security\PortalAcquiredPublication;
use KaririCode\Devkit\Security\PortalAcquisitionReceipt;
use KaririCode\Devkit\Security\PortalAdmissionDecision;
use KaririCode\Devkit\Security\PortalAdmissionGate;
use KaririCode\Devkit\Security\PortalAdmissionResult;
use KaririCode\Devkit\Security\PortalApplicability;
use KaririCode\Devkit\Security\PortalArtifactFile;
use KaririCode\Devkit\Security\PortalArtifactTree;
use KaririCode\Devkit\Security\PortalBuildPlan;
use KaririCode\Devkit\Security\PortalBuildVerifier;
use KaririCode\Devkit\Security\PortalControlEvidence;
use KaririCode\Devkit\Security\PortalControlOutcome;
use KaririCode\Devkit\Security\PortalControlRecord;
use KaririCode\Devkit\Security\PortalControlSet;
use KaririCode\Devkit\Security\PortalDependencyPlan;
use KaririCode\Devkit\Security\PortalDependencyReport;
use KaririCode\Devkit\Security\PortalDependencyVerifier;
use KaririCode\Devkit\Security\PortalEvidenceContext;
use KaririCode\Devkit\Security\PortalFileDigest;
use KaririCode\Devkit\Security\PortalGitTree;
use KaririCode\Devkit\Security\PortalHostAdmission;
use KaririCode\Devkit\Security\PortalInventory;
use KaririCode\Devkit\Security\PortalInventoryFile;
use KaririCode\Devkit\Security\PortalInventoryPath;
use KaririCode\Devkit\Security\PortalOutputInventory;
use KaririCode\Devkit\Security\PortalPolicy;
use KaririCode\Devkit\Security\PortalPostPromotionEvidence;
use KaririCode\Devkit\Security\PortalPromotionEvidence;
use KaririCode\Devkit\Security\PortalPublicationVerifier;
use KaririCode\Devkit\Security\PortalReviewPlan;
use KaririCode\Devkit\Security\PortalReviewVerifier;
use KaririCode\Devkit\Security\PortalScope;
use KaririCode\Devkit\Security\PortalScopeVerifier;
use KaririCode\Devkit\Security\PortalTreeEntry;
use KaririCode\Devkit\Security\PortalVerifierRegistry;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Throwable;

#[CoversClass(PortalHostAdmission::class)]
#[CoversClass(PortalInventory::class)]
#[CoversClass(PortalArtifactFile::class)]
#[CoversClass(PortalArtifactTree::class)]
#[CoversClass(PortalInventoryPath::class)]
#[CoversClass(PortalOutputInventory::class)]
#[CoversClass(PortalGitTree::class)]
#[CoversClass(PortalTreeEntry::class)]
#[CoversClass(PortalFileDigest::class)]
#[CoversClass(PortalInventoryFile::class)]
#[CoversClass(PortalEvidenceContext::class)]
#[CoversClass(PortalControlRecord::class)]
#[CoversClass(PortalControlSet::class)]
#[CoversClass(PortalScopeVerifier::class)]
#[CoversClass(PortalBuildPlan::class)]
#[CoversClass(PortalBuildVerifier::class)]
#[CoversClass(PortalDependencyPlan::class)]
#[CoversClass(PortalDependencyReport::class)]
#[CoversClass(PortalDependencyVerifier::class)]
#[CoversClass(PortalAcquisitionReceipt::class)]
#[CoversClass(PortalAcquiredPublication::class)]
#[CoversClass(PortalAdmissionDecision::class)]
#[CoversClass(PortalAdmissionGate::class)]
#[CoversClass(PortalApplicability::class)]
#[CoversClass(PortalControlEvidence::class)]
#[CoversClass(PortalPromotionEvidence::class)]
#[CoversClass(PortalPostPromotionEvidence::class)]
#[CoversClass(PortalPublicationVerifier::class)]
#[CoversClass(PortalReviewPlan::class)]
#[CoversClass(PortalReviewVerifier::class)]
final class PortalInventoryTest extends TestCase
{
    private string $root = '';
    private string $revision = '';
    private string $tree = '';
    private string $git = '/usr/bin/git';

    #[Override]
    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/portal-inventory-' . bin2hex(random_bytes(6));
        mkdir($this->root, 0o700);
        mkdir($this->root . '/site');
        file_put_contents($this->root . '/site/package.json', '{}');
        file_put_contents($this->root . '/site/package-lock.json', '{}');
        file_put_contents($this->root . '/site/guide.md', 'Guide');
        file_put_contents($this->root . '/README.md', 'Repository');
        file_put_contents($this->root . '/.gitignore', "ignored.txt\n");
        $this->runGit('init -q --object-format=sha1');
        $this->runGit('add .');
        $this->runGit('-c user.name=Fixture -c user.email=fixture@example.invalid commit -qm fixture');
        $this->revision = $this->runGit('rev-parse HEAD');
        $this->tree = $this->runGit('rev-parse HEAD^{tree}');
    }

    #[Override]
    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->root));
    }

    #[Test]
    public function bindsAllRepositoryFilesWhileSelectingPortalContentSeparately(): void
    {
        $inventory = $this->inventory();
        $this->assertSame($this->revision, $inventory->revision);
        $this->assertSame($this->tree, $inventory->tree);
        $this->assertSame(hash_file('sha256', $this->git), $inventory->gitDigest);
        $this->assertSame('KaririCode-PHP/documentation', $inventory->repository);
        $paths = array_map(static fn(PortalInventoryFile $file): string => $file->path, $inventory->files);
        $this->assertSame(['.gitignore', 'README.md', 'site/guide.md', 'site/package-lock.json', 'site/package.json'], $paths);
        $this->assertFalse($inventory->files[1]->content);
        $this->assertTrue($inventory->files[2]->content);
        $this->assertSame(hash('sha256', 'Guide'), $inventory->files[2]->sha256);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $inventory->digest);
        $this->assertSame($inventory->digest, $this->inventory()->digest);
        // A different admitted commit with identical bytes must still change the evidence identity.
        $this->runGit('-c user.name=Fixture -c user.email=fixture@example.invalid commit --allow-empty -qm next');
        $this->revision = $this->runGit('rev-parse HEAD');
        $this->assertNotSame($inventory->digest, $this->inventory()->digest);
    }

    #[Test]
    public function supportsSha256TreesAndNumericAndUnicodePaths(): void
    {
        exec('rm -rf ' . escapeshellarg($this->root . '/.git'));
        $this->runGit('init -q --object-format=sha256');
        mkdir($this->root . '/site/0');
        file_put_contents($this->root . '/site/0/á.md', 'Unicode');
        file_put_contents($this->root . '/site/1', '');
        $this->commitChanges();
        $inventory = $this->inventory();
        $this->assertSame(64, \strlen($inventory->revision));
        $this->assertSame(64, \strlen($inventory->tree));
        $this->assertSame('site/0/á.md', $inventory->files[2]->path);
        $this->assertSame(hash('sha256', 'Unicode'), $inventory->files[2]->sha256);
        $this->assertSame(hash('sha256', ''), $inventory->files[3]->sha256);
    }

    #[Group('fail-closed')]
    #[Test]
    public function refusesAnInputLargerThanItsBoundBeforeReading(): void
    {
        $file = fopen($this->root . '/site/guide.md', 'rb+');
        $this->assertIsResource($file);
        $this->assertTrue(ftruncate($file, PortalFileDigest::MAX_FILE_BYTES + 1));
        fclose($file);
        $this->expectException(DocumentationProvenanceException::class);
        $this->expectExceptionMessage('Portal inventory exceeds its supported bounds.');
        $this->inventory();
    }

    #[Group('fail-closed')]
    #[Test]
    public function refusesMalformedObjectIdentitiesBeforeGitRuns(): void
    {
        $this->revision = 'HEAD';
        $this->expectException(DocumentationProvenanceException::class);
        $this->expectExceptionMessage('Invalid Git revision.');
        $this->inventory();
    }

    #[Group('fail-closed')]
    #[Test]
    #[DataProvider('changes')]
    public function refusesModifiedOrAdditionalInputs(string $change): void
    {
        $path = $this->root . '/site/guide.md';
        match ($change) {
            'modified' => file_put_contents($path, 'Changed'),
            'mode' => chmod($path, 0o755),
            'missing' => unlink($path),
            'untracked' => file_put_contents($this->root . '/extra.md', 'Extra'),
            'ignored' => file_put_contents($this->root . '/ignored.txt', 'Extra'),
            'empty directory' => mkdir($this->root . '/empty'),
            'hardlink' => link($path, $this->root . '/alias'),
            'symlink' => $this->replaceWithLink($path),
            'staged' => $this->stageExtra(),
            'output' => mkdir($this->root . '/site/dist'),
        };
        $this->expectException(DocumentationProvenanceException::class);
        $this->inventory();
    }

    /** @return iterable<string, array{string}> */
    public static function changes(): iterable
    {
        foreach (['modified', 'mode', 'missing', 'untracked', 'ignored', 'empty directory', 'hardlink', 'symlink', 'staged', 'output'] as $change) {
            yield $change => [$change];
        }
    }

    #[Group('fail-closed')]
    #[Test]
    public function refusesTheWrongExpectedRevision(): void
    {
        $this->revision = str_repeat('a', 40);
        $this->expectException(DocumentationProvenanceException::class);
        $this->inventory();
    }

    #[Group('fail-closed')]
    #[Test]
    public function refusesTheWrongExpectedTree(): void
    {
        $this->tree = str_repeat('a', 40);
        $this->expectException(DocumentationProvenanceException::class);
        $this->inventory();
    }

    #[Group('fail-closed')]
    #[Test]
    public function refusesAnUnpinnedGitExecutable(): void
    {
        $this->expectException(DocumentationProvenanceException::class);
        $this->inventory(str_repeat('0', 64));
    }

    #[Group('fail-closed')]
    #[Test]
    public function refusesExternalHardlinksEvenWithoutAnUntrackedEntry(): void
    {
        $outside = $this->root . '-alias';
        link($this->root . '/site/guide.md', $outside);

        try {
            $this->expectException(DocumentationProvenanceException::class);
            $this->inventory();
        } finally {
            unlink($outside);
        }
    }

    #[Group('fail-closed')]
    #[Test]
    public function refusesTrackedSymlinks(): void
    {
        symlink('README.md', $this->root . '/alias');
        $this->commitChanges();
        $this->expectException(DocumentationProvenanceException::class);
        $this->inventory();
    }

    #[Group('fail-closed')]
    #[Test]
    public function refusesControlCharactersInTrackedPaths(): void
    {
        file_put_contents($this->root . "/line\nfeed.md", 'Unsafe name');
        $this->commitChanges();
        $this->expectException(DocumentationProvenanceException::class);
        $this->inventory();
    }

    #[Group('fail-closed')]
    #[Test]
    public function refusesForgedTreeContentsEvenWithTheExpectedObjectName(): void
    {
        $oid = $this->runGit('rev-parse HEAD:README.md');
        $replacement = $this->runGit('rev-parse HEAD:site/guide.md');
        $command = 'git -C ' . escapeshellarg($this->root) . ' cat-file tree ' . $this->tree;
        $raw = shell_exec($command);
        $this->assertIsString($raw);
        $bytes = str_replace(hex2bin($oid), hex2bin($replacement), $raw);
        $this->assertNotSame($raw, $bytes);
        $object = $this->root . '/.git/objects/' . substr($this->tree, 0, 2) . '/' . substr($this->tree, 2);
        $this->assertTrue(chmod($object, 0o644));
        $this->assertNotFalse(file_put_contents($object, gzcompress('tree ' . \strlen($bytes) . "\0" . $bytes)));
        // Both the working bytes and the falsified listing agree, but the root hash does not.
        file_put_contents($this->root . '/README.md', 'Guide');
        $this->expectException(DocumentationProvenanceException::class);
        $this->inventory();
    }

    #[Group('fail-closed')]
    #[Test]
    public function independentlyRefusesACoherentlyForgedListingFromThePinnedReader(): void
    {
        $oid = $this->runGit('rev-parse HEAD:README.md');
        $replacement = $this->runGit('rev-parse HEAD:site/guide.md');
        $listing = shell_exec('git -C ' . escapeshellarg($this->root) . ' ls-tree -r -t -z HEAD');
        $this->assertIsString($listing);
        $forged = str_replace($oid, $replacement, $listing);
        $this->assertNotSame($listing, $forged);
        file_put_contents($this->root . '/README.md', 'Guide');
        $reader = $this->root . '-git';
        file_put_contents($reader, "#!/bin/sh\nif [ \"\$4\" = ls-tree ]; then printf %s "
            . escapeshellarg(base64_encode($forged)) . " | /usr/bin/base64 -d; else exec /usr/bin/git \"\$@\"; fi\n");
        chmod($reader, 0o700);
        $this->git = $reader;

        try {
            $this->expectException(DocumentationProvenanceException::class);
            $this->expectExceptionMessage('Checkout does not match the expected candidate.');
            $this->inventory();
        } finally {
            unlink($reader);
        }
    }

    #[Test]
    public function ignoresReplacementRefsThatWouldChangeTheCandidateTree(): void
    {
        $original = $this->revision;
        $originalTree = $this->tree;
        file_put_contents($this->root . '/README.md', 'Replacement');
        $this->commitChanges();
        $replacement = $this->revision;
        $this->runGit('reset --hard ' . $original);
        $this->runGit('replace ' . $original . ' ' . $replacement);
        $this->revision = $original;
        $this->tree = $originalTree;
        $this->assertSame(hash('sha256', 'Repository'), $this->inventory()->files[1]->sha256);
    }

    #[Test]
    public function bindsTheOutputToTheSourceAndComparesExactBytes(): void
    {
        $source = $this->inventory();
        $scope = $this->scope();
        $this->writeArtifact($scope->output);
        $first = PortalOutputInventory::capture($scope, $source);
        $this->assertSame($source->digest, $first->sourceDigest);
        $this->assertSame(['0', 'assets/á.svg', 'index.html'], array_map(static fn(PortalArtifactFile $file): string => $file->path, $first->files));
        $this->assertSame(hash('sha256', '<h1>Guide</h1>'), $first->files[2]->sha256);
        $this->assertSame(14, $first->files[2]->bytes);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $first->artifactDigest);
        $repeat = $this->root . '/repeat';
        $this->writeArtifact($repeat, true);
        $first->verify($repeat);
        chmod($repeat . '/index.html', 0o755);
        $first->verify($repeat);
        $this->assertSame($first->digest, PortalOutputInventory::capture($scope, $source)->digest);
    }

    #[Test]
    public function identicalArtifactsFromDistinctSourcesRetainDistinctEvidence(): void
    {
        $firstSource = $this->inventory();
        $this->runGit('-c user.name=Fixture -c user.email=fixture@example.invalid commit --allow-empty -qm next');
        $this->revision = $this->runGit('rev-parse HEAD');
        $secondSource = $this->inventory();
        $scope = $this->scope();
        $this->writeArtifact($scope->output);
        $first = PortalOutputInventory::capture($scope, $firstSource);
        $second = PortalOutputInventory::capture($scope, $secondSource);
        $this->assertSame($first->artifactDigest, $second->artifactDigest);
        $this->assertNotSame($first->digest, $second->digest);
    }

    #[Group('fail-closed')]
    #[Test]
    public function refusesAnOutputWithAnotherOwnerPolicy(): void
    {
        $source = $this->inventory();
        $bytes = PortalPolicyTest::document(['project_root' => 'site', 'output' => 'other']);
        $scope = PortalScope::resolve($bytes, hash('sha256', $bytes), $this->root, 'KaririCode-PHP/documentation');
        $this->writeArtifact($scope->output);
        $this->expectException(DocumentationProvenanceException::class);
        $this->expectExceptionMessage('Checkout does not match the expected candidate.');
        PortalOutputInventory::capture($scope, $source);
    }

    #[Group('fail-closed')]
    #[Test]
    #[DataProvider('outputChanges')]
    public function refusesMissingAdditionalChangedAndRenamedPublishedFiles(string $change): void
    {
        $source = $this->inventory();
        $scope = $this->scope();
        $this->writeArtifact($scope->output);
        $expected = PortalOutputInventory::capture($scope, $source);
        $repeat = $this->root . '/repeat';
        $this->writeArtifact($repeat);
        match ($change) {
            'changed' => file_put_contents($repeat . '/index.html', '<h1>Other</h1>'),
            'missing' => unlink($repeat . '/index.html'),
            'added' => file_put_contents($repeat . '/added.html', 'Extra'),
            'renamed' => rename($repeat . '/index.html', $repeat . '/guide.html'),
        };
        $this->expectException(DocumentationProvenanceException::class);
        $this->expectExceptionMessage('Materialized output does not match the expected artifact.');
        $expected->verify($repeat);
    }

    /** @return iterable<string, array{string}> */
    public static function outputChanges(): iterable
    {
        foreach (['changed', 'missing', 'added', 'renamed'] as $change) {
            yield $change => [$change];
        }
    }

    #[Group('fail-closed')]
    #[Test]
    #[DataProvider('unsafeOutputs')]
    public function refusesUnsafeArtifactEntries(string $change): void
    {
        $source = $this->inventory();
        $scope = $this->scope();
        $this->writeArtifact($scope->output);
        match ($change) {
            'symlink' => symlink('index.html', $scope->output . '/alias'),
            'directory link' => symlink('assets', $scope->output . '/alias'),
            'hardlink' => link($scope->output . '/index.html', $scope->output . '/alias'),
            'fifo' => posix_mkfifo($scope->output . '/fifo', 0o600),
            'control' => file_put_contents($scope->output . "/line\nfeed", 'unsafe'),
            'metadata' => mkdir($scope->output . '/.git'),
            'backslash' => file_put_contents($scope->output . '/back\\slash', 'unsafe'),
        };
        $this->expectException(DocumentationProvenanceException::class);
        PortalOutputInventory::capture($scope, $source);
    }

    /** @return iterable<string, array{string}> */
    public static function unsafeOutputs(): iterable
    {
        foreach (['symlink', 'directory link', 'hardlink', 'fifo', 'control', 'metadata', 'backslash'] as $change) {
            yield $change => [$change];
        }
    }

    #[Group('fail-closed')]
    #[Test]
    public function refusesAnEmptyOutput(): void
    {
        $source = $this->inventory();
        $scope = $this->scope();
        $this->expectException(DocumentationProvenanceException::class);
        mkdir($scope->output);
        PortalOutputInventory::capture($scope, $source);
    }

    #[Group('fail-closed')]
    #[Test]
    public function refusesAnAbsentOutput(): void
    {
        $source = $this->inventory();
        $scope = $this->scope();
        $this->expectException(DocumentationProvenanceException::class);
        PortalOutputInventory::capture($scope, $source);
    }

    #[Group('fail-closed')]
    #[Test]
    public function refusesASymlinkedMaterializationRoot(): void
    {
        $source = $this->inventory();
        $scope = $this->scope();
        $this->writeArtifact($scope->output);
        $expected = PortalOutputInventory::capture($scope, $source);
        $alias = $this->root . '/alias';
        symlink($scope->output, $alias);
        $this->expectException(DocumentationProvenanceException::class);
        $expected->verify($alias);
    }

    #[Group('fail-closed')]
    #[Test]
    public function refusesAFilesystemRootAsMaterialization(): void
    {
        $this->expectException(DocumentationProvenanceException::class);
        PortalArtifactTree::inventory('/');
    }

    #[Group('fail-closed')]
    #[Test]
    public function refusesAFileExceedingTheRemainingTotalBudget(): void
    {
        $scope = $this->scope();
        $this->writeArtifact($scope->output);
        $this->expectException(DocumentationProvenanceException::class);
        $this->expectExceptionMessage('Portal inventory exceeds its supported bounds.');
        PortalFileDigest::measureArtifact($scope->output, 'index.html', 13);
    }

    #[Group('fail-closed')]
    #[Test]
    public function refusesOversizedArtifactBeforeReading(): void
    {
        $source = $this->inventory();
        $scope = $this->scope();
        $this->writeArtifact($scope->output);
        $stream = fopen($scope->output . '/large', 'wb');
        $this->assertIsResource($stream);
        $this->assertTrue(ftruncate($stream, PortalFileDigest::MAX_FILE_BYTES + 1));
        fclose($stream);
        $this->expectException(DocumentationProvenanceException::class);
        $this->expectExceptionMessage('Portal inventory exceeds its supported bounds.');
        PortalOutputInventory::capture($scope, $source);
    }

    private function writeArtifact(string $root, bool $reverse = false): void
    {
        mkdir($root);
        mkdir($root . '/assets');
        $files = ['index.html' => '<h1>Guide</h1>', 'assets/á.svg' => '<svg/>', '0' => ''];
        foreach ($reverse ? array_reverse($files, true) : $files as $path => $bytes) {
            file_put_contents($root . '/' . $path, $bytes);
        }
    }

    #[Test]
    public function independentlyVerifiesScopeBytesAndEveryDeclaredTool(): void
    {
        [$scope, $context, $tools, $output] = $this->scopeVerification();
        $report = new PortalScopeVerifier()->verify($scope, $context, $tools, $output);
        $this->assertSame(json_encode([
            'schema_version' => '1.0',
            'control' => 'scope',
            'context_digest' => $context->digest,
            'source_digest' => $context->source->digest,
            'artifact_digest' => $context->output->artifactDigest,
            'owner_digest' => $scope->ownerDigest,
            'toolchain' => $scope->policy->toolchain,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), $report);
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('scopeFailures')]
    public function refusesIncompleteOrSubstitutedScopeEvidence(string $failure, string $exception): void
    {
        [$scope, $context, $tools, $output] = $this->scopeVerification();
        match ($failure) {
            'missing tool' => $tools = ['git' => $this->git],
            'extra tool' => $tools['extra'] = $this->git,
            'wrong digest' => $tools['scanner'] = $this->git,
            'modified source' => file_put_contents($scope->root . '/guide.md', 'Changed'),
            'modified output' => file_put_contents($output . '/index.html', 'Changed'),
        };
        $this->expectException($exception);
        new PortalScopeVerifier()->verify($scope, $context, $tools, $output);
    }

    /** @return iterable<string, array{string, class-string<Throwable>}> */
    public static function scopeFailures(): iterable
    {
        foreach (['missing tool', 'extra tool'] as $failure) {
            yield $failure => [$failure, InvalidTrustedPolicyException::class];
        }
        foreach (['wrong digest', 'modified source', 'modified output'] as $failure) {
            yield $failure => [$failure, DocumentationProvenanceException::class];
        }
    }

    /** @return array{PortalScope, PortalEvidenceContext, array<string, string>, string} */
    private function scopeVerification(): array
    {
        $tools = ['git' => $this->git, 'scanner' => '/usr/bin/true'];
        $bytes = PortalPolicyTest::document([
            'project_root' => 'site',
            'toolchain' => array_map(static fn(string $path): string|false => hash_file('sha256', $path), $tools),
        ]);
        $owner = hash('sha256', $bytes);
        $scope = PortalScope::resolve($bytes, $owner, $this->root, 'KaririCode-PHP/documentation');
        $source = PortalInventory::capture($scope, $this->revision, $this->tree, $this->git);
        $this->writeArtifact($scope->output);
        $context = PortalEvidenceContext::bind($source, PortalOutputInventory::capture($scope, $source), self::registry($scope), str_repeat('1', 32));
        $clone = $this->root . '/independent';
        $this->runGit('clone --no-hardlinks -q . ' . escapeshellarg($clone));
        $independent = PortalScope::resolve($bytes, $owner, $clone, 'KaririCode-PHP/documentation');

        return [$independent, $context, $tools, $scope->output];
    }

    #[Test]
    public function verifiesAnActualIndependentBuildAndRetainsItsRawOutput(): void
    {
        [$scope, $context, $tools, $plan] = $this->buildVerification('success');
        $digest = $plan->digest($context, $tools);
        $report = new PortalBuildVerifier($plan, $digest)->verify($scope, $context, $tools);
        $this->assertSame(json_encode([
            'schema_version' => '1.0',
            'control' => 'build',
            'context_digest' => $context->digest,
            'plan_digest' => $digest,
            'artifact_digest' => $context->output->artifactDigest,
            'exit_code' => 0,
            'stdout_base64' => base64_encode('built'),
            'stderr_base64' => base64_encode('diagnostic'),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), $report);
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('buildFailures')]
    public function refusesIncompleteOrChangedBuilds(string $failure, string $exception): void
    {
        [$scope, $context, $tools, $plan] = $this->buildVerification($failure);
        $digest = $plan->digest($context, $tools);
        $plan = match ($failure) {
            'changed argument' => new PortalBuildPlan('builder', ['-c', 'exit 0'], $plan->environment, $plan->budget),
            'changed environment' => new PortalBuildPlan('builder', $plan->arguments, ['LC_ALL' => 'C'], $plan->budget),
            'changed budget' => new PortalBuildPlan('builder', $plan->arguments, $plan->environment, new ExecutionBudget(1, 1024)),
            'wrong verifier' => new PortalBuildPlan('git', $plan->arguments, $plan->environment, $plan->budget),
            default => $plan,
        };
        if ('preexisting output' === $failure) {
            $this->writeArtifact($scope->output);
        }
        if ('changed executable' === $failure) {
            $tools['builder'] = $this->git;
            $digest = $plan->digest($context, $tools);
        }
        $this->expectException($exception);
        new PortalBuildVerifier($plan, $digest)->verify($scope, $context, $tools);
    }

    /** @return iterable<string, array{string, class-string<Throwable>}> */
    public static function buildFailures(): iterable
    {
        foreach (['changed argument', 'changed environment', 'changed budget', 'wrong verifier', 'oversize budget'] as $failure) {
            yield $failure => [$failure, InvalidTrustedPolicyException::class];
        }
        foreach (['nonzero', 'no output', 'changed output', 'changed input', 'preexisting output', 'changed executable', 'timeout'] as $failure) {
            yield $failure => [$failure, DocumentationProvenanceException::class];
        }
    }

    /** @return array{PortalScope, PortalEvidenceContext, array<string, string>, PortalBuildPlan} */
    private function buildVerification(string $failure): array
    {
        $tools = ['git' => $this->git, 'builder' => '/usr/bin/dash'];
        $bytes = PortalPolicyTest::document([
            'project_root' => 'site',
            'toolchain' => array_map(static fn(string $path): string|false => hash_file('sha256', $path), $tools),
        ]);
        $owner = hash('sha256', $bytes);
        $scope = PortalScope::resolve($bytes, $owner, $this->root, 'KaririCode-PHP/documentation');
        $source = PortalInventory::capture($scope, $this->revision, $this->tree, $this->git);
        $this->writeArtifact($scope->output);
        $bindings = array_fill_keys($scope->policy->required, 'git');
        $bindings['build'] = 'builder';
        $bindings['content'] = 'builder';
        $bindings['examples'] = 'builder';
        $bindings['security'] = 'builder';
        $bindings['browser'] = 'builder';
        $bindings['publication'] = 'builder';
        ksort($bindings, SORT_STRING);
        $registry = json_encode(['schema_version' => '1.0', 'owner_digest' => $owner, 'bindings' => $bindings], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $context = PortalEvidenceContext::bind($source, PortalOutputInventory::capture($scope, $source), PortalVerifierRegistry::load($scope, $registry, hash('sha256', $registry)), str_repeat('1', 32));
        $clone = $this->root . '/independent';
        $this->runGit('clone --no-hardlinks -q . ' . escapeshellarg($clone));
        $independent = PortalScope::resolve($bytes, $owner, $clone, 'KaririCode-PHP/documentation');
        $script = 'set -e; /usr/bin/mkdir -p dist/assets; printf "<h1>Guide</h1>" > dist/index.html; printf "<svg/>" > dist/assets/á.svg; : > dist/0; printf built; printf diagnostic >&2';
        $script = match ($failure) {
            'nonzero' => $script . '; exit 1',
            'no output' => 'exit 0',
            'changed output' => $script . '; printf Other > dist/index.html',
            'changed input' => $script . '; printf Other > guide.md',
            'timeout' => 'while :; do :; done',
            default => $script,
        };
        $budget = new ExecutionBudget('timeout' === $failure ? 15 : 3000, 'oversize budget' === $failure ? 8_388_609 : 1024);

        return [$independent, $context, $tools, new PortalBuildPlan('builder', ['-c', $script], ['LC_ALL' => 'C', 'LANG' => 'C'], $budget)];
    }

    #[Test]
    public function retainsSeparateReviewReceipts(): void
    {
        [$scope, $context, $tools] = $this->buildVerification('success');
        $this->writeArtifact($scope->output);
        foreach (['content', 'examples', 'security', 'browser', 'publication'] as $control) {
            $plan = new PortalReviewPlan($control, 'builder', ['-c', 'printf reviewed'], [], new ExecutionBudget(3000, 1024));
            $digest = $plan->digest($context, $tools);
            $report = new PortalReviewVerifier($plan, $digest)->verify($scope, $context, $tools);
            $this->assertSame(json_encode([
                'schema_version' => '1.0',
                'control' => $control,
                ...('publication' === $control ? ['phase' => 'pre-promotion'] : []),
                'context_digest' => $context->digest,
                'plan_digest' => $digest,
                'artifact_digest' => $context->output->artifactDigest,
                'exit_code' => 0,
                'stdout_base64' => base64_encode('reviewed'),
                'stderr_base64' => '',
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), $report);
        }
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('reviewFailures')]
    public function refusesUnboundOrInvalidReviewReceipts(string $failure, string $exception): void
    {
        [$scope, $context, $tools] = $this->buildVerification('success');
        $this->writeArtifact($scope->output);
        $script = match ($failure) {
            'empty' => 'exit 0',
            'nonzero' => 'printf reviewed; exit 1',
            'changed source' => 'printf changed > guide.md; printf reviewed',
            'changed output' => 'printf changed > dist/index.html; printf reviewed',
            'timeout' => 'while :; do :; done',
            default => 'printf reviewed',
        };
        $plan = new PortalReviewPlan('content', 'builder', ['-c', $script], [], new ExecutionBudget('timeout' === $failure ? 15 : 3000, 1024));
        $digest = $plan->digest($context, $tools);
        $plan = match ($failure) {
            'wrong control' => new PortalReviewPlan('security', 'builder', $plan->arguments, [], $plan->budget),
            'unsupported control' => new PortalReviewPlan('dependencies', 'builder', $plan->arguments, [], $plan->budget),
            'wrong verifier' => new PortalReviewPlan('content', 'git', $plan->arguments, [], $plan->budget),
            'changed arguments' => new PortalReviewPlan('content', 'builder', ['-c', 'printf other'], [], $plan->budget),
            'changed environment' => new PortalReviewPlan('content', 'builder', $plan->arguments, ['LC_ALL' => 'C'], $plan->budget),
            default => $plan,
        };
        if ('prior artifact mismatch' === $failure) {
            file_put_contents($scope->output . '/index.html', 'Other');
        }
        if ('wrong context' === $failure) {
            $context = PortalEvidenceContext::bind($context->source, $context->output, $context->registry, str_repeat('2', 32));
        }
        $this->expectException($exception);
        new PortalReviewVerifier($plan, $digest)->verify($scope, $context, $tools);
    }

    /** @return iterable<string, array{string, class-string<Throwable>}> */
    public static function reviewFailures(): iterable
    {
        foreach (['wrong control', 'unsupported control', 'wrong verifier', 'changed arguments', 'changed environment', 'wrong context'] as $failure) {
            yield $failure => [$failure, InvalidTrustedPolicyException::class];
        }
        foreach (['empty', 'nonzero', 'changed source', 'changed output', 'prior artifact mismatch', 'timeout'] as $failure) {
            yield $failure => [$failure, DocumentationProvenanceException::class];
        }
    }

    #[Test]
    public function bindsPostPromotionBytesToTheExactPassingPrePromotionSet(): void
    {
        [$scope, $context, $tools] = $this->buildVerification('success');
        $published = $this->root . '/published';
        $this->writeArtifact($published);
        $set = PortalControlSet::verify($context, self::verifiedRecords($context));
        $receipt = 'Independent acquisition fixture';
        $digest = hash('sha256', $receipt);
        $report = new PortalPublicationVerifier($set, $set->digest)->verify($scope, $context, $tools, new PortalAcquisitionReceipt($published, $receipt, $digest));
        $this->assertSame(json_encode([
            'schema_version' => '1.0',
            'control' => 'publication',
            'phase' => 'post-promotion',
            'context_digest' => $context->digest,
            'pre_promotion_digest' => $set->digest,
            'artifact_digest' => $context->output->artifactDigest,
            'acquisition_digest' => $digest,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), $report);
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('publicationFailures')]
    public function refusesInvalidPostPromotionEvidence(string $failure): void
    {
        [$scope, $context, $tools] = $this->buildVerification('success');
        $published = $this->root . '/published';
        $this->writeArtifact($published);
        $this->writeArtifact($scope->output);
        $outcomes = match ($failure) {
            'failed' => ['security' => PortalControlOutcome::Fail],
            'blocked' => ['publication' => PortalControlOutcome::Blocked],
            'not run' => ['browser' => PortalControlOutcome::NotRun],
            default => [],
        };
        $set = PortalControlSet::verify($context, self::verifiedRecords($context, $outcomes));
        $setDigest = 'wrong set' === $failure ? str_repeat('0', 64) : $set->digest;
        $receipt = 'Independent acquisition fixture';
        $digest = hash('sha256', $receipt);
        if ('stale context' === $failure) {
            $context = PortalEvidenceContext::bind($context->source, $context->output, $context->registry, str_repeat('2', 32));
        }
        if ('empty receipt' === $failure) {
            $receipt = '';
            $digest = hash('sha256', $receipt);
        }
        if ('modified receipt' === $failure) {
            $receipt .= ' changed';
        }
        if ('candidate output' === $failure) {
            $published = $scope->output;
        }
        if ('aliased output' === $failure) {
            symlink($published, $this->root . '/alias');
            $published = $this->root . '/alias';
        }
        if ('modified artifact' === $failure) {
            file_put_contents($published . '/index.html', 'Other');
        }
        if ('missing file' === $failure) {
            unlink($published . '/index.html');
        }
        if ('extra file' === $failure) {
            file_put_contents($published . '/extra.html', 'Other');
        }
        $this->expectException(DocumentationProvenanceException::class);
        new PortalPublicationVerifier($set, $setDigest)->verify($scope, $context, $tools, new PortalAcquisitionReceipt($published, $receipt, $digest));
    }

    /** @return iterable<string, array{string}> */
    public static function publicationFailures(): iterable
    {
        foreach (['failed', 'blocked', 'not run', 'wrong set', 'stale context', 'empty receipt', 'modified receipt', 'candidate output', 'aliased output', 'modified artifact', 'missing file', 'extra file'] as $failure) {
            yield $failure => [$failure];
        }
    }

    #[Test]
    public function distinguishesPromotionReadinessFromVerifiedPublication(): void
    {
        [$scope, $context, $tools, $evidence] = $this->promotionFixture();
        $gate = new PortalAdmissionGate();
        $prior = $gate->prepare($scope, $context, $tools, $evidence);
        $this->assertSame(PortalAdmissionResult::ReadyForPromotion, $prior->result);
        $published = $this->root . '/published';
        $this->writeArtifact($published);
        $acquisition = new PortalAcquisitionReceipt($published, 'retrieval fixture', hash('sha256', 'retrieval fixture'));
        $records = array_map(static fn(PortalControlEvidence $item): PortalControlRecord => $item->verify($context), $evidence->controls);
        $set = PortalControlSet::verify($context, $records);
        $report = new PortalPublicationVerifier($set, $set->digest)->verify($scope, $context, $tools, $acquisition);
        $post = self::portalEvidence($context, 'publication', $report);
        $result = $gate->complete($scope, $context, $tools, new PortalPostPromotionEvidence($evidence, $prior->digest, $acquisition, $post));
        $this->assertSame(PortalAdmissionResult::PublicationVerified, $result->result);
        $this->assertNotSame($prior->digest, $result->digest);
        $this->assertSame($context->output->artifactDigest, $result->artifactDigest);
    }

    #[Test]
    #[DataProvider('postOutcomes')]
    public function doesNotConvertNonPassingPostReviewToSuccess(PortalControlOutcome $outcome, PortalAdmissionResult $expected): void
    {
        [$scope, $context, $tools, $evidence] = $this->promotionFixture();
        $gate = new PortalAdmissionGate();
        $prior = $gate->prepare($scope, $context, $tools, $evidence);
        $published = $this->root . '/published';
        $this->writeArtifact($published);
        $acquisition = new PortalAcquisitionReceipt($published, 'retrieval fixture', hash('sha256', 'retrieval fixture'));
        $records = array_map(static fn(PortalControlEvidence $item): PortalControlRecord => $item->verify($context), $evidence->controls);
        $set = PortalControlSet::verify($context, $records);
        $report = new PortalPublicationVerifier($set, $set->digest)->verify($scope, $context, $tools, $acquisition);
        $post = self::portalEvidence($context, 'publication', $report, $outcome);
        $result = $gate->complete($scope, $context, $tools, new PortalPostPromotionEvidence($evidence, $prior->digest, $acquisition, $post));
        $this->assertSame($expected, $result->result);
    }

    /** @return iterable<string, array{PortalControlOutcome, PortalAdmissionResult}> */
    public static function postOutcomes(): iterable
    {
        yield 'failed' => [PortalControlOutcome::Fail, PortalAdmissionResult::Rejected];
        yield 'blocked' => [PortalControlOutcome::Blocked, PortalAdmissionResult::Incomplete];
        yield 'not run' => [PortalControlOutcome::NotRun, PortalAdmissionResult::Incomplete];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('completionFailures')]
    public function refusesUnverifiedPublicationCompletion(string $failure, string $exception): void
    {
        [$scope, $context, $tools, $evidence] = $this->promotionFixture();
        $gate = new PortalAdmissionGate();
        $prior = $gate->prepare($scope, $context, $tools, $evidence);
        $published = $this->root . '/published';
        $this->writeArtifact($published);
        $acquisition = new PortalAcquisitionReceipt($published, 'retrieval fixture', hash('sha256', 'retrieval fixture'));
        $records = array_map(static fn(PortalControlEvidence $item): PortalControlRecord => $item->verify($context), $evidence->controls);
        $set = PortalControlSet::verify($context, $records);
        $report = new PortalPublicationVerifier($set, $set->digest)->verify($scope, $context, $tools, $acquisition);
        $post = self::portalEvidence($context, 'publication', $report);
        if ('pre record' === $failure) {
            $post = $evidence->controls[7];
        }
        if ('other control' === $failure) {
            $post = self::portalEvidence($context, 'browser', $report);
        }
        if ('changed receipt' === $failure) {
            $post = self::portalEvidence($context, 'publication', str_replace($acquisition->expectedDigest, str_repeat('0', 64), $report));
        }
        if ('changed published file' === $failure) {
            file_put_contents($published . '/index.html', 'altered');
        }
        $digest = 'wrong prior decision' === $failure ? str_repeat('0', 64) : $prior->digest;
        $this->expectException($exception);
        $gate->complete($scope, $context, $tools, new PortalPostPromotionEvidence($evidence, $digest, $acquisition, $post));
    }

    /** @return iterable<string, array{string, class-string<Throwable>}> */
    public static function completionFailures(): iterable
    {
        foreach (['pre record', 'other control', 'changed receipt'] as $case) {
            yield $case => [$case, InvalidEvidenceReportException::class];
        }
        yield 'wrong prior decision' => ['wrong prior decision', InvalidEvidenceContextException::class];
        yield 'changed published file' => ['changed published file', DocumentationProvenanceException::class];
    }

    #[Test]
    #[DataProvider('promotionOutcomes')]
    public function preservesNonPassingEvidence(string $failure, PortalAdmissionResult $expected): void
    {
        [$scope, $context, $tools, $evidence] = $this->promotionFixture($failure);
        $this->assertSame($expected, new PortalAdmissionGate()->prepare($scope, $context, $tools, $evidence)->result);
    }

    /** @return iterable<string, array{string, PortalAdmissionResult}> */
    public static function promotionOutcomes(): iterable
    {
        yield 'failed' => ['fail', PortalAdmissionResult::Rejected];
        yield 'blocked' => ['blocked', PortalAdmissionResult::Incomplete];
        yield 'not run' => ['not_run', PortalAdmissionResult::Incomplete];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('promotionFailures')]
    public function refusesInvalidPrePromotionEvidence(string $failure, string $exception): void
    {
        $this->expectException($exception);
        [$scope, $context, $tools, $evidence] = $this->promotionFixture($failure);
        new PortalAdmissionGate()->prepare($scope, $context, $tools, $evidence);
    }

    /** @return iterable<string, array{string, class-string<Throwable>}> */
    public static function promotionFailures(): iterable
    {
        foreach (['duplicate', 'missing', 'malformed', 'duplicate report member', 'wrong control', 'wrong report context', 'wrong artifact', 'bad exit', 'post phase', 'bad base64', 'missing stdout', 'wrong scope source', 'wrong tools', 'empty receipt'] as $case) {
            yield $case => [$case, InvalidEvidenceReportException::class];
        }
        yield 'wrong set' => ['wrong set', InvalidEvidenceContextException::class];
        yield 'stale applicability' => ['stale applicability', InvalidTrustedPolicyException::class];
        yield 'control excluded' => ['control excluded', InvalidTrustedPolicyException::class];
        yield 'no reason' => ['no reason', InvalidTrustedPolicyException::class];
        yield 'wrong applicability pin' => ['wrong applicability pin', InvalidTrustedPolicyException::class];
        yield 'malformed applicability' => ['malformed applicability', InvalidTrustedPolicyException::class];
        yield 'noncanonical applicability' => ['noncanonical applicability', InvalidTrustedPolicyException::class];
        yield 'replayed applicability' => ['replayed applicability', InvalidEvidenceContextException::class];
        yield 'changed source' => ['changed source', DocumentationProvenanceException::class];
        yield 'changed artifact' => ['changed artifact', DocumentationProvenanceException::class];
    }

    #[Test]
    #[DataProvider('scopeReportRequests')]
    public function producesProtectedScopeReportBeforeControlRecordsExist(string $failure, int $expected): void
    {
        [$scope, $context, $tools, $evidence] = $this->promotionFixture();
        $directory = $this->root . '/host-evidence';
        mkdir($directory, 0o700);
        $pristine = $this->root . '/host-pristine';
        $this->runGit('clone --no-hardlinks -q . ' . escapeshellarg($pristine));
        $policy = PortalPolicyTest::document(['project_root' => 'site', 'toolchain' => $scope->policy->toolchain]);
        $registry = json_encode([
            'schema_version' => '1.0',
            'owner_digest' => $scope->ownerDigest,
            'bindings' => $context->registry->bindings,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        file_put_contents($directory . '/policy.json', $policy);
        file_put_contents($directory . '/registry.json', $registry);
        $data = [
            'schema_version' => '1.0',
            'repository' => $scope->policy->repository,
            'pristine' => $pristine,
            'built' => $scope->checkout,
            'revision' => $context->source->revision,
            'tree' => $context->source->tree,
            'run_id' => $context->runId,
            'policy_sha256' => $scope->ownerDigest,
            'registry_sha256' => $context->registry->digest,
            'tools' => $tools,
        ];
        $this->alterScopeReportRequest($data, $scope, $pristine, $failure);
        $request = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $file = $directory . '/request.json';
        file_put_contents($file, $request);
        file_put_contents($directory . '/composer.json', '{}');
        file_put_contents($directory . '/devkit.php', "<?php file_put_contents(__DIR__ . '/configuration-loaded', 'yes'); return [];");
        $digest = 'wrong digest' === $failure ? str_repeat('0', 64) : hash('sha256', $request);
        $phar = getenv('KCODE_PORTAL_TEST_PHAR');
        $executable = false === $phar ? \dirname(__DIR__, 3) . '/bin/kcode' : $phar;
        $process = proc_open([PHP_BINARY, $executable, '--no-docker', 'evidence', 'portal-scope-report', $file, $digest], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $directory);
        self::assertIsResource($process);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        self::assertSame($expected, proc_close($process), (string) $stderr);
        self::assertFileDoesNotExist($directory . '/configuration-loaded');
        self::assertSame([], glob($directory . '/*.record.json'));
        if (2 === $expected) {
            self::assertSame('', $stdout);

            return;
        }
        $report = json_decode((string) $stdout, true, 16, JSON_THROW_ON_ERROR);
        self::assertIsArray($report);
        self::assertSame('scope', $report['control']);
        self::assertArrayNotHasKey('result', $report);
        self::assertSame($context->source->digest, $report['source_digest']);
        if ('changed artifact' === $failure) {
            self::assertNotSame($context->digest, $report['context_digest']);
            self::assertNotSame($context->output->artifactDigest, $report['artifact_digest']);

            return;
        }
        self::assertSame($context->digest, $report['context_digest']);
        self::assertSame($context->output->artifactDigest, $report['artifact_digest']);
        foreach ($evidence->controls as $control) {
            if ('scope' === $control->verify($context)->control) {
                self::assertSame($control->report, trim((string) $stdout));
            }
        }
    }

    /** @param array<string, mixed> $data */
    private function alterScopeReportRequest(array &$data, PortalScope $scope, string $pristine, string $failure): void
    {
        match ($failure) {
            'changed source' => file_put_contents($pristine . '/site/guide.md', 'tampered'),
            'changed built source' => file_put_contents($scope->root . '/guide.md', 'tampered'),
            'changed artifact' => file_put_contents($scope->output . '/index.html', 'changed output'),
            'wrong policy' => $data['policy_sha256'] = str_repeat('0', 64),
            'wrong registry' => $data['registry_sha256'] = str_repeat('0', 64),
            'same checkout' => $data['pristine'] = $data['built'],
            'extra key' => $data['records'] = [],
            'wrong tree' => $data['tree'] = str_repeat('0', 40),
            default => null,
        };
    }

    /** @return iterable<string, array{string, int}> */
    public static function scopeReportRequests(): iterable
    {
        yield 'success' => ['success', 0];
        yield 'new artifact changes context' => ['changed artifact', 0];
        foreach (['changed source', 'changed built source', 'wrong policy', 'wrong registry', 'same checkout', 'extra key', 'wrong tree', 'wrong digest'] as $failure) {
            yield $failure => [$failure, 2];
        }
    }

    #[Test]
    #[DataProvider('buildReportRequests')]
    public function producesProtectedBuildReportInSeparateCheckout(string $failure, int $expected): void
    {
        [$scope, $context, $tools, $plan] = $this->buildVerification($failure);
        $this->writeArtifact($scope->output);
        $directory = $this->root . '/host-evidence';
        mkdir($directory, 0o700);
        $pristine = $this->root . '/host-pristine';
        $repeat = $this->root . '/host-repeat';
        $this->runGit('clone --no-hardlinks -q . ' . escapeshellarg($pristine));
        $this->runGit('clone --no-hardlinks -q . ' . escapeshellarg($repeat));
        $policy = PortalPolicyTest::document(['project_root' => 'site', 'toolchain' => $scope->policy->toolchain]);
        file_put_contents($directory . '/policy.json', $policy);
        file_put_contents($directory . '/registry.json', json_encode([
            'schema_version' => '1.0',
            'owner_digest' => $scope->ownerDigest,
            'bindings' => $context->registry->bindings,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
        if ('modified built after repeat' === $failure) {
            $plan = new PortalBuildPlan($plan->verifier, ['-c', $plan->arguments[1] . '; printf altered > ' . escapeshellarg($scope->output . '/index.html')], $plan->environment, $plan->budget);
        }
        $pin = $plan->digest($context, $tools);
        $data = [
            'schema_version' => '1.0',
            'repository' => $scope->policy->repository,
            'pristine' => $pristine,
            'built' => $scope->checkout,
            'revision' => $context->source->revision,
            'tree' => $context->source->tree,
            'run_id' => $context->runId,
            'policy_sha256' => $scope->ownerDigest,
            'registry_sha256' => $context->registry->digest,
            'tools' => $tools,
            'repeat' => $repeat,
            'context_sha256' => $context->digest,
            'verifier' => $plan->verifier,
            'arguments' => $plan->arguments,
            'environment' => (object) $plan->environment,
            'timeout_ms' => $plan->budget->timeoutMs,
            'output_bytes' => $plan->budget->outputBytes,
            'plan_sha256' => $pin,
        ];
        $this->alterBuildReportRequest($data, $scope, $directory, $failure);
        $request = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $file = $directory . '/request.json';
        file_put_contents($file, $request);
        file_put_contents($directory . '/composer.json', '{}');
        file_put_contents($directory . '/devkit.php', "<?php file_put_contents(__DIR__ . '/configuration-loaded', 'yes'); return [];");
        $phar = getenv('KCODE_PORTAL_TEST_PHAR');
        $executable = false === $phar ? \dirname(__DIR__, 3) . '/bin/kcode' : $phar;
        $digest = 'wrong request' === $failure ? str_repeat('0', 64) : hash('sha256', $request);
        $process = proc_open([PHP_BINARY, $executable, '--no-docker', 'evidence', 'portal-build-report', $file, $digest], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $directory);
        self::assertIsResource($process);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        self::assertSame($expected, proc_close($process), (string) $stderr);
        self::assertFileDoesNotExist($directory . '/configuration-loaded');
        self::assertFileDoesNotExist($directory . '/unauthorized-execution');
        self::assertSame([], glob($directory . '/*.record.json'));
        if (2 === $expected) {
            self::assertSame('', $stdout);

            return;
        }
        self::assertFileDoesNotExist($pristine . '/site/dist/index.html');
        self::assertFileExists($repeat . '/site/dist/index.html');
        self::assertSame(file_get_contents($scope->output . '/index.html'), file_get_contents($repeat . '/site/dist/index.html'));
        self::assertSame(json_encode([
            'schema_version' => '1.0',
            'control' => 'build',
            'context_digest' => $context->digest,
            'plan_digest' => $pin,
            'artifact_digest' => $context->output->artifactDigest,
            'exit_code' => 0,
            'stdout_base64' => base64_encode('built'),
            'stderr_base64' => base64_encode('diagnostic'),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), trim((string) $stdout));
    }

    /** @param array<string, mixed> $data */
    private function alterBuildReportRequest(array &$data, PortalScope $scope, string $directory, string $failure): void
    {
        match ($failure) {
            'same built' => $data['repeat'] = $data['built'],
            'same pristine' => $data['repeat'] = $data['pristine'],
            'same evidence' => $data['repeat'] = $directory,
            'ancestor' => $data['repeat'] = $this->root,
            'wrong context' => $data['context_sha256'] = str_repeat('0', 64),
            'wrong plan' => $data['plan_sha256'] = str_repeat('0', 64),
            'changed arguments' => $data['arguments'] = ['-c', 'printf ran > ' . escapeshellarg($directory . '/unauthorized-execution')],
            'wrong arguments type' => $data['arguments'] = (object) [],
            'wrong environment type' => $data['environment'] = [],
            'changed artifact' => file_put_contents($scope->output . '/index.html', 'altered before repeat'),
            'changed original input' => file_put_contents($scope->root . '/guide.md', 'altered'),
            'changed repeat input' => file_put_contents(self::requestPath($data, 'repeat') . '/site/guide.md', 'altered'),
            'preexisting repeat output' => $this->writeArtifact(self::requestPath($data, 'repeat') . '/site/dist'),
            default => null,
        };
    }

    /** @param array<string, mixed> $data */
    private static function requestPath(array $data, string $field): string
    {
        self::assertIsString($data[$field]);

        return $data[$field];
    }

    /** @return iterable<string, array{string, int}> */
    public static function buildReportRequests(): iterable
    {
        yield 'success' => ['success', 0];
        foreach (['wrong request', 'same built', 'same pristine', 'same evidence', 'ancestor', 'wrong context', 'wrong plan', 'changed arguments', 'wrong arguments type', 'wrong environment type', 'changed artifact', 'changed original input', 'changed repeat input', 'preexisting repeat output', 'nonzero', 'no output', 'changed output', 'changed input', 'modified built after repeat', 'timeout'] as $failure) {
            yield $failure => [$failure, 2];
        }
    }

    #[Test]
    #[DataProvider('dependencyReportRequests')]
    public function producesProtectedDependencyReportInSeparateCheckout(string $failure, int $expected): void
    {
        [$scope, $context, $tools, $plan] = $this->dependencyVerification($failure);
        $this->writeArtifact($scope->output);
        $directory = $this->root . '/host-evidence';
        mkdir($directory, 0o700);
        $pristine = $this->root . '/host-pristine';
        $dependency = $this->root . '/host-dependencies';
        $this->runGit('clone --no-hardlinks -q . ' . escapeshellarg($pristine));
        $this->runGit('clone --no-hardlinks -q . ' . escapeshellarg($dependency));
        $policy = PortalPolicyTest::document(['project_root' => 'site', 'toolchain' => $scope->policy->toolchain]);
        file_put_contents($directory . '/policy.json', $policy);
        file_put_contents($directory . '/registry.json', json_encode([
            'schema_version' => '1.0',
            'owner_digest' => $scope->ownerDigest,
            'bindings' => $context->registry->bindings,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
        $pin = $plan->digest($context, $tools, []);
        $data = [
            'schema_version' => '1.0',
            'repository' => $scope->policy->repository,
            'pristine' => $pristine,
            'built' => $scope->checkout,
            'revision' => $context->source->revision,
            'tree' => $context->source->tree,
            'run_id' => $context->runId,
            'policy_sha256' => $scope->ownerDigest,
            'registry_sha256' => $context->registry->digest,
            'tools' => $tools,
            'dependency_checkout' => $dependency,
            'verifier' => $plan->verifier,
            'driver' => $plan->driver,
            'driver_sha256' => $plan->driverDigest,
            'configuration' => $plan->configuration,
            'configuration_sha256' => $plan->configurationDigest,
            'evidence_directory' => $plan->evidenceDirectory,
            'toolchain_manifest_sha256' => $plan->toolchainManifestDigest,
            'toolchain_lock_sha256' => $plan->toolchainLockDigest,
            'environment' => (object) [],
            'timeout_ms' => $plan->budget->timeoutMs,
            'output_bytes' => $plan->budget->outputBytes,
            'plan_sha256' => $pin,
        ];
        $this->alterDependencyReportRequest($data, $scope, $context, $tools, $plan, $failure);
        $request = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $file = $directory . '/request.json';
        file_put_contents($file, $request);
        file_put_contents($directory . '/composer.json', '{}');
        file_put_contents($directory . '/devkit.php', "<?php file_put_contents(__DIR__ . '/configuration-loaded', 'yes'); return [];");
        $phar = getenv('KCODE_PORTAL_TEST_PHAR');
        $executable = false === $phar ? \dirname(__DIR__, 3) . '/bin/kcode' : $phar;
        $digest = 'wrong request' === $failure ? str_repeat('0', 64) : hash('sha256', $request);
        $process = proc_open([PHP_BINARY, $executable, '--no-docker', 'evidence', 'portal-dependency-report', $file, $digest], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $directory);
        self::assertIsResource($process);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        self::assertSame($expected, proc_close($process), (string) $stderr);
        self::assertFileDoesNotExist($directory . '/configuration-loaded');
        self::assertSame([], glob($directory . '/*.record.json'));
        self::assertDirectoryDoesNotExist($scope->checkout . '/generated-audit');
        if (\in_array($failure, ['driver in pristine', 'driver in built'], true)) {
            self::assertDirectoryDoesNotExist($plan->evidenceDirectory);
        }
        if (2 === $expected) {
            self::assertSame('', $stdout);

            return;
        }
        self::assertFileDoesNotExist($pristine . '/site/dist/index.html');
        self::assertFileDoesNotExist($dependency . '/site/dist/index.html');
        self::assertFileExists($plan->evidenceDirectory . '/project-audit.stdout');
        $report = json_decode((string) $stdout, true, 16, JSON_THROW_ON_ERROR);
        self::assertIsArray($report);
        self::assertSame('dependencies', $report['control']);
        self::assertSame($context->digest, $report['context_digest']);
        self::assertSame($pin, $report['plan_digest']);
        self::assertSame(0, $report['exit_code']);
        self::assertArrayNotHasKey('result', $report);
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, string> $tools
     */
    private function alterDependencyReportRequest(array &$data, PortalScope $scope, PortalEvidenceContext $context, array $tools, PortalDependencyPlan $plan, string $failure): void
    {
        match ($failure) {
            'same built' => $data['dependency_checkout'] = $data['built'],
            'same pristine' => $data['dependency_checkout'] = $data['pristine'],
            'wrong invocation pin' => $data['plan_sha256'] = str_repeat('0', 64),
            'wrong environment type' => $data['environment'] = [],
            'changed environment' => $data['environment'] = (object) ['LC_ALL' => 'C'],
            'wrong timeout type' => $data['timeout_ms'] = '3000',
            'stale context' => $data['run_id'] = str_repeat('2', 32),
            'changed artifact' => file_put_contents($scope->output . '/index.html', 'altered'),
            'changed driver' => file_put_contents($plan->driver, 'exit 0'),
            'changed configuration' => file_put_contents($plan->configuration, 'false'),
            'preexisting evidence' => mkdir($plan->evidenceDirectory),
            'driver in pristine' => $this->moveDependencyDriverIntoCheckout($data, $context, $tools, $plan, 'pristine'),
            'driver in built' => $this->moveDependencyDriverIntoCheckout($data, $context, $tools, $plan, 'built'),
            'evidence in built' => $this->moveDependencyEvidenceIntoBuilt($data, $context, $tools, $plan),
            default => null,
        };
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, string> $tools
     */
    private function moveDependencyDriverIntoCheckout(array &$data, PortalEvidenceContext $context, array $tools, PortalDependencyPlan $plan, string $checkout): void
    {
        $driver = self::requestPath($data, $checkout) . '/driver.sh';
        copy($plan->driver, $driver);
        $altered = new PortalDependencyPlan($plan->verifier, $driver, $plan->driverDigest, $plan->configuration, $plan->configurationDigest, $plan->evidenceDirectory, $plan->toolchainManifestDigest, $plan->toolchainLockDigest, $plan->budget);
        $data['driver'] = $driver;
        $data['plan_sha256'] = $altered->digest($context, $tools, []);
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, string> $tools
     */
    private function moveDependencyEvidenceIntoBuilt(array &$data, PortalEvidenceContext $context, array $tools, PortalDependencyPlan $plan): void
    {
        $evidence = self::requestPath($data, 'built') . '/generated-audit';
        $altered = new PortalDependencyPlan($plan->verifier, $plan->driver, $plan->driverDigest, $plan->configuration, $plan->configurationDigest, $evidence, $plan->toolchainManifestDigest, $plan->toolchainLockDigest, $plan->budget);
        $data['evidence_directory'] = $evidence;
        $data['plan_sha256'] = $altered->digest($context, $tools, []);
    }

    /** @return iterable<string, array{string, int}> */
    public static function dependencyReportRequests(): iterable
    {
        yield 'success' => ['success', 0];
        foreach (['wrong request', 'same built', 'same pristine', 'wrong invocation pin', 'wrong environment type', 'changed environment', 'wrong timeout type', 'stale context', 'changed artifact', 'changed driver', 'changed configuration', 'preexisting evidence', 'driver in pristine', 'driver in built', 'evidence in built', 'nonzero', 'empty', 'changed source', 'missing artifact', 'tampered artifact', 'wrong lock', 'wrong scope', 'wrong count', 'vulnerable', 'raw vulnerability', 'raw duplicate', 'wrong plan', 'duplicate member', 'wrong role', 'wrong path'] as $failure) {
            yield $failure => [$failure, 2];
        }
    }

    #[Test]
    #[DataProvider('reviewReportRequests')]
    public function producesProtectedReviewReportWithPinnedPlan(string $control, string $failure, int $expected): void
    {
        [$scope, $context, $tools] = $this->promotionFixture();
        $directory = $this->root . '/host-evidence';
        mkdir($directory, 0o700);
        $pristine = $this->root . '/host-pristine';
        $this->runGit('clone --no-hardlinks -q . ' . escapeshellarg($pristine));
        $policy = PortalPolicyTest::document(['project_root' => 'site', 'toolchain' => $scope->policy->toolchain]);
        file_put_contents($directory . '/policy.json', $policy);
        file_put_contents($directory . '/registry.json', json_encode([
            'schema_version' => '1.0',
            'owner_digest' => $scope->ownerDigest,
            'bindings' => $context->registry->bindings,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
        $script = match ($failure) {
            'nonzero' => 'printf reviewed; exit 1',
            'empty' => 'exit 0',
            'changed output' => 'printf altered > dist/index.html; printf reviewed',
            'changed input' => 'printf altered > guide.md; printf reviewed',
            default => 'printf reviewed; printf diagnostic >&2',
        };
        $plan = new PortalReviewPlan($control, 'builder', ['-c', $script], [], new ExecutionBudget(3000, 1024));
        $pin = $plan->digest($context, $tools);
        $data = [
            'schema_version' => '1.0',
            'repository' => $scope->policy->repository,
            'pristine' => $pristine,
            'built' => $scope->checkout,
            'revision' => $context->source->revision,
            'tree' => $context->source->tree,
            'run_id' => $context->runId,
            'policy_sha256' => $scope->ownerDigest,
            'registry_sha256' => $context->registry->digest,
            'tools' => $tools,
            'control' => $control,
            'verifier' => $plan->verifier,
            'arguments' => $plan->arguments,
            'environment' => (object) $plan->environment,
            'timeout_ms' => $plan->budget->timeoutMs,
            'output_bytes' => $plan->budget->outputBytes,
            'plan_sha256' => $pin,
        ];
        $this->alterReviewReportRequest($data, $scope, $directory, $failure);
        $request = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $file = $directory . '/request.json';
        file_put_contents($file, $request);
        file_put_contents($directory . '/composer.json', '{}');
        file_put_contents($directory . '/devkit.php', "<?php file_put_contents(__DIR__ . '/configuration-loaded', 'yes'); return [];");
        $phar = getenv('KCODE_PORTAL_TEST_PHAR');
        $executable = false === $phar ? \dirname(__DIR__, 3) . '/bin/kcode' : $phar;
        $digest = 'wrong request' === $failure ? str_repeat('0', 64) : hash('sha256', $request);
        $process = proc_open([PHP_BINARY, $executable, '--no-docker', 'evidence', 'portal-review-report', $file, $digest], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $directory);
        self::assertIsResource($process);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        self::assertSame($expected, proc_close($process), (string) $stderr);
        self::assertFileDoesNotExist($directory . '/configuration-loaded');
        self::assertFileDoesNotExist($directory . '/unauthorized-execution');
        self::assertSame([], glob($directory . '/*.record.json'));
        if (2 === $expected) {
            self::assertSame('', $stdout);

            return;
        }
        self::assertSame(json_encode([
            'schema_version' => '1.0',
            'control' => $control,
            ...('publication' === $control ? ['phase' => 'pre-promotion'] : []),
            'context_digest' => $context->digest,
            'plan_digest' => $pin,
            'artifact_digest' => $context->output->artifactDigest,
            'exit_code' => 0,
            'stdout_base64' => base64_encode('reviewed'),
            'stderr_base64' => base64_encode('diagnostic'),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), trim((string) $stdout));
    }

    /** @param array<string, mixed> $data */
    private function alterReviewReportRequest(array &$data, PortalScope $scope, string $directory, string $failure): void
    {
        match ($failure) {
            'wrong plan' => $data['plan_sha256'] = str_repeat('0', 64),
            'wrong verifier' => $data['verifier'] = 'git',
            'unsupported control' => $data['control'] = 'dependencies',
            'changed arguments' => $data['arguments'] = ['-c', 'printf ran > ' . escapeshellarg($directory . '/unauthorized-execution')],
            'changed environment' => $data['environment'] = (object) ['LANG' => 'C'],
            'wrong arguments type' => $data['arguments'] = (object) [],
            'wrong environment type' => $data['environment'] = [],
            'wrong timeout type' => $data['timeout_ms'] = '3000',
            'wrong budget' => $data['output_bytes'] = 2048,
            'stale context' => $data['run_id'] = str_repeat('2', 32),
            'stale artifact' => file_put_contents($scope->output . '/index.html', 'altered before review'),
            default => null,
        };
    }

    /** @return iterable<string, array{string, string, int}> */
    public static function reviewReportRequests(): iterable
    {
        foreach (['content', 'examples', 'security', 'browser', 'publication'] as $control) {
            yield $control => [$control, 'success', 0];
        }
        foreach (['wrong request', 'wrong plan', 'wrong verifier', 'unsupported control', 'changed arguments', 'changed environment', 'wrong arguments type', 'wrong environment type', 'wrong timeout type', 'wrong budget', 'stale context', 'stale artifact', 'nonzero', 'empty', 'changed output', 'changed input'] as $failure) {
            yield $failure => ['content', $failure, 2];
        }
    }

    #[Test]
    #[DataProvider('hostRequests')]
    public function evaluatesProtectedHostRequestWithoutCandidateProjectDiscovery(string $failure, int $expected, bool $produce = false): void
    {
        [$scope, $context, $tools, $evidence] = $this->promotionFixture(\in_array($failure, ['blocked', 'post:blocked pre'], true) ? 'blocked' : 'success');
        $directory = $this->root . '/host-evidence';
        mkdir($directory, 0o700);
        $pristine = $this->root . '/host-pristine';
        $this->runGit('clone --no-hardlinks -q . ' . escapeshellarg($pristine));
        $policy = PortalPolicyTest::document([
            'project_root' => 'site',
            'toolchain' => $scope->policy->toolchain,
        ]);
        $registry = json_encode([
            'schema_version' => '1.0',
            'owner_digest' => $scope->ownerDigest,
            'bindings' => $context->registry->bindings,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $applicability = json_encode([
            'schema_version' => '1.0',
            'context_digest' => $context->digest,
            'not_applicable' => $evidence->applicability->reasons,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        file_put_contents($directory . '/policy.json', $policy);
        file_put_contents($directory . '/registry.json', $registry);
        file_put_contents($directory . '/applicability.json', $applicability);
        $pins = [];
        foreach ($evidence->controls as $control) {
            $id = $control->verify($context)->control;
            $pins[$id] = $control->expectedDigest;
            file_put_contents($directory . '/' . $id . '.record.json', $control->record);
            file_put_contents($directory . '/' . $id . '.report.json', $control->report);
        }
        $data = [
            'schema_version' => '1.0',
            'repository' => $scope->policy->repository,
            'pristine' => $pristine,
            'built' => $scope->checkout,
            'revision' => $context->source->revision,
            'tree' => $context->source->tree,
            'run_id' => $context->runId,
            'policy_sha256' => $scope->ownerDigest,
            'registry_sha256' => $context->registry->digest,
            'applicability_sha256' => $evidence->applicability->digest,
            'expected_set_sha256' => $evidence->expectedSetDigest,
            'tools' => $tools,
            'records' => $pins,
        ];
        if ('same checkout' === $failure) {
            $data['pristine'] = $data['built'];
        }
        if ('nested checkout' === $failure) {
            $data['pristine'] = $scope->root;
        }
        if ('candidate tool' === $failure) {
            copy($tools['builder'], $scope->root . '/builder');
            chmod($scope->root . '/builder', 0o700);
            $data['tools']['builder'] = $scope->root . '/builder';
        }
        if ('missing git' === $failure) {
            unset($data['tools']['git']);
        }
        if ('wrong record role' === $failure) {
            $data['records']['security'] = $data['records']['browser'];
            copy($directory . '/browser.record.json', $directory . '/security.record.json');
            copy($directory . '/browser.report.json', $directory . '/security.report.json');
        }
        if ('missing record' === $failure) {
            unset($data['records']['security']);
        }
        if ('tampered report' === $failure) {
            file_put_contents($directory . '/security.report.json', 'tampered');
        }
        if ('symlink' === $failure) {
            rename($directory . '/security.report.json', $directory . '/hidden');
            symlink($directory . '/hidden', $directory . '/security.report.json');
        }
        if ('hardlink' === $failure) {
            link($directory . '/security.report.json', $directory . '/other.report.json');
        }
        if ('changed source' === $failure) {
            file_put_contents($pristine . '/site/guide.md', 'tampered');
        }
        if ('changed output' === $failure) {
            file_put_contents($scope->output . '/index.html', 'tampered');
        }
        $post = str_starts_with($failure, 'post:');
        $expectedReport = null;
        if ('post:blocked pre' === $failure) {
            $published = $this->root . '/published';
            $this->writeArtifact($published);
            $receipt = 'Independent retrieval fixture';
            file_put_contents($directory . '/acquisition.receipt', $receipt);
            $prior = new PortalAdmissionGate()->prepare($scope, $context, $tools, $evidence);
            $data = [...$data, 'prior_decision_sha256' => $prior->digest, 'published' => $published, 'acquisition_sha256' => hash('sha256', $receipt)];
        } elseif ($post) {
            $data = [...$data, ...$this->postHostFields($scope, $context, $tools, $evidence, $directory, $pristine, $failure)];
            if ($produce) {
                $expectedReport = file_get_contents($directory . '/publication.post.report.json');
                unlink($directory . '/publication.post.record.json');
                unlink($directory . '/publication.post.report.json');
                if ('post:unexpected record' !== $failure) {
                    unset($data['publication_record_sha256']);
                }
            }
        }
        $request = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        if ('duplicate member' === $failure) {
            $request = str_replace('"schema_version":', '"schema_version":"1.0","schema_version":', $request);
        }
        if ('invalid json' === $failure) {
            $request = '{';
        }
        // Even if a candidate-style project configuration exists in the working directory, never load it.
        file_put_contents($directory . '/composer.json', '{}');
        file_put_contents($directory . '/devkit.php', "<?php file_put_contents(__DIR__ . '/configuration-loaded', 'yes'); return [];");
        $file = $directory . '/request.json';
        file_put_contents($file, $request);
        $digest = 'wrong digest' === $failure ? str_repeat('0', 64) : hash('sha256', $request);
        $phar = getenv('KCODE_PORTAL_TEST_PHAR');
        $executable = false === $phar ? \dirname(__DIR__, 3) . '/bin/kcode' : $phar;
        $operation = $produce ? 'portal-publication-report' : ($post && 'post:wrong phase' !== $failure ? 'portal-complete' : 'portal-prepare');
        $command = [PHP_BINARY, $executable, '--no-docker', 'evidence', $operation, $file, $digest];
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $directory);
        self::assertIsResource($process);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        self::assertSame($expected, proc_close($process), (string) $stderr);
        self::assertFileDoesNotExist($directory . '/configuration-loaded');
        if (2 === $expected) {
            try {
                $host = new PortalHostAdmission();
                match ($operation) {
                    'portal-complete' => $host->complete($file, $digest),
                    'portal-publication-report' => $host->publicationReport($file, $digest),
                    default => $host->prepare($file, $digest),
                };
                self::fail('The host adapter accepted invalid evidence.');
            } catch (\InvalidArgumentException|\RuntimeException) {
                self::assertTrue(true);
            }
            self::assertSame('', $stdout);
            self::assertStringContainsString('Portal preparation rejected', (string) $stderr);

            return;
        }
        if ($produce) {
            self::assertIsString($expectedReport);
            self::assertSame($expectedReport, new PortalHostAdmission()->publicationReport($file, $digest));
            self::assertSame($expectedReport, rtrim((string) $stdout, "\r\n"));
            self::assertFileDoesNotExist($directory . '/publication.post.record.json');
            self::assertFileDoesNotExist($directory . '/publication.post.report.json');
            // The independently enrolled fixture record is a separate explicit step.
            $record = self::portalEvidence($context, 'publication', $expectedReport, PortalControlOutcome::Pass);
            file_put_contents($directory . '/publication.post.record.json', $record->record);
            file_put_contents($directory . '/publication.post.report.json', $expectedReport);
            $complete = json_encode([...$data, 'publication_record_sha256' => $record->expectedDigest], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
            file_put_contents($file, $complete);
            $decision = new PortalHostAdmission()->complete($file, hash('sha256', $complete));
            self::assertSame(PortalAdmissionResult::PublicationVerified, $decision->result);

            return;
        }
        $host = new PortalHostAdmission();
        $decision = $post ? $host->complete($file, $digest) : $host->prepare($file, $digest);
        $report = json_decode((string) $stdout, true, 16, JSON_THROW_ON_ERROR);
        self::assertSame($decision->digest, $report['decision_digest']);
        self::assertSame($context->digest, $report['context_digest']);
        self::assertSame(0 === $expected ? ($post ? 'publication-verified' : 'ready-for-promotion') : ('post:failed' === $failure ? 'rejected' : 'incomplete'), $report['result']);
    }

    /**
     * @param array<string, string> $tools
     * @return array<string, string>
     */
    private function postHostFields(PortalScope $scope, PortalEvidenceContext $context, array $tools, PortalPromotionEvidence $evidence, string $directory, string $pristine, string $failure): array
    {
        $prior = new PortalAdmissionGate()->prepare($scope, $context, $tools, $evidence);
        $published = $this->root . '/published';
        $this->writeArtifact($published);
        $receipt = 'Independent retrieval fixture';
        $pin = hash('sha256', $receipt);
        $set = PortalControlSet::verify($context, array_map(static fn(PortalControlEvidence $item): PortalControlRecord => $item->verify($context), $evidence->controls));
        $report = new PortalPublicationVerifier($set, $set->digest)->verify($scope, $context, $tools, new PortalAcquisitionReceipt($published, $receipt, $pin));
        $outcome = match ($failure) {
            'post:failed' => PortalControlOutcome::Fail,
            'post:blocked' => PortalControlOutcome::Blocked,
            default => PortalControlOutcome::Pass,
        };
        $post = self::portalEvidence($context, 'post:wrong control' === $failure ? 'browser' : 'publication', $report, $outcome);
        if ('post:prior record' === $failure) {
            $post = $evidence->controls[7];
        }
        if ('post:modified file' === $failure) {
            file_put_contents($published . '/index.html', 'altered');
        }
        if ('post:missing file' === $failure) {
            unlink($published . '/index.html');
        }
        if ('post:extra file' === $failure) {
            file_put_contents($published . '/extra.html', 'altered');
        }
        if ('post:aliased output' === $failure) {
            symlink($published, $this->root . '/alias');
            $published = $this->root . '/alias';
        }
        file_put_contents($directory . '/acquisition.receipt', 'post:changed receipt' === $failure ? $receipt . 'changed' : $receipt);
        file_put_contents($directory . '/publication.post.record.json', $post->record);
        file_put_contents($directory . '/publication.post.report.json', 'post:changed report' === $failure ? $post->report . 'changed' : $post->report);

        return [
            'prior_decision_sha256' => 'post:wrong prior' === $failure ? str_repeat('0', 64) : $prior->digest,
            'published' => match ($failure) {
                'post:built overlap' => $scope->output,
                'post:pristine overlap' => $pristine,
                'post:evidence overlap' => $directory,
                'post:ancestor overlap' => $this->root,
                default => $published,
            },
            'acquisition_sha256' => $pin,
            'publication_record_sha256' => $post->expectedDigest,
        ];
    }

    /** @return iterable<string, array{string, int}|array{string, int, bool}> */
    public static function hostRequests(): iterable
    {
        yield 'report:produced' => ['post:verified', 0, true];
        foreach (['blocked pre', 'wrong prior', 'changed receipt', 'modified file', 'missing file', 'extra file', 'aliased output', 'built overlap', 'pristine overlap', 'evidence overlap', 'ancestor overlap', 'unexpected record'] as $failure) {
            yield 'report:' . $failure => ['post:' . $failure, 2, true];
        }
        yield 'ready' => ['success', 0];
        yield 'blocked' => ['blocked', 1];
        yield 'post:verified' => ['post:verified', 0];
        yield 'post:failed' => ['post:failed', 1];
        yield 'post:blocked' => ['post:blocked', 1];
        foreach (['wrong prior', 'changed receipt', 'changed report', 'wrong control', 'prior record', 'modified file', 'missing file', 'extra file', 'aliased output', 'built overlap', 'pristine overlap', 'evidence overlap', 'ancestor overlap', 'wrong phase'] as $failure) {
            yield 'post:' . $failure => ['post:' . $failure, 2];
        }
        foreach (['wrong digest', 'same checkout', 'nested checkout', 'candidate tool', 'missing git', 'wrong record role', 'missing record', 'tampered report', 'symlink', 'hardlink', 'changed source', 'changed output', 'duplicate member', 'invalid json'] as $failure) {
            yield $failure => [$failure, 2];
        }
    }

    /** @return array{PortalScope, PortalEvidenceContext, array<string, string>, PortalPromotionEvidence} */
    private function promotionFixture(string $failure = 'success'): array
    {
        [$scope, $context, $tools, $plan] = $this->buildVerification('success');
        $reports = ['scope' => new PortalScopeVerifier()->verify($scope, $context, $tools, $this->root . '/site/dist')];
        $reports['build'] = new PortalBuildVerifier($plan, $plan->digest($context, $tools))->verify($scope, $context, $tools);
        // Synthetic dependency receipt only exercises the gate composition.
        $reports['dependencies'] = json_encode([
            'schema_version' => '1.0',
            'control' => 'dependencies',
            'context_digest' => $context->digest,
            'plan_digest' => str_repeat('a', 64),
            'exit_code' => 0,
            'stdout_base64' => base64_encode('dependency fixture'),
            'stderr_base64' => '',
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        foreach (['content', 'examples', 'security', 'browser', 'publication'] as $control) {
            $review = new PortalReviewPlan($control, 'builder', ['-c', 'printf reviewed'], [], new ExecutionBudget(3000, 1024));
            $reports[$control] = new PortalReviewVerifier($review, $review->digest($context, $tools))->verify($scope, $context, $tools);
        }
        $reports = self::corruptPromotionReport($context, $reports, $failure);
        $controls = [];
        foreach ($reports as $control => $report) {
            $outcome = 'security' === $control ? (PortalControlOutcome::tryFrom($failure) ?? PortalControlOutcome::Pass) : PortalControlOutcome::Pass;
            $controls[] = self::portalEvidence($context, $control, $report, $outcome);
        }
        $records = array_map(static fn(PortalControlEvidence $item): PortalControlRecord => $item->verify($context), $controls);
        $set = PortalControlSet::verify($context, $records);
        if ('duplicate' === $failure) {
            $controls[] = $controls[0];
        }
        if ('missing' === $failure) {
            array_pop($controls);
        }
        if ('changed source' === $failure) {
            file_put_contents($scope->root . '/guide.md', 'changed');
        }
        if ('changed artifact' === $failure) {
            file_put_contents($scope->output . '/index.html', 'changed');
        }
        $applicabilityContext = 'replayed applicability' === $failure
            ? PortalEvidenceContext::bind($context->source, $context->output, $context->registry, str_repeat('2', 32)) : $context;
        $applicability = self::applicability($applicabilityContext, $failure);

        return [$scope, $context, $tools, new PortalPromotionEvidence($controls, 'wrong set' === $failure ? str_repeat('0', 64) : $set->digest, $applicability)];
    }

    /** @param array<string, string> $reports
     * @return array<string, string>
     */
    private static function corruptPromotionReport(PortalEvidenceContext $context, array $reports, string $failure): array
    {
        $reports['security'] = match ($failure) {
            'malformed' => '{',
            'duplicate report member' => str_replace('"control":"security"', '"control":"browser","control":"security"', $reports['security']),
            'wrong control' => str_replace('"control":"security"', '"control":"browser"', $reports['security']),
            'wrong report context' => str_replace($context->digest, str_repeat('0', 64), $reports['security']),
            'wrong artifact' => str_replace($context->output->artifactDigest, str_repeat('0', 64), $reports['security']),
            'bad exit' => str_replace('"exit_code":0', '"exit_code":1', $reports['security']),
            'bad base64' => str_replace(base64_encode('reviewed'), '?', $reports['security']),
            'missing stdout' => str_replace(',"stdout_base64":"' . base64_encode('reviewed') . '"', '', $reports['security']),
            'empty receipt' => str_replace(base64_encode('reviewed'), '', $reports['security']),
            default => $reports['security'],
        };
        if ('post phase' === $failure) {
            $reports['publication'] = str_replace('pre-promotion', 'post-promotion', $reports['publication']);
        }
        if ('wrong scope source' === $failure) {
            $reports['scope'] = str_replace($context->source->digest, str_repeat('0', 64), $reports['scope']);
        }
        if ('wrong tools' === $failure) {
            $reports['scope'] = str_replace($context->source->gitDigest, str_repeat('0', 64), $reports['scope']);
        }

        return $reports;
    }

    private static function applicability(PortalEvidenceContext $context, string $failure): PortalApplicability
    {
        $reasons = match ($failure) {
            'control excluded' => ['security' => 'Not applicable'],
            'no reason' => ['PHP component-level gate' => ''],
            default => ['PHP component-level gate' => 'No PHP component in the fixture'],
        };
        $bytes = json_encode([
            'schema_version' => '1.0',
            'context_digest' => 'stale applicability' === $failure ? str_repeat('0', 64) : $context->digest,
            'not_applicable' => $reasons,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

        if ('malformed applicability' === $failure) {
            $bytes = '{';
        }
        if ('noncanonical applicability' === $failure) {
            $bytes .= ' ';
        }

        return PortalApplicability::load($context, $bytes, 'wrong applicability pin' === $failure ? str_repeat('0', 64) : hash('sha256', $bytes));
    }

    private static function portalEvidence(PortalEvidenceContext $context, string $control, string $report, PortalControlOutcome $outcome = PortalControlOutcome::Pass): PortalControlEvidence
    {
        $verifier = $context->registry->bindings[$control];
        $bytes = self::controlRecord($context, $report, [
            'control' => $control,
            'verifier' => $verifier,
            'tool_digest' => $context->registry->verifierDigest($control, $verifier),
            'outcome' => $outcome->value,
        ]);

        return new PortalControlEvidence($bytes, hash('sha256', $bytes), $report);
    }

    #[Test]
    public function bindsDependencyVerificationToTheExactContextAndArtifacts(): void
    {
        [$scope, $context, $tools, $plan] = $this->dependencyVerification('success');
        $digest = $plan->digest($context, $tools, []);
        $report = new PortalDependencyVerifier($plan, $digest)->verify($scope, $context, $tools, []);
        $this->assertStringContainsString('"control":"dependencies"', $report);
        $this->assertStringContainsString($context->digest, $report);
        $this->assertStringContainsString($digest, $report);
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('dependencyFailures')]
    public function refusesUnboundOrIncompleteDependencyEvidence(string $failure, string $exception): void
    {
        [$scope, $context, $tools, $plan] = $this->dependencyVerification($failure);
        if ('wrong verifier' === $failure) {
            $this->expectException($exception);
            $plan->digest($context, $tools, []);
        }
        $digest = $plan->digest($context, $tools, []);
        if ('changed driver' === $failure) {
            file_put_contents($plan->driver, 'exit 0');
        }
        if ('changed configuration' === $failure) {
            file_put_contents($plan->configuration, 'false');
        }
        if ('preexisting evidence' === $failure) {
            mkdir($plan->evidenceDirectory);
        }
        $environment = 'changed environment' === $failure ? ['LC_ALL' => 'C'] : [];
        $this->expectException($exception);
        new PortalDependencyVerifier($plan, $digest)->verify($scope, $context, $tools, $environment);
    }

    /** @return iterable<string, array{string, class-string<Throwable>}> */
    public static function dependencyFailures(): iterable
    {
        foreach (['preexisting evidence', 'changed environment', 'changed configuration', 'changed driver', 'wrong verifier'] as $failure) {
            yield $failure => [$failure, InvalidTrustedPolicyException::class];
        }
        foreach (['nonzero', 'empty', 'changed source', 'missing artifact', 'tampered artifact', 'wrong lock', 'wrong scope', 'wrong count', 'vulnerable', 'raw vulnerability', 'raw duplicate', 'wrong plan', 'duplicate member', 'wrong role', 'wrong path'] as $failure) {
            yield $failure => [$failure, DocumentationProvenanceException::class];
        }
    }

    /** @return array{PortalScope, PortalEvidenceContext, array<string, string>, PortalDependencyPlan} */
    private function dependencyVerification(string $failure): array
    {
        $tools = ['git' => $this->git, 'driver' => '/usr/bin/dash'];
        $bytes = PortalPolicyTest::document([
            'project_root' => 'site',
            'toolchain' => array_map(static fn(string $path): string|false => hash_file('sha256', $path), $tools),
        ]);
        $owner = hash('sha256', $bytes);
        $scope = PortalScope::resolve($bytes, $owner, $this->root, 'KaririCode-PHP/documentation');
        $source = PortalInventory::capture($scope, $this->revision, $this->tree, $this->git);
        $this->writeArtifact($scope->output);
        $bindings = array_fill_keys($scope->policy->required, 'git');
        $bindings['dependencies'] = 'wrong verifier' === $failure ? 'git' : 'driver';
        ksort($bindings, SORT_STRING);
        $registry = json_encode(['schema_version' => '1.0', 'owner_digest' => $owner, 'bindings' => $bindings], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $context = PortalEvidenceContext::bind($source, PortalOutputInventory::capture($scope, $source), PortalVerifierRegistry::load($scope, $registry, hash('sha256', $registry)), str_repeat('1', 32));
        $clone = $this->root . '/independent';
        $this->runGit('clone --no-hardlinks -q . ' . escapeshellarg($clone));
        $independent = PortalScope::resolve($bytes, $owner, $clone, 'KaririCode-PHP/documentation');
        $directory = $this->root . '/evidence';
        $configuration = $this->root . '/config.json';
        $driver = $this->root . '/driver.sh';
        file_put_contents($configuration, '{}');
        $configurationDigest = hash('sha256', '{}');
        $script = $this->dependencyDriver($directory, $configurationDigest, $failure);
        file_put_contents($driver, $script);

        return [$independent, $context, $tools, new PortalDependencyPlan('driver', $driver, hash('sha256', $script), $configuration, $configurationDigest, $directory, hash('sha256', '{}'), hash('sha256', '{}'), new ExecutionBudget(3000, 65536))];
    }

    private function dependencyDriver(string $directory, string $configurationDigest, string $failure): string
    {
        $vulnerabilities = ['info' => 0, 'low' => 0, 'moderate' => 0, 'high' => 0, 'critical' => 0, 'total' => 0];
        $audit = json_encode(['auditReportVersion' => 2, 'vulnerabilities' => new \stdClass(), 'metadata' => ['dependencies' => ['total' => 1], 'vulnerabilities' => $vulnerabilities]], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT);
        $audit = preg_replace_callback('/^ +/m', static fn(array $match): string => str_repeat(' ', intdiv(\strlen($match[0]), 2)), $audit) . "\n";
        $changedAudit = match ($failure) {
            'raw vulnerability' => str_replace('"high": 0', '"high": 1', $audit),
            'raw duplicate' => str_replace('"high": 0', '"high": 1, "high": 0', $audit),
            default => $audit,
        };
        $results = [];
        foreach (['toolchain', 'project'] as $role) {
            $results[$role] = [
                'cwd' => $directory . '/' . $role,
                'manifest' => hash('sha256', '{}'),
                'lock' => hash('sha256', '{}'),
                'auditSha256' => hash('sha256', $changedAudit),
                'rawSbomSha256' => hash('sha256', 'raw'),
                'sbomSha256' => hash('sha256', 'scoped'),
                'packages' => 1,
                'edges' => 0,
                'scopes' => ['project' === $role ? 'runtime' : 'toolchain' => 1],
                'auditReport' => ['reportVersion' => 2, 'dependencies' => ['total' => 1], 'vulnerabilities' => ['info' => 0, 'low' => 0, 'moderate' => 0, 'high' => 0, 'critical' => 0, 'total' => 0]],
            ];
        }
        $results['project'] = match ($failure) {
            'wrong lock' => array_replace($results['project'], ['lock' => str_repeat('0', 64)]),
            'wrong scope' => array_replace($results['project'], ['scopes' => ['toolchain' => 1]]),
            'wrong count' => array_replace($results['project'], ['packages' => 2]),
            'vulnerable' => array_replace($results['project'], ['auditReport' => ['reportVersion' => 2, 'dependencies' => ['total' => 1], 'vulnerabilities' => ['total' => 1]]]),
            'wrong path' => array_replace($results['project'], ['cwd' => $directory . '/toolchain']),
            default => $results['project'],
        };
        if ('wrong role' === $failure) {
            unset($results['toolchain']);
        }
        $report = json_encode(['status' => 'verified-dependency-execution', 'control' => 'dependencies', 'planSha256' => 'wrong plan' === $failure ? str_repeat('0', 64) : $configurationDigest, 'results' => $results], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        if ('duplicate member' === $failure) {
            $report = str_replace('"control":"dependencies"', '"control":"build","control":"dependencies"', $report);
        }
        $script = 'set -e; for role in toolchain project; do /usr/bin/mkdir -p "$3/$role"; printf "{}" > "$3/$role/package.json"; printf "{}" > "$3/$role/package-lock.json"; printf %s ' . escapeshellarg($changedAudit) . ' > "$3/$role-audit.stdout"; printf raw > "$3/$role-raw.json"; printf scoped > "$3/$role-scoped.json"; done; ';
        $script .= match ($failure) {
            'missing artifact' => '/usr/bin/rm "$3/project-scoped.json"; ',
            'tampered artifact' => 'printf other > "$3/project-scoped.json"; ',
            'changed source' => 'printf other > guide.md; ',
            'nonzero' => 'exit 1; ',
            'empty' => 'exit 0; ',
            default => '',
        };

        return $script . 'printf "%s\\n" ' . escapeshellarg($report);
    }

    #[Test]
    public function checksCandidateControlRecordIdentityWithoutInferringSemanticAdmission(): void
    {
        $context = $this->evidenceContext();
        $report = 'Independently acquired fixture report';
        foreach (PortalControlOutcome::cases() as $outcome) {
            $bytes = self::controlRecord($context, $report, ['outcome' => $outcome->value]);
            $verified = PortalControlRecord::verify($bytes, hash('sha256', $bytes), $report, $context);
            $this->assertSame($outcome, $verified->outcome);
            $this->assertSame($context->digest, $verified->contextDigest);
            $this->assertSame($context->source->gitDigest, $verified->toolDigest);
            $this->assertSame(hash('sha256', $report), $verified->reportDigest);
            $this->assertSame(hash('sha256', $bytes), $verified->digest);
        }
    }

    #[Group('fail-closed')]
    #[Test]
    #[DataProvider('invalidControlRecords')]
    public function refusesTamperedOrNoncanonicalControlRecords(string $case, string $exception): void
    {
        $context = $this->evidenceContext();
        $report = 'Fixture';
        $bytes = self::controlRecord($context, $report);
        $invalid = self::invalidRecord($context, $report, $bytes, $case);
        $expected = 'digest' === $case ? str_repeat('0', 64) : hash('sha256', $invalid);
        $this->expectException($exception);
        PortalControlRecord::verify($invalid, $expected, 'report' === $case ? 'Altered' : $report, $context);
    }

    /** @return iterable<string, array{string, class-string<Throwable>}> */
    public static function invalidControlRecords(): iterable
    {
        yield 'digest' => ['digest', EvidenceIntegrityException::class];
        yield 'report' => ['report', NoncanonicalEvidenceException::class];
        yield 'context' => ['context', NoncanonicalEvidenceException::class];
        yield 'tool' => ['tool', NoncanonicalEvidenceException::class];
        yield 'duplicate' => ['duplicate', NoncanonicalEvidenceException::class];
        yield 'extra' => ['extra', NoncanonicalEvidenceException::class];
        yield 'unknown control' => ['unknown control', InvalidTrustedPolicyException::class];
        yield 'unknown verifier' => ['unknown verifier', InvalidTrustedPolicyException::class];
        yield 'not applicable' => ['not applicable', InvalidEvidenceReportException::class];
        yield 'missing outcome' => ['missing outcome', InvalidEvidenceReportException::class];
        yield 'malformed JSON' => ['malformed JSON', InvalidEvidenceReportException::class];
    }

    #[Group('fail-closed')]
    #[Test]
    public function refusesARecordFromAnotherRunWithTheSameArtifact(): void
    {
        $context = $this->evidenceContext();
        $report = 'Fixture';
        $record = self::controlRecord($context, $report);
        $current = PortalEvidenceContext::bind($context->source, $context->output, $context->registry, str_repeat('2', 32));
        $this->expectException(NoncanonicalEvidenceException::class);
        PortalControlRecord::verify($record, hash('sha256', $record), $report, $current);
    }

    #[Group('fail-closed')]
    #[Test]
    public function refusesAnInvalidRunIdentity(): void
    {
        $context = $this->evidenceContext();
        $this->expectException(InvalidEvidenceContextException::class);
        PortalEvidenceContext::bind($context->source, $context->output, $context->registry, 'latest');
    }

    #[Group('fail-closed')]
    #[Test]
    public function refusesAControlRecordWithoutReportBytes(): void
    {
        $context = $this->evidenceContext();
        $record = self::controlRecord($context, '');
        $this->expectException(EvidenceIntegrityException::class);
        PortalControlRecord::verify($record, hash('sha256', $record), '', $context);
    }

    #[Group('fail-closed')]
    #[Test]
    public function refusesARecordForAnArtifactWithDifferentBytes(): void
    {
        $context = $this->evidenceContext();
        $report = 'Fixture';
        $record = self::controlRecord($context, $report);
        $scope = $this->scope();
        file_put_contents($scope->output . '/index.html', '<h1>Other</h1>');
        $other = PortalOutputInventory::capture($scope, $context->source);
        $current = PortalEvidenceContext::bind($context->source, $other, $context->registry, $context->runId);
        $this->assertNotSame($context->digest, $current->digest);
        $this->expectException(NoncanonicalEvidenceException::class);
        PortalControlRecord::verify($record, hash('sha256', $record), $report, $current);
    }

    #[Group('fail-closed')]
    #[Test]
    public function refusesAnOutputInventoryOfAnotherRevision(): void
    {
        $first = $this->inventory();
        $this->runGit('-c user.name=Fixture -c user.email=fixture@example.invalid commit --allow-empty -qm next');
        $this->revision = $this->runGit('rev-parse HEAD');
        $context = $this->evidenceContext();
        $this->expectException(InvalidEvidenceContextException::class);
        PortalEvidenceContext::bind($first, $context->output, $context->registry, $context->runId);
    }

    #[Group('fail-closed')]
    #[Test]
    public function refusesARegistryFromAnotherPolicyEvenForTheSameRepository(): void
    {
        $context = $this->evidenceContext();
        $bytes = PortalPolicyTest::document([
            'project_root' => 'site',
            'output' => 'other',
            'toolchain' => ['git' => $context->source->gitDigest],
        ]);
        $other = PortalScope::resolve($bytes, hash('sha256', $bytes), $this->root, 'KaririCode-PHP/documentation');
        $registry = self::registry($other);
        $this->expectException(InvalidEvidenceContextException::class);
        PortalEvidenceContext::bind($context->source, $context->output, $registry, $context->runId);
    }

    #[Group('fail-closed')]
    #[Test]
    public function refusesAnOversizedReportBeforeHashing(): void
    {
        $context = $this->evidenceContext();
        $this->expectException(EvidenceIntegrityException::class);
        PortalControlRecord::verify('{}', hash('sha256', '{}'), str_repeat('a', 16_777_217), $context);
    }

    #[Test]
    public function checksTheCompleteSetWithoutTurningRecordIntegrityIntoAdmission(): void
    {
        $context = $this->evidenceContext();
        $records = self::verifiedRecords($context);
        $first = PortalControlSet::verify($context, $records);
        $reverse = PortalControlSet::verify($context, array_reverse($records));
        $this->assertSame($context->digest, $first->contextDigest);
        $this->assertSame($first->digest, $reverse->digest);
        $this->assertSame(array_keys($context->registry->bindings), array_keys($first->records));
        $this->assertSame([], $first->nonPassingControls());
        $digests = array_column($records, 'digest', 'control');
        ksort($digests, SORT_STRING);
        $this->assertSame(hash('sha256', json_encode([
            'schema_version' => '1.0',
            'context_digest' => $context->digest,
            'records' => $digests,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)), $first->digest);
    }

    #[Group('fail-closed')]
    #[Test]
    public function refusesMissingRequiredControlEvenWhenRemainingRecordsReportPass(): void
    {
        $context = $this->evidenceContext();
        $records = self::verifiedRecords($context);
        array_pop($records);
        $this->expectException(InvalidEvidenceReportException::class);
        $this->expectExceptionMessage('Missing required control evidence.');
        PortalControlSet::verify($context, $records);
    }

    #[Group('fail-closed')]
    #[Test]
    public function refusesAnIdenticalDuplicateInsteadOfSilentlyDeduplicating(): void
    {
        $context = $this->evidenceContext();
        $records = self::verifiedRecords($context);
        $records[] = $records[0];
        $this->expectException(InvalidEvidenceReportException::class);
        $this->expectExceptionMessage('Duplicate control evidence.');
        PortalControlSet::verify($context, $records);
    }

    #[Group('fail-closed')]
    #[Test]
    public function refusesAContradictoryDuplicateRecord(): void
    {
        $context = $this->evidenceContext();
        $records = self::verifiedRecords($context);
        $different = self::verifiedRecords($context, [$records[0]->control => PortalControlOutcome::Fail]);
        $records[] = $different[0];
        $this->expectException(InvalidEvidenceReportException::class);
        $this->expectExceptionMessage('Duplicate control evidence.');
        PortalControlSet::verify($context, $records);
    }

    #[Group('fail-closed')]
    #[Test]
    public function refusesACompleteRecordSetReplayedFromAnotherRun(): void
    {
        $context = $this->evidenceContext();
        $prior = PortalEvidenceContext::bind($context->source, $context->output, $context->registry, str_repeat('2', 32));
        $records = self::verifiedRecords($prior);
        $this->expectException(InvalidEvidenceContextException::class);
        PortalControlSet::verify($context, $records);
    }

    #[Test]
    public function preservesFailedBlockedAndNotRunOutcomesInTheCompleteSet(): void
    {
        $context = $this->evidenceContext();
        $outcomes = [
            'build' => PortalControlOutcome::Blocked,
            'content' => PortalControlOutcome::Fail,
            'publication' => PortalControlOutcome::NotRun,
        ];
        $records = self::verifiedRecords($context, $outcomes);
        $set = PortalControlSet::verify($context, $records);
        $this->assertSame($outcomes, $set->nonPassingControls());
        $this->assertNotSame(PortalControlSet::verify($context, self::verifiedRecords($context))->digest, $set->digest);
    }

    #[Group('fail-closed')]
    #[Test]
    public function requiresOwnerAddedControlInAdditionToTheNormativeEight(): void
    {
        $bytes = PortalPolicyTest::document([
            'project_root' => 'site',
            'toolchain' => ['git' => hash_file('sha256', $this->git)],
            'required' => [...PortalPolicy::CONTROLS, 'localization'],
        ]);
        $scope = PortalScope::resolve($bytes, hash('sha256', $bytes), $this->root, 'KaririCode-PHP/documentation');
        $source = PortalInventory::capture($scope, $this->revision, $this->tree, $this->git);
        $this->writeArtifact($scope->output);
        $context = PortalEvidenceContext::bind(
            $source,
            PortalOutputInventory::capture($scope, $source),
            self::registry($scope),
            str_repeat('1', 32),
        );
        $records = self::verifiedRecords($context);
        $this->assertCount(9, PortalControlSet::verify($context, $records)->records);
        $withoutExtra = array_filter($records, static fn(PortalControlRecord $record): bool => 'localization' !== $record->control);
        $this->expectException(InvalidEvidenceReportException::class);
        $this->expectExceptionMessage('Missing required control evidence.');
        PortalControlSet::verify($context, $withoutExtra);
    }

    /** @param array<string, PortalControlOutcome> $outcomes
     * @return non-empty-list<PortalControlRecord>
     */
    private static function verifiedRecords(PortalEvidenceContext $context, array $outcomes = []): array
    {
        $records = [];
        foreach ($context->registry->bindings as $control => $verifier) {
            $report = 'Fixture: ' . $control;
            $bytes = self::controlRecord($context, $report, [
                'control' => $control,
                'verifier' => $verifier,
                'tool_digest' => $context->registry->verifierDigest($control, $verifier),
                'outcome' => ($outcomes[$control] ?? PortalControlOutcome::Pass)->value,
            ]);
            $records[] = PortalControlRecord::verify($bytes, hash('sha256', $bytes), $report, $context);
        }
        self::assertNotEmpty($records);

        return $records;
    }

    /** @param array<string, mixed> $changes */
    private static function controlRecord(PortalEvidenceContext $context, string $report, array $changes = []): string
    {
        return json_encode(array_replace([
            'schema_version' => '1.0',
            'control' => 'scope',
            'verifier' => 'git',
            'outcome' => 'pass',
            'context_digest' => $context->digest,
            'tool_digest' => $context->source->gitDigest,
            'report_digest' => hash('sha256', $report),
        ], $changes), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    private static function invalidRecord(PortalEvidenceContext $context, string $report, string $bytes, string $case): string
    {
        return match ($case) {
            'context' => self::controlRecord($context, $report, ['context_digest' => str_repeat('0', 64)]),
            'tool' => self::controlRecord($context, $report, ['tool_digest' => str_repeat('0', 64)]),
            'duplicate' => str_replace('"control":"scope"', '"control":"security","control":"scope"', $bytes),
            'extra' => self::controlRecord($context, $report, ['admitted' => true]),
            'unknown control' => self::controlRecord($context, $report, ['control' => 'unknown']),
            'unknown verifier' => self::controlRecord($context, $report, ['verifier' => 'other']),
            'not applicable' => self::controlRecord($context, $report, ['outcome' => 'not_applicable']),
            'missing outcome' => str_replace('"outcome":"pass",', '', $bytes),
            'malformed JSON' => '{',
            default => $bytes,
        };
    }

    private function evidenceContext(): PortalEvidenceContext
    {
        $source = $this->inventory();
        $scope = $this->scope();
        $this->writeArtifact($scope->output);
        $output = PortalOutputInventory::capture($scope, $source);

        return PortalEvidenceContext::bind($source, $output, self::registry($scope), str_repeat('1', 32));
    }

    private static function registry(PortalScope $scope): PortalVerifierRegistry
    {
        // Logical fixture identity only. No claim that Git verifies every portal control.
        $bindings = array_fill_keys($scope->policy->required, 'git');
        ksort($bindings, SORT_STRING);
        $bytes = json_encode([
            'schema_version' => '1.0',
            'owner_digest' => $scope->ownerDigest,
            'bindings' => $bindings,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

        return PortalVerifierRegistry::load($scope, $bytes, hash('sha256', $bytes));
    }

    private function commitChanges(): void
    {
        $this->runGit('add .');
        $this->runGit('-c user.name=Fixture -c user.email=fixture@example.invalid commit -qm change');
        $this->revision = $this->runGit('rev-parse HEAD');
        $this->tree = $this->runGit('rev-parse HEAD^{tree}');
    }

    private function inventory(?string $pin = null): PortalInventory
    {
        return PortalInventory::capture($this->scope($pin), $this->revision, $this->tree, $this->git);
    }

    private function scope(?string $pin = null): PortalScope
    {
        $bytes = PortalPolicyTest::document([
            'project_root' => 'site',
            'toolchain' => ['git' => $pin ?? hash_file('sha256', $this->git)],
        ]);

        return PortalScope::resolve($bytes, hash('sha256', $bytes), $this->root, 'KaririCode-PHP/documentation');
    }

    private function replaceWithLink(string $path): bool
    {
        unlink($path);

        return symlink('../README.md', $path);
    }

    private function stageExtra(): string
    {
        file_put_contents($this->root . '/extra.md', 'Extra');

        return $this->runGit('add extra.md');
    }

    private function runGit(string $command): string
    {
        exec('git -C ' . escapeshellarg($this->root) . ' ' . $command, $output, $status);
        $this->assertSame(0, $status);

        return implode("\n", $output);
    }
}
