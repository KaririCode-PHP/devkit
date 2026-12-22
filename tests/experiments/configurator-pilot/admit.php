<?php

declare(strict_types=1);

use KaririCode\Devkit\Architecture\AttestedAdmissionReport;
use KaririCode\Devkit\Architecture\TrustedExecutionContext;
use KaririCode\Devkit\Security\ArtifactAttestation;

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
$locks = 1 === preg_match('/\A[a-f0-9]{40}\z/', $options['revision']) ? $read(__DIR__ . '/' . $options['revision'] . '.locks.sha256') : false;
$observation = $read($options['observation']);
$receipt = $read($options['receipt']);
$bundle = $read($options['bundle']);
if (false === $locks || 1 !== preg_match('/^([a-f0-9]{64})  composer\.lock$/m', $locks, $lock) || false === $observation || false === $receipt || false === $bundle) {
    fwrite(STDERR, "Unknown revision, or a missing observation, receipt or bundle.\n");
    exit(2);
}

$policy = (string) $read(__DIR__ . '/policy-proposal.json');
$catalog = (string) $read(__DIR__ . '/component-catalog.json');
$signer = [
    'repository' => 'KaririCode-PHP/devkit',
    'revision' => $options['signer-revision'],
    'ref' => $options['signer-ref'],
    'workflow' => '.github/workflows/configurator-pilot.yml',
];
$report = new AttestedAdmissionReport()->execute(
    inputs: ['policyBytes' => $policy, 'policyDigest' => $options['policy-sha256'], 'catalogBytes' => $catalog],
    entries: [[
        'attestation' => new ArtifactAttestation(path: (string) realpath($options['observation']), sha256: hash('sha256', $observation), bundle: $bundle),
        'signer' => $signer,
        'expected' => [
            'requirementId' => 'KC-CFG-SEALED-ALIASES-01',
            'subject' => [
                'repository' => 'KaririCode-PHP/configurator',
                'revision' => $options['revision'],
                'catalogSha256' => hash('sha256', $catalog),
                'lockSha256' => $lock[1],
            ],
            'verifier' => ['id' => 'configurator-sealed-snapshot-2', 'sha256' => (string) hash_file('sha256', __DIR__ . '/sealed-snapshot.php')],
            'execution' => ['runId' => $options['run'], 'outcome' => 'completed', 'environmentSha256' => $options['image-sha256']],
        ],
        'artifacts' => ['receipt.json' => $receipt],
    ]],
    verifier: ['path' => $options['gh'], 'digest' => $options['gh-sha256']],
    context: new TrustedExecutionContext(
        repository: 'KaririCode-PHP/configurator',
        revision: $options['revision'],
        lockSha256: $lock[1],
        environmentSha256: $options['image-sha256'],
        runId: $options['run'],
        signer: $signer,
    ),
);
echo $report['json'], PHP_EOL;
exit($report['exitCode']);
