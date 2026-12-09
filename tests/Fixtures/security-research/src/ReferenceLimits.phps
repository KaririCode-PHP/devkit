<?php

declare(strict_types=1);

namespace Probe;

/** Local references combined with a construct the reference-flow experiment does not model. */
final class ReferenceLimits
{
    public function referenceToAnArrayElement(): void
    {
        $items = ['fixed', 'fixed'];
        $first = &$items[0];
        $first = (string) $_GET['q'];
        echo '<p>' . $items[0] . '</p>'; // probe: vulnerable psalm-taint=TaintedHtml+TaintedTextWithQuotes semgrep=none reference-flow=unsupported
    }

    public function referenceToAnObjectProperty(): void
    {
        $box = new \stdClass();
        $box->text = 'fixed';
        $alias = &$box->text;
        $alias = (string) $_GET['q'];
        echo '<p>' . $box->text . '</p>'; // probe: vulnerable psalm-taint=none semgrep=none reference-flow=unsupported
    }

    public function referenceStoredInAnArray(): void
    {
        $text = 'fixed';
        $box = [&$text];
        $box[0] = (string) $_GET['q'];
        echo '<p>' . $text . '</p>'; // probe: vulnerable psalm-taint=none semgrep=none reference-flow=unsupported
    }

    public function nestedLoopsByReference(): void
    {
        $rows = [['fixed'], ['fixed']];
        foreach ($rows as &$row) {
            foreach ($row as &$cell) {
                $cell = (string) $_GET['q'];
            }
        }
        unset($row, $cell);
        echo '<p>' . $rows[0][0] . '</p>'; // probe: vulnerable psalm-taint=none semgrep=none reference-flow=unsupported
    }

    public function aliasGivenToAMethodThatWritesIt(): void
    {
        $text = 'fixed';
        $alias = &$text;
        $this->fill($alias);
        echo '<p>' . $text . '</p>'; // probe: vulnerable psalm-taint=none semgrep=none reference-flow=unsupported
    }

    public function aliasGivenToAMethodThatEscapesIt(): void
    {
        $text = (string) $_GET['q'];
        $alias = &$text;
        $this->escape($alias);
        echo '<p>' . $text . '</p>'; // probe: safe psalm-taint=TaintedHtml+TaintedTextWithQuotes semgrep=none reference-flow=unsupported
    }

    public function aliasCapturedByAClosure(): void
    {
        $text = 'fixed';
        $alias = &$text;
        $write = static function () use (&$alias): void {
            $alias = (string) $_GET['q'];
        };
        $write();
        echo '<p>' . $text . '</p>'; // probe: vulnerable psalm-taint=TaintedHtml+TaintedTextWithQuotes semgrep=none reference-flow=unsupported
    }

    public function aliasWrittenThroughAVariableVariable(): void
    {
        $text = 'fixed';
        $alias = &$text;
        $name = 'alias';
        $$name = (string) $_GET['q'];
        echo '<p>' . $text . '</p>'; // probe: vulnerable psalm-taint=none semgrep=none reference-flow=unsupported
    }

    public function aliasOfAStaticVariable(): void
    {
        static $kept = 'fixed';
        $alias = &$kept;
        $alias = (string) $_GET['q'];
        echo '<p>' . $kept . '</p>'; // probe: vulnerable psalm-taint=TaintedHtml+TaintedTextWithQuotes semgrep=none reference-flow=unsupported
    }

    public function requestValueKeptInAPropertyInsideTheLoop(): void
    {
        $box = new \stdClass();
        $box->text = 'fixed';
        $items = ['fixed'];
        foreach ($items as &$item) {
            $box->text = (string) $_GET['q'];
        }
        unset($item);
        echo '<p>' . $box->text . '</p>'; // probe: vulnerable psalm-taint=none semgrep=none reference-flow=unsupported
    }

    private function fill(string &$out): void
    {
        $out = (string) $_GET['q'];
    }

    private function escape(string &$text): void
    {
        $text = htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    }
}
