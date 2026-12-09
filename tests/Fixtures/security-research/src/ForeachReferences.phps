<?php

declare(strict_types=1);

namespace Probe;

/** Request data written to, or removed from, the elements of an array through a foreach by reference. */
final class ForeachReferences
{
    public function elementsWrittenByReference(): void
    {
        $items = ['fixed', 'fixed'];
        foreach ($items as &$item) {
            $item = (string) $_GET['q'];
        }
        unset($item);
        echo '<p>' . $items[0] . '</p>'; // probe: vulnerable psalm-taint=none semgrep=none reference-flow=reported
    }

    public function elementsWrittenByReferenceWithAKey(): void
    {
        $items = ['first' => 'fixed', 'second' => 'fixed'];
        foreach ($items as $key => &$item) {
            $item = $key . (string) $_GET['q'];
        }
        unset($item);
        echo '<p>' . $items['second'] . '</p>'; // probe: vulnerable psalm-taint=none semgrep=none reference-flow=reported
    }

    public function lastElementWrittenThroughTheLeftoverReference(): void
    {
        $items = ['fixed', 'fixed'];
        foreach ($items as &$item) {
        }
        $item = (string) $_GET['q'];
        echo '<p>' . $items[1] . '</p>'; // probe: vulnerable psalm-taint=none semgrep=none reference-flow=reported
    }

    public function secondLoopWritesThroughTheLeftoverReference(): void
    {
        $items = ['fixed', 'fixed'];
        foreach ($items as &$item) {
        }
        foreach ([(string) $_GET['q']] as $item) {
        }
        echo '<p>' . $items[1] . '</p>'; // probe: vulnerable psalm-taint=none semgrep=none reference-flow=reported
    }

    public function elementsEscapedOnOnePathOnly(bool $flag): void
    {
        $items = [(string) $_GET['q'], (string) $_GET['q']];
        foreach ($items as &$item) {
            if ($flag) {
                $item = htmlspecialchars($item, ENT_QUOTES, 'UTF-8');
            }
        }
        unset($item);
        echo '<p>' . $items[0] . '</p>'; // probe: vulnerable psalm-taint=none semgrep=none reference-flow=reported
    }

    public function loopLeftBeforeEveryElementIsEscaped(bool $flag): void
    {
        $items = [(string) $_GET['q'], (string) $_GET['q']];
        foreach ($items as &$item) {
            if ($flag) {
                break;
            }
            $item = htmlspecialchars($item, ENT_QUOTES, 'UTF-8');
        }
        unset($item);
        echo '<p>' . $items[1] . '</p>'; // probe: vulnerable psalm-taint=TaintedHtml+TaintedTextWithQuotes semgrep=none reference-flow=reported
    }

    public function elementsEscapedByReference(): void
    {
        $items = [(string) $_GET['q'], (string) $_GET['q']];
        foreach ($items as &$item) {
            $item = htmlspecialchars($item, ENT_QUOTES, 'UTF-8');
        }
        unset($item);
        echo '<p>' . $items[0] . '</p>'; // probe: safe psalm-taint=none semgrep=none reference-flow=none
    }

    public function elementsReplacedByReference(): void
    {
        $items = [(string) $_GET['q'], (string) $_GET['q']];
        foreach ($items as &$item) {
            $item = 'fixed';
        }
        unset($item);
        echo '<p>' . $items[1] . '</p>'; // probe: safe psalm-taint=TaintedHtml+TaintedTextWithQuotes semgrep=none reference-flow=none
    }

    public function onlyTheFirstElementIsWritten(): void
    {
        $items = ['fixed', 'fixed'];
        foreach ($items as $key => &$item) {
            if (0 === $key) {
                $item = (string) $_GET['q'];
            }
        }
        unset($item);
        echo '<p>' . $items[1] . '</p>'; // probe: safe psalm-taint=none semgrep=none reference-flow=reported
    }

    public function elementsWrittenByValue(): void
    {
        $items = ['fixed', 'fixed'];
        foreach ($items as $item) {
            $item = (string) $_GET['q'];
        }
        echo '<p>' . $items[0] . '</p>'; // probe: safe psalm-taint=none semgrep=none reference-flow=not-applicable
    }
}
