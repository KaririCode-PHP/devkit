<?php

declare(strict_types=1);

use KaririCode\Devkit\Tests\Research\ReferenceFlow\ReferenceFlow;

/**
 * The P4.2 experiment on the research probes, or a survey of a tree of PHP files. Research only: no
 * DevKit command and no CI gate runs it. KaririCode Parser is not a dependency of DevKit: install it
 * anywhere (`composer require kariricode/parser:4.14.0` in an empty directory) and give its autoloader.
 *
 * Usage: php tests/security-research-experiment.php --parser=<vendor/autoload.php> [--survey=<directory>]
 *
 * Without --survey, every probe of tests/Fixtures/security-research gets a verdict, which is compared
 * with the `reference-flow` part of its label. Exit code 0: every verdict is the labeled one; 1: one
 * differs; 2: the experiment did not run. With --survey, the function bodies of the tree are counted.
 */

(static function (array $argv): void {
    $options = [];
    foreach (array_slice($argv, 1) as $argument) {
        if (1 === preg_match('/\A--(parser|survey)=(.+)\z/s', $argument, $match)) {
            $options[$match[1]] = $match[2];
        }
    }
    $autoloader = realpath($options['parser'] ?? '');
    $tree = isset($options['survey']) ? realpath($options['survey']) : null;
    if (false === $autoloader || ! is_file($autoloader) || false === $tree || count($options) !== count($argv) - 1) {
        fwrite(STDERR, "Usage: php tests/security-research-experiment.php --parser=<vendor/autoload.php> [--survey=<directory>]\n");
        exit(2);
    }
    require $autoloader;
    foreach (['FlowState', 'BodyScope', 'FlowDomain', 'ReferenceFlow'] as $class) {
        require __DIR__ . '/Research/ReferenceFlow/' . $class . '.php';
    }
    $experiment = new ReferenceFlow();
    $footer = static fn (): string => sprintf(
        "Elapsed %.2f s, peak memory %.0f MiB (process), %.0f MiB (PHP).\n",
        microtime(true) - (float) $_SERVER['REQUEST_TIME_FLOAT'],
        getrusage()['ru_maxrss'] / 1024,
        memory_get_peak_usage(true) / 1_048_576,
    );

    if (null !== $tree) {
        $count = ['files' => 0, 'not parsed' => 0, 'bodies' => 0, ReferenceFlow::NOT_APPLICABLE => 0, ReferenceFlow::UNSUPPORTED => 0, ReferenceFlow::ANALYSED => 0];
        $reasons = [];
        $sinks = [];
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tree, FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if (! $file instanceof SplFileInfo || ! $file->isFile() || 'php' !== $file->getExtension()) {
                continue;
            }
            ++$count['files'];

            try {
                $bodies = $experiment->analyse((string) file_get_contents($file->getPathname()));
            } catch (Throwable) {
                ++$count['not parsed'];

                continue;
            }
            foreach ($bodies as $body) {
                ++$count['bodies'];
                ++$count[$body['status']];
                if (null !== $body['reason']) {
                    $reasons[$body['reason']] = ($reasons[$body['reason']] ?? 0) + 1;
                }
                if (ReferenceFlow::NOT_APPLICABLE !== $body['status']) {
                    foreach ($body['sinks'] as $verdict) {
                        $sinks[$verdict] = ($sinks[$verdict] ?? 0) + 1;
                    }
                }
            }
        }
        $binding = $count[ReferenceFlow::UNSUPPORTED] + $count[ReferenceFlow::ANALYSED];
        fwrite(STDOUT, sprintf("Files: %d (%d not parsed). Function bodies: %d.\n", $count['files'], $count['not parsed'], $count['bodies']));
        fwrite(STDOUT, sprintf("Bodies that bind a reference: %d. Analysed: %d. Unsupported: %d.\n", $binding, $count[ReferenceFlow::ANALYSED], $count[ReferenceFlow::UNSUPPORTED]));
        arsort($reasons);
        foreach ($reasons as $reason => $number) {
            fwrite(STDOUT, sprintf("  %4d  %s\n", $number, $reason));
        }
        ksort($sinks);
        fwrite(STDOUT, 'Sinks in bodies that bind a reference: ' . ([] === $sinks ? 'none' : json_encode($sinks, JSON_THROW_ON_ERROR)) . PHP_EOL);
        fwrite(STDOUT, $footer());
        exit(0);
    }

    $different = 0;
    $verdicts = [];
    $matrix = ['baseline' => [], 'experiment' => [], 'both' => []];
    $tally = static function (string $detector, string $truth, bool $reported) use (&$matrix): void {
        $cell = 'vulnerable' === $truth ? ($reported ? 'TP' : 'FN') : ($reported ? 'FP' : 'TN');
        $matrix[$detector][$cell] = ($matrix[$detector][$cell] ?? 0) + 1;
    };
    foreach (glob(__DIR__ . '/Fixtures/security-research/src/*.phps') ?: [] as $file) {
        $source = (string) file_get_contents($file);
        $bodies = $experiment->analyse($source);
        foreach (explode("\n", $source) as $index => $text) {
            if (1 !== preg_match('~// probe: (vulnerable|safe) psalm-taint=(\S+) semgrep=(\S+) reference-flow=(\S+)\z~', $text, $match)) {
                continue;
            }
            $line = $index + 1;
            $verdict = null;
            $name = '?';
            $span = PHP_INT_MAX;
            foreach ($bodies as $body) {
                if ($body['from'] <= $line && $line <= $body['to'] && $body['to'] - $body['from'] < $span) {
                    $span = $body['to'] - $body['from'];
                    $name = $body['name'];
                    $verdict = $body['sinks'][$line] ?? (ReferenceFlow::ANALYSED === $body['status'] ? ReferenceFlow::NONE : $body['status']);
                    $reason = $body['reason'];
                }
            }
            $verdicts[$verdict ?? '?'] = ($verdicts[$verdict ?? '?'] ?? 0) + 1;
            $baseline = 'none' !== $match[2] || 'none' !== $match[3];
            $tally('baseline', $match[1], $baseline);
            $tally('both', $match[1], $baseline || ReferenceFlow::REPORTED === $verdict);
            if (ReferenceFlow::REPORTED === $verdict || ReferenceFlow::NONE === $verdict) {
                $tally('experiment', $match[1], ReferenceFlow::REPORTED === $verdict);
            }
            $same = $verdict === $match[4];
            $different += $same ? 0 : 1;
            fwrite(STDOUT, sprintf(
                "%-4s %-10s %-14s %-62s %s\n",
                $same ? 'PASS' : 'FAIL',
                $match[1],
                $verdict ?? '?',
                $name,
                ($same ? '' : 'expected ' . $match[4] . '. ') . (ReferenceFlow::UNSUPPORTED === $verdict ? ($reason ?? 'a value outside the model reaches the sink') : ''),
            ));
        }
    }
    ksort($verdicts);
    fwrite(STDOUT, PHP_EOL . 'Verdicts: ' . json_encode($verdicts, JSON_THROW_ON_ERROR) . PHP_EOL);
    foreach ($matrix as $detector => $cells) {
        $cells += ['TP' => 0, 'FN' => 0, 'FP' => 0, 'TN' => 0];
        fwrite(STDOUT, sprintf(
            "%-10s TP %2d  FN %2d  FP %2d  TN %2d  precision %s  recall %s\n",
            $detector,
            $cells['TP'],
            $cells['FN'],
            $cells['FP'],
            $cells['TN'],
            0 === $cells['TP'] + $cells['FP'] ? 'null' : number_format($cells['TP'] / ($cells['TP'] + $cells['FP']), 2),
            0 === $cells['TP'] + $cells['FN'] ? 'null' : number_format($cells['TP'] / ($cells['TP'] + $cells['FN']), 2),
        ));
    }
    fwrite(STDOUT, sprintf("%d verdict(s) differ from the label.\n", $different) . $footer());
    exit(0 === $different ? 0 : 1);
})($argv);
