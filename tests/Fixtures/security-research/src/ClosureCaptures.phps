<?php

declare(strict_types=1);

namespace Probe;

/** Request data that crosses the boundary of a closure. */
final class ClosureCaptures
{
    public function writtenThroughAReferenceCapture(): void
    {
        $out = 'fixed';
        $collect = static function () use (&$out): void {
            $out = (string) $_GET['q'];
        };
        $collect();
        echo '<p>' . $out . '</p>'; // probe: vulnerable psalm-taint=TaintedHtml+TaintedTextWithQuotes semgrep=none reference-flow=unsupported
    }

    public function readThroughAValueCapture(): void
    {
        $text = (string) $_GET['q'];
        $show = static function () use ($text): void {
            echo '<p>' . $text . '</p>'; // probe: vulnerable psalm-taint=TaintedHtml+TaintedTextWithQuotes semgrep=none reference-flow=not-applicable
        };
        $show();
    }

    public function readThroughAnArrowFunction(): void
    {
        $text = (string) $_GET['q'];
        $render = static fn (): string => '<p>' . $text . '</p>';
        echo $render(); // probe: vulnerable psalm-taint=TaintedHtml+TaintedTextWithQuotes semgrep=none reference-flow=not-applicable
    }

    public function passedAsAnArgument(): void
    {
        $render = static function (string $text): void {
            echo '<p>' . $text . '</p>'; // probe: vulnerable psalm-taint=none semgrep=none reference-flow=not-applicable
        };
        $render((string) $_GET['q']);
    }

    public function capturedByValueBeforeTheWrite(): void
    {
        $text = 'fixed';
        $show = static function () use ($text): void {
            echo '<p>' . $text . '</p>'; // probe: safe psalm-taint=none semgrep=none reference-flow=not-applicable
        };
        $text = (string) $_GET['q'];
        $show();
    }

    public function escapedThroughAReferenceCapture(): void
    {
        $out = (string) $_GET['q'];
        $escape = static function () use (&$out): void {
            $out = htmlspecialchars($out, ENT_QUOTES, 'UTF-8');
        };
        $escape();
        echo '<p>' . $out . '</p>'; // probe: safe psalm-taint=TaintedHtml+TaintedTextWithQuotes semgrep=none reference-flow=unsupported
    }
}
