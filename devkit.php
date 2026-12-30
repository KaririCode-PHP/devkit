<?php

declare(strict_types=1);

// kcode runs the tool configurations committed at the root of this repository, which hold the quality gate of
// the KaririCode Specification (§29.1): PHPStan level max, Psalm errorLevel 1, PER-CS 3.0 and a PHPUnit run that
// fails on any risky test, warning, notice or deprecation (ADR-026).
return [
    'root_configs' => true,
    // The exact versions the gates passed with; devkit.lock adds the graph of their dependencies (§19.6, ADR-046).
    'tools' => [
        'phpunit' => '12.5.52',
        'phpstan' => '2.4.1',
        'psalm' => '6.24.0',
        'php-cs-fixer' => '3.95.33',
        'rector' => '2.9.8',
        'infection/infection' => '0.35.10',
    ],
];
