<?php

declare(strict_types=1);

use KaririCode\Devkit\Security\EvidenceContext;
use KaririCode\Devkit\Security\ScannedSource;
use KaririCode\Devkit\Security\SecurityEvidence;
use KaririCode\Devkit\Security\TrustedPolicyLoader;

if ($argc !== 10) {
    fwrite(STDERR, "Expected PHAR, evidence, digest, config, config digest, policy, policy digest, revision and source digest.\n");
    exit(2);
}

[, $phar, $file, $digest, $configFile, $configDigest, $policyFile, $policyDigest, $revision, $sourceDigest] = $argv;

try {
    if (!hash_equals('27d68088e0d467b7c1f2a3349dab10608198415d88ef086192c7b56169a1bc9a', hash_file('sha256', $phar))) {
        throw new RuntimeException('DevKit digest mismatch.');
    }
    require 'phar://' . $phar . '/vendor/autoload.php';
    $bytes = file_get_contents($file, length: 8_388_609);
    if (!hash_equals($digest, hash('sha256', $bytes))) {
        throw new RuntimeException('Scan receipt digest mismatch.');
    }
    // The digest is separately captured from the trusted scan log. Read only
    // the generated run identity after binding the bytes to that receipt.
    $declared = SecurityEvidence::declaredContext($bytes);
    $context = new EvidenceContext(
        TrustedPolicyLoader::configuration(file_get_contents($configFile, length: 65_537), $configDigest),
        TrustedPolicyLoader::policy(file_get_contents($policyFile, length: 65_537), $policyDigest),
        new ScannedSource($revision, $sourceDigest, false),
        $declared['run_id'],
    );
    $decision = SecurityEvidence::verify($bytes, $digest, $context);
    echo json_encode(['valid' => true, 'revision' => $revision, 'source_sha256' => $sourceDigest, 'run_id' => $declared['run_id'], 'decision' => $decision], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT) . PHP_EOL;
    exit($decision['passed'] ? 0 : 1);
} catch (Throwable $failure) {
    // Do not expose provider payloads, paths or diagnostic exceptions.
    echo json_encode(['valid' => false, 'decision' => null], JSON_THROW_ON_ERROR) . PHP_EOL;
    exit(2);
}
