<?php

declare(strict_types=1);

// The configuration kcode generates, with one exception: the proof workloads of the perf:audit rules keep the exact
// forms they measure, which Rector would rewrite, such as array_search() into in_array() (ADR-027).

use Rector\Config\RectorConfig;
use Rector\Set\ValueObject\LevelSetList;
use Rector\Set\ValueObject\SetList;

return RectorConfig::configure()
    ->withPaths([
        __DIR__ . '/src',
        __DIR__ . '/tests',
    ])
    ->withSkip([
        __DIR__ . '/tests/Fixtures/performance',
    ])
    ->withPhpSets(php84: true)
    ->withSets([
        LevelSetList::UP_TO_PHP_84,
        SetList::CODE_QUALITY,
        SetList::DEAD_CODE,
        SetList::TYPE_DECLARATION,
    ])
    ->withImportNames(
        importShortClasses: false,
        removeUnusedImports: true,
    );
