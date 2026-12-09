<?php

declare(strict_types=1);

namespace Probe;

/** Request data in one element of an array, read from that element or from another one. */
final class ArrayShapes
{
    public function taintedKeyIsRead(): void
    {
        $data = ['label' => 'fixed', 'raw' => (string) $_GET['q']];
        echo '<p>' . $data['raw'] . '</p>'; // probe: vulnerable psalm-taint=TaintedHtml+TaintedTextWithQuotes semgrep=none reference-flow=not-applicable
    }

    public function otherKeyIsRead(): void
    {
        $data = ['label' => 'fixed', 'raw' => (string) $_GET['q']];
        echo '<p>' . $data['label'] . '</p>'; // probe: safe psalm-taint=none semgrep=none reference-flow=not-applicable
    }

    public function nestedTaintedKeyIsRead(): void
    {
        $data = ['user' => ['name' => (string) $_GET['q'], 'role' => 'guest']];
        echo '<p>' . $data['user']['name'] . '</p>'; // probe: vulnerable psalm-taint=TaintedHtml+TaintedTextWithQuotes semgrep=none reference-flow=not-applicable
    }

    public function nestedOtherKeyIsRead(): void
    {
        $data = ['user' => ['name' => (string) $_GET['q'], 'role' => 'guest']];
        echo '<p>' . $data['user']['role'] . '</p>'; // probe: safe psalm-taint=none semgrep=none reference-flow=not-applicable
    }

    public function destructuredTaintedElementIsRead(): void
    {
        [$label, $raw] = ['fixed', (string) $_GET['q']];
        echo '<p>' . $raw . '</p>'; // probe: vulnerable psalm-taint=TaintedHtml+TaintedTextWithQuotes semgrep=none reference-flow=not-applicable
    }

    public function destructuredOtherElementIsRead(): void
    {
        [$label, $raw] = ['fixed', (string) $_GET['q']];
        echo '<p>' . $label . '</p>'; // probe: safe psalm-taint=none semgrep=none reference-flow=not-applicable
    }

    public function taintedKeyIsOverwritten(): void
    {
        $data = ['raw' => (string) $_GET['q']];
        $data['raw'] = 'fixed';
        echo '<p>' . $data['raw'] . '</p>'; // probe: safe psalm-taint=none semgrep=none reference-flow=not-applicable
    }

    public function taintedKeyIsReadThroughAVariableKey(): void
    {
        $data = ['label' => 'fixed', 'raw' => (string) $_GET['q']];
        $key = 'raw';
        echo '<p>' . $data[$key] . '</p>'; // probe: vulnerable psalm-taint=TaintedHtml+TaintedTextWithQuotes semgrep=none reference-flow=not-applicable
    }
}
