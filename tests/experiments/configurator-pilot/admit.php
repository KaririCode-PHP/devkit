<?php

declare(strict_types=1);

use KaririCode\Devkit\Architecture\AttestedAdmissionReport;
use KaririCode\Devkit\Architecture\AttestedObservation;
use KaririCode\Devkit\Architecture\ObservationContext;
use KaririCode\Devkit\Architecture\ObservationExecution;
use KaririCode\Devkit\Architecture\ObservationSubject;
use KaririCode\Devkit\Architecture\ObservationVerifier;
use KaririCode\Devkit\Architecture\PinnedPlan;
use KaririCode\Devkit\Architecture\PinnedVerifier;
use KaririCode\Devkit\Architecture\TrustedExecutionContext;
use KaririCode\Devkit\Architecture\VerifierOutcome;
use KaririCode\Devkit\Security\ArtifactAttestation;
use KaririCode\Devkit\Security\ExpectedBuild;
use KaririCode\Devkit\ValueObject\GitRevision;
use KaririCode\Devkit\ValueObject\Sha256;

// Assesses one attested observation of the pilot. It reads the files and starts the pinned GitHub CLI; it never
// runs the Configurator. Every option comes from the workflow, none from the observation.
// Exit 0: admitted. Exit 1: rejected by a verified counterexample. Exit 2: inconclusive.
require __DIR__ . '/../../../vendor/autoload.php';

const OPTIONS = ['observation', 'receipt', 'bundle', 'revision', 'image-sha256', 'run', 'gh', 'gh-sha256', 'policy-sha256', 'signer-revision', 'signer-ref'];

$options = getopt('', array_map(static fn(string $name): string => $name . ':', OPTIONS));
$read = static fn(string $path): string|false => is_file($path) ? file_get_contents($path) : false;
foreach (OPTIONS as $name) {
    if (! is_string($options[$name] ?? null) || '' === $options[$name]) {
        fwrite(STDERR, "Missing or repeated option: --{$name}\n");
        exit(2);
    }
}
$revision = GitRevision::trySha1($options['revision']);
$locks = $revision instanceof GitRevision ? $read(__DIR__ . "/{$revision->digits}.locks.sha256") : false;
$lock = false !== $locks && 1 === preg_match('/^(\S+)  composer\.lock$/m', $locks, $line) ? Sha256::tryFrom($line[1]) : null;
$observation = $read($options['observation']);
$receipt = $read($options['receipt']);
$bundle = $read($options['bundle']);
if (! $revision instanceof GitRevision || ! $lock instanceof Sha256 || false === $observation || false === $receipt || false === $bundle) {
    fwrite(STDERR, "Unknown revision, or a missing observation, receipt or bundle.\n");
    exit(2);
}
$image = Sha256::tryFrom($options['image-sha256']);
$verifier = Sha256::tryFrom($options['gh-sha256']);
$policyDigest = Sha256::tryFrom($options['policy-sha256']);
$signerRevision = GitRevision::trySha1($options['signer-revision']);
$snapshot = Sha256::ofFile(__DIR__ . '/sealed-snapshot.php');
if (in_array(null, [$image, $verifier, $policyDigest, $signerRevision, $snapshot], true)) {
    fwrite(STDERR, "An option holds no SHA-256 digest or no revision, or the snapshot script is missing.\n");
    exit(2);
}

$policy = (string) $read(__DIR__ . '/policy-proposal.json');
$catalog = (string) $read(__DIR__ . '/component-catalog.json');
$signer = new ExpectedBuild(
    repository: 'KaririCode-PHP/devkit',
    revision: $signerRevision->digits,
    ref: $options['signer-ref'],
    workflow: '.github/workflows/configurator-pilot.yml',
);
$report = new AttestedAdmissionReport()->execute(
    plan: new PinnedPlan(policyBytes: $policy, policyDigest: $policyDigest, catalogBytes: $catalog),
    entries: [new AttestedObservation(
        attestation: new ArtifactAttestation(path: (string) realpath($options['observation']), sha256: Sha256::of($observation)->digits, bundle: $bundle),
        signer: $signer,
        expected: new ObservationContext(
            requirementId: 'KC-CFG-SEALED-ALIASES-01',
            subject: new ObservationSubject(
                repository: 'KaririCode-PHP/configurator',
                revision: $revision,
                catalogSha256: Sha256::of($catalog),
                lockSha256: $lock,
            ),
            verifier: new ObservationVerifier(id: 'configurator-sealed-snapshot-2', sha256: $snapshot),
            execution: new ObservationExecution(runId: $options['run'], outcome: VerifierOutcome::Completed, environmentSha256: $image),
        ),
        artifacts: ['receipt.json' => $receipt],
    )],
    verifier: new PinnedVerifier(path: $options['gh'], sha256: $verifier),
    context: new TrustedExecutionContext(
        repository: 'KaririCode-PHP/configurator',
        revision: $revision,
        lockSha256: $lock,
        environmentSha256: $image,
        runId: $options['run'],
        signer: $signer,
    ),
);
echo $report->json, PHP_EOL;
exit($report->exitCode);
