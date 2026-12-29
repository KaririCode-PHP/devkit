<?php

declare(strict_types=1);

// kcode runs the tool configurations committed at the root of this repository, which hold the quality gate of
// the KaririCode Specification (§29.1): PHPStan level max, Psalm errorLevel 1, PER-CS 3.0 and a PHPUnit run that
// fails on any risky test, warning, notice or deprecation (ADR-026).
return [
    'root_configs' => true,
    'tools' => ['infection/infection' => '0.35.10'],
];
