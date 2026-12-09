<?php

declare(strict_types=1);

namespace Probe;

/** Request data stored under a name that is computed at run time. */
final class DynamicNames
{
    public function variableVariableIsWritten(): void
    {
        $payload = 'fixed';
        $name = 'payload';
        $$name = (string) $_GET['q'];
        echo '<p>' . $payload . '</p>'; // probe: vulnerable psalm-taint=none semgrep=none reference-flow=not-applicable
    }

    public function dynamicPropertyIsWritten(): void
    {
        $box = new \stdClass();
        $field = 'text';
        $box->{$field} = (string) $_GET['q'];
        echo '<p>' . $box->text . '</p>'; // probe: vulnerable psalm-taint=none semgrep=none reference-flow=not-applicable
    }

    public function compactCollectsTheVariable(): void
    {
        $text = (string) $_GET['q'];
        $values = compact('text');
        echo '<p>' . $values['text'] . '</p>'; // probe: vulnerable psalm-taint=TaintedHtml+TaintedTextWithQuotes semgrep=none reference-flow=not-applicable
    }

    public function otherPropertyIsRead(): void
    {
        $box = new \stdClass();
        $box->label = 'fixed';
        $box->raw = (string) $_GET['q'];
        echo '<p>' . $box->label . '</p>'; // probe: safe psalm-taint=none semgrep=none reference-flow=not-applicable
    }

    public function otherVariableVariableIsWritten(): void
    {
        $payload = 'fixed';
        $unrelated = 'fixed';
        $name = 'unrelated';
        $$name = (string) $_GET['q'];
        echo '<p>' . $payload . '</p>'; // probe: safe psalm-taint=none semgrep=none reference-flow=not-applicable
    }
}
