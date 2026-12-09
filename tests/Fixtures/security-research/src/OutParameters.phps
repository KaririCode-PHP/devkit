<?php

declare(strict_types=1);

namespace Probe;

/** Request data that reaches an HTML sink, or does not, through by-reference parameters. */
final class OutParameters
{
    public function userFunctionWritesItsParameter(): void
    {
        $text = 'fixed';
        $this->fill($text);
        echo '<p>' . $text . '</p>'; // probe: vulnerable psalm-taint=none semgrep=none reference-flow=not-applicable
    }

    public function parseStrWritesItsResult(): void
    {
        $fields = [];
        parse_str((string) $_GET['q'], $fields);
        echo '<p>' . (string) ($fields['name'] ?? '') . '</p>'; // probe: vulnerable psalm-taint=none semgrep=none reference-flow=not-applicable
    }

    public function pregMatchWritesItsMatches(): void
    {
        $matches = [];
        preg_match('/^(.*)$/s', (string) $_GET['q'], $matches);
        echo '<p>' . ($matches[1] ?? '') . '</p>'; // probe: vulnerable psalm-taint=none semgrep=none reference-flow=not-applicable
    }

    public function userFunctionEscapesItsParameter(): void
    {
        $text = (string) $_GET['q'];
        $this->escape($text);
        echo '<p>' . $text . '</p>'; // probe: safe psalm-taint=TaintedHtml+TaintedTextWithQuotes semgrep=none reference-flow=not-applicable
    }

    public function userFunctionOverwritesItsParameter(): void
    {
        $text = (string) $_GET['q'];
        $this->reset($text);
        echo '<p>' . $text . '</p>'; // probe: safe psalm-taint=TaintedHtml+TaintedTextWithQuotes semgrep=none reference-flow=not-applicable
    }

    private function fill(string &$out): void
    {
        $out = (string) $_GET['q'];
    }

    private function escape(string &$text): void
    {
        $text = htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    }

    private function reset(string &$text): void
    {
        $text = 'fixed';
    }
}
