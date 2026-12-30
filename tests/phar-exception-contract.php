<?php

declare(strict_types=1);

use KaririCode\Contract\Exception\Configuration;
use KaririCode\Contract\Exception\Runtime;
use KaririCode\Devkit\Exception\InvalidComposerAuditReportException;
use KaririCode\Devkit\Exception\UnsupportedComposerAuditVersionException;
use KaririCode\Devkit\Security\BoundedResult;
use KaririCode\Devkit\Security\ComposerAuditAdapter;
use KaririCode\Devkit\Security\ExecutionOutcome;
use KaririCode\Devkit\ValueObject\Sha256;

require 'phar://' . __DIR__ . '/kcode.phar/vendor/autoload.php';

$configurationFailure = false;
$runtimeFailure = false;

try {
    new ComposerAuditAdapter(version: '2.7.9', sha256: Sha256::from(str_repeat('a', 64)), root: __DIR__);
} catch (Configuration $failure) {
    $configurationFailure = $failure instanceof UnsupportedComposerAuditVersionException && $failure->getCode() === 9601;
}

try {
    $adapter = new ComposerAuditAdapter(version: '2.11.4', sha256: Sha256::from(str_repeat('a', 64)), root: __DIR__);
    $adapter->normalize(new BoundedResult(outcome: ExecutionOutcome::Completed, exitCode: 0, stdout: '{}', stderr: ''));
} catch (Runtime $failure) {
    $runtimeFailure = $failure instanceof InvalidComposerAuditReportException && $failure->getCode() === 9604;
}

if (! $configurationFailure || ! $runtimeFailure) {
    fwrite(STDERR, "Standalone PHAR did not enforce the Composer audit exception contract.\n");
    exit(1);
}

echo "Standalone PHAR uses the official exception families.\n";
