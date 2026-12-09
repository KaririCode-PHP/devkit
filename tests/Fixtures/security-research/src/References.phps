<?php

declare(strict_types=1);

namespace Probe;

/** Request data that reaches an HTML sink, or does not, through a reference between two local variables. */
final class References
{
    public function readThroughAlias(): void
    {
        $value = (string) $_GET['q'];
        $alias = &$value;
        echo '<p>' . $alias . '</p>'; // probe: vulnerable psalm-taint=TaintedHtml+TaintedTextWithQuotes semgrep=none reference-flow=reported
    }

    public function writeThroughAlias(): void
    {
        $text = 'fixed';
        $alias = &$text;
        $alias = (string) $_GET['q'];
        echo '<p>' . $text . '</p>'; // probe: vulnerable psalm-taint=TaintedHtml+TaintedTextWithQuotes semgrep=none reference-flow=reported
    }

    public function writeThroughAliasChain(): void
    {
        $first = 'fixed';
        $second = &$first;
        $third = &$second;
        $third = (string) $_GET['q'];
        echo '<p>' . $first . '</p>'; // probe: vulnerable psalm-taint=TaintedHtml+TaintedTextWithQuotes semgrep=none reference-flow=reported
    }

    public function writeThroughConditionalAlias(bool $flag): void
    {
        $left = 'fixed';
        $right = 'fixed';
        if ($flag) {
            $alias = &$left;
        } else {
            $alias = &$right;
        }
        $alias = (string) $_GET['q'];
        echo '<p>' . $left . '</p>'; // probe: vulnerable psalm-taint=none semgrep=none reference-flow=reported
    }

    public function overwrittenThroughConditionalAlias(bool $flag): void
    {
        $left = (string) $_GET['q'];
        $right = (string) $_GET['q'];
        if ($flag) {
            $alias = &$left;
        } else {
            $alias = &$right;
        }
        $alias = 'fixed';
        echo '<p>' . $left . '</p>'; // probe: vulnerable psalm-taint=TaintedHtml+TaintedTextWithQuotes semgrep=none reference-flow=reported
    }

    public function overwrittenThroughAlias(): void
    {
        $text = (string) $_GET['q'];
        $alias = &$text;
        $alias = 'fixed';
        echo '<p>' . $text . '</p>'; // probe: safe psalm-taint=none semgrep=none reference-flow=none
    }

    public function writeAfterAliasIsUnset(): void
    {
        $text = 'fixed';
        $alias = &$text;
        unset($alias);
        $alias = (string) $_GET['q'];
        echo '<p>' . $text . '</p>'; // probe: safe psalm-taint=none semgrep=none reference-flow=none
    }

    public function writeAfterAliasIsRebound(): void
    {
        $text = 'fixed';
        $other = 'fixed';
        $alias = &$text;
        $alias = &$other;
        $alias = (string) $_GET['q'];
        echo '<p>' . $text . '</p>'; // probe: safe psalm-taint=none semgrep=none reference-flow=none
    }

    public function escapedThroughAlias(): void
    {
        $text = (string) $_GET['q'];
        $alias = &$text;
        $alias = htmlspecialchars($alias, ENT_QUOTES, 'UTF-8');
        echo '<p>' . $text . '</p>'; // probe: safe psalm-taint=none semgrep=none reference-flow=none
    }
}
