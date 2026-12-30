<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use JsonException;
use KaririCode\Devkit\Documentation\AdmittedExport;
use KaririCode\Devkit\Documentation\DependencyStatus;
use KaririCode\Devkit\Documentation\ExportedInventory;
use KaririCode\Devkit\Documentation\FileDigest;
use KaririCode\Devkit\Documentation\KnowledgeInspection;
use KaririCode\Devkit\Documentation\KnowledgeSection;
use KaririCode\Devkit\Documentation\Reference;
use KaririCode\Devkit\Documentation\SymbolIdentity;
use KaririCode\Devkit\ValueObject\GitRevision;
use KaririCode\Devkit\ValueObject\Sha256;

/**
 * Independent consumer admission checks for the versioned interchange profile.
 * Hashes are consistency checks, never authentication.
 *
 * @internal
 */
final class DocumentationKnowledgeIntegrity
{
    /**
     * The first export of each package that passes its inspection, by package, in the order given. An artifact
     * that is refused, or repeats a package, adds its issues instead.
     *
     * @param list<string> $artifacts
     * @param list<string> $issues
     * @return array<string, AdmittedExport>
     */
    public function admit(array $artifacts, bool $publication, array &$issues): array
    {
        $admitted = [];
        foreach ($artifacts as $position => $bytes) {
            $inspection = $this->inspect($bytes);
            $package = $inspection->package;
            if (! $inspection->passed || null === $package || ($publication && ! $inspection->publicationEligible)) {
                $issues[] = 'Artifact ' . ($position + 1) . ': not admitted.';
                array_push($issues, ...$inspection->issues);

                continue;
            }
            if (isset($admitted[$package])) {
                $issues[] = 'Duplicate component: ' . $package;

                continue;
            }
            $admitted[$package] = new AdmittedExport($package, $bytes, $inspection->revision, $inspection->tag, $inspection->symbols, $inspection->references);
        }

        return $admitted;
    }

    public function inspect(string $bytes): KnowledgeInspection
    {
        try {
            $envelope = DocumentationJsonFields::of($this->encodable(json_decode($bytes, true, flags: JSON_THROW_ON_ERROR)));
        } catch (JsonException) {
            return new KnowledgeInspection(['Invalid JSON.']);
        }
        $sections = Decoded::array($envelope?->value('sections'));
        $manifest = Decoded::array($envelope?->value('manifest'));
        if (! $envelope instanceof DocumentationJsonFields || '1.0' !== $envelope->value('schemaVersion') || null === $sections || null === $manifest) {
            return new KnowledgeInspection(['Unsupported knowledge envelope.']);
        }

        $issues = $this->manifestIssues($sections, $manifest, $envelope->value('sectionsSha256'));
        $inventory = $this->inventory($envelope, $sections['inventory'] ?? null, $issues);
        if (\is_string($inventory)) {
            return new KnowledgeInspection([$inventory]);
        }

        return $this->assess($envelope, $sections, $inventory, $issues);
    }

    /**
     * Check an identified export against its envelope, its sections and its bindings.
     *
     * @param array<array-key, mixed> $sections
     * @param list<string> $issues
     */
    private function assess(DocumentationJsonFields $envelope, array $sections, ExportedInventory $inventory, array $issues): KnowledgeInspection
    {
        $symbols = $this->symbols($sections, $inventory->sources, $issues);
        $references = $this->references($sections, $inventory->sources, $symbols, $issues);
        $gateIssues = $this->gateIssues($sections, $issues);
        if (([] === $gateIssues) !== $envelope->value('passed') || $gateIssues !== $envelope->value('issues')) {
            $issues[] = 'Gate status mismatch.';
        }

        array_push($issues, ...$this->provenanceIssues($envelope, $sections, \count($inventory->sources)));
        $tag = $this->releaseTag($envelope, $sections, $issues);

        return new KnowledgeInspection([...$issues, ...$gateIssues], $inventory->package, $envelope->string('revision'), $tag, $symbols, $references);
    }

    /**
     * @param array<array-key, mixed> $sections
     * @param array<array-key, mixed> $manifest
     * @return list<string>
     */
    private function manifestIssues(array $sections, array $manifest, mixed $combined): array
    {
        $issues = [];
        $expected = [];
        foreach (KnowledgeSection::cases() as $case) {
            if ($this->omitted($sections, $case)) {
                continue;
            }
            $section = $sections[$case->value] ?? null;
            if (! \is_array($section) || $case->version() !== ($section['schemaVersion'] ?? null)) {
                $issues[] = 'Missing or unsupported section: ' . $case->value;

                continue;
            }
            $expected[] = ['name' => $case->value, 'schemaVersion' => $case->version(), 'sha256' => $this->digest($section)];
        }
        if (array_keys($sections) !== array_column($expected, 'name') || $manifest !== $expected || $combined !== $this->digest($sections)) {
            $issues[] = 'Section manifest or digest mismatch.';
        }

        return $issues;
    }

    /**
     * Whether an optional section is absent, as it is from an export without provenance or release.
     *
     * @param array<array-key, mixed> $sections
     */
    private function omitted(array $sections, KnowledgeSection $section): bool
    {
        return $section->isOptional() && ! \array_key_exists($section->value, $sections);
    }

    /**
     * The package and the sources that the inventory section states, or why it cannot be read.
     *
     * @param list<string> $issues
     */
    private function inventory(DocumentationJsonFields $envelope, mixed $section, array &$issues): ExportedInventory|string
    {
        $entries = DocumentationJsonFields::of($section)?->list('sources');
        if (! \is_array($section) || null === $entries) {
            return 'Invalid inventory section.';
        }
        $package = $section['package'] ?? null;
        if (! \is_array($package)) {
            return 'Invalid package metadata.';
        }
        $name = $this->packageName(new DocumentationJsonFields($package));
        if (null === $name) {
            return 'Invalid package identity.';
        }
        if ($package !== $envelope->value('package') || \count($entries) !== $envelope->value('sourceCount') || $this->digest($section) !== $envelope->value('inventorySha256')) {
            $issues[] = 'Inventory envelope mismatch.';
        }

        return new ExportedInventory($name, $this->sources($entries, $issues));
    }

    /** The Composer name of a package that also states its PHP constraint; null when it lacks either. */
    private function packageName(DocumentationJsonFields $package): ?string
    {
        $name = $package->string('name');
        if (null === $name || null === $package->string('php') || 1 !== preg_match('~^[a-z0-9][a-z0-9_.-]*/[a-z0-9][a-z0-9_.-]*$~D', $name)) {
            return null;
        }

        return $name;
    }

    /**
     * The digest of each source, by its path.
     *
     * @param list<mixed> $entries
     * @param list<string> $issues
     * @return array<string, string>
     */
    private function sources(array $entries, array &$issues): array
    {
        $sources = [];
        foreach (array_map($this->source(...), $entries) as $source) {
            if (! $source instanceof FileDigest || isset($sources[$source->path])) {
                $issues[] = 'Invalid or duplicate source identity.';

                continue;
            }
            $sources[$source->path] = $source->sha256;
        }

        return $sources;
    }

    private function source(mixed $entry): ?FileDigest
    {
        $fields = DocumentationJsonFields::of($entry);
        $path = $fields?->string('path');
        $sha256 = $fields?->string('sha256');
        if (null === $path || null === $sha256 || null === $fields?->string('role') || ! $this->safePath($path) || 1 !== preg_match(Sha256::PATTERN, $sha256)) {
            return null;
        }

        return new FileDigest($path, $sha256);
    }

    /**
     * @param array<array-key, mixed> $sections
     * @param array<string, string> $sources
     * @param list<string> $issues
     * @return list<SymbolIdentity>
     */
    private function symbols(array $sections, array $sources, array &$issues): array
    {
        $rows = DocumentationJsonFields::of($sections['declarations'] ?? null)?->list('symbols');
        if (null === $rows) {
            $issues[] = 'Invalid declaration index.';

            return [];
        }
        $symbols = [];
        foreach (array_map(fn(mixed $row): ?SymbolIdentity => $this->symbol($row, $sources), $rows) as $symbol) {
            if (! $symbol instanceof SymbolIdentity) {
                $issues[] = 'Invalid declaration source identity.';

                continue;
            }
            $symbols[] = $symbol;
        }

        return $symbols;
    }

    /**
     * A declaration whose source identity is in the inventory, or null.
     *
     * @param array<string, string> $sources
     */
    private function symbol(mixed $row, array $sources): ?SymbolIdentity
    {
        $fields = DocumentationJsonFields::of($row);
        $name = $fields?->string('name');
        $path = $fields?->string('path');
        $sha256 = $fields?->string('sha256');
        $line = $fields?->int('line');
        if (null === $name || '' === $name || null === $path || null === $sha256 || null === $line || $line < 1 || ($sources[$path] ?? null) !== $sha256) {
            return null;
        }

        return new SymbolIdentity($name, $path, $sha256, $line);
    }

    /**
     * @param array<array-key, mixed> $sections
     * @param array<string, string> $sources
     * @param list<SymbolIdentity> $symbols
     * @param list<string> $issues
     * @return list<Reference>
     */
    private function references(array $sections, array $sources, array $symbols, array &$issues): array
    {
        $rows = DocumentationJsonFields::of($sections['architecture'] ?? null)?->list('edges');
        if (null === $rows) {
            $issues[] = 'Invalid architectural edge index.';

            return [];
        }
        $owners = $this->owners($symbols);
        $references = [];
        foreach (array_map($this->reference(...), $rows) as $reference) {
            if (! $reference instanceof Reference || ! $this->locates($reference, $sources, $owners)) {
                $issues[] = 'Invalid architectural reference.';

                continue;
            }
            if (! $this->classifies($reference, $owners)) {
                $issues[] = 'Architectural reference status or owner mismatch.';

                continue;
            }
            $references[] = $reference;
        }

        return $references;
    }

    /**
     * The files that declare each name, keyed by the lowercase name.
     *
     * @param list<SymbolIdentity> $symbols
     * @return array<string, list<string>>
     */
    private function owners(array $symbols): array
    {
        $owners = [];
        foreach ($symbols as $symbol) {
            $owners[strtolower($symbol->name)][] = $symbol->path;
        }

        return $owners;
    }

    private function reference(mixed $row): ?Reference
    {
        $fields = DocumentationJsonFields::of($row);
        $from = $fields?->string('from');
        $to = $fields?->string('to');
        $relation = $fields?->string('relation');
        $status = DependencyStatus::tryFrom($fields?->string('status') ?? '');
        $path = $fields?->string('path');
        $line = $fields?->int('line');
        if (null === $from || null === $to || '' === $to || null === $relation || ! $status instanceof DependencyStatus || null === $path || null === $line || $line < 1) {
            return null;
        }

        return new Reference($from, $to, $relation, $status, $path, $line);
    }

    /**
     * Whether the reference sits in an inventoried file that declares its origin.
     *
     * @param array<string, string> $sources
     * @param array<string, list<string>> $owners
     */
    private function locates(Reference $reference, array $sources, array $owners): bool
    {
        return isset($sources[$reference->path]) && \in_array($reference->path, $owners[strtolower($reference->from)] ?? [], true);
    }

    /**
     * Whether the recorded status is the one the declarations give and the origin is declared once.
     *
     * @param array<string, list<string>> $owners
     */
    private function classifies(Reference $reference, array $owners): bool
    {
        return DependencyStatus::ofDeclarations(\count($owners[strtolower($reference->to)] ?? [])) === $reference->status
            && 1 === \count($owners[strtolower($reference->from)]);
    }

    /**
     * @param array<array-key, mixed> $sections
     * @param list<string> $issues
     * @return list<string>
     */
    private function gateIssues(array $sections, array &$issues): array
    {
        $messages = [];
        foreach (KnowledgeSection::cases() as $case) {
            if (! $case->isGate() || $this->omitted($sections, $case)) {
                continue;
            }
            $diagnostics = DocumentationJsonFields::of($sections[$case->value] ?? null)?->list('issues');
            if (null === $diagnostics) {
                $issues[] = 'Invalid gate report: ' . $case->value;

                continue;
            }
            $strings = Decoded::strings($diagnostics);
            if (\count($strings) !== \count($diagnostics)) {
                array_push($issues, ...array_fill(0, \count($diagnostics) - \count($strings), 'Invalid gate diagnostic: ' . $case->value));
            }
            foreach ($strings as $message) {
                $messages[] = $case->value . ': ' . $message;
            }
        }

        return $messages;
    }

    /**
     * @param array<array-key, mixed> $sections
     * @return list<string>
     */
    private function provenanceIssues(DocumentationJsonFields $envelope, array $sections, int $checked): array
    {
        $requested = $envelope->value('provenanceRequested');
        if (true === $requested) {
            return $this->provenanceHolds($sections['provenance'] ?? null, $envelope->value('revision'), $checked) ? [] : ['Invalid provenance identity.'];
        }
        if (false !== $requested || null !== $envelope->value('revision') || \array_key_exists('provenance', $sections)) {
            return ['Unexpected provenance state.'];
        }

        return [];
    }

    /** Whether the provenance section names the export revision and checked every inventoried source. */
    private function provenanceHolds(mixed $section, mixed $revision, int $checked): bool
    {
        $provenance = DocumentationJsonFields::of($section);

        return $provenance instanceof DocumentationJsonFields
            && \is_string($revision)
            && 1 === preg_match(GitRevision::PATTERN, $revision)
            && $revision === $provenance->value('revision')
            && $checked === $provenance->value('checked');
    }

    /**
     * The release tag the export is bound to; null when it has no valid release section.
     *
     * @param array<array-key, mixed> $sections
     * @param list<string> $issues
     */
    private function releaseTag(DocumentationJsonFields $envelope, array $sections, array &$issues): ?string
    {
        if (! \array_key_exists('release', $sections)) {
            return null;
        }
        $release = DocumentationJsonFields::of($sections['release']);
        $tag = $release?->string('tag');
        if (true !== $envelope->value('provenanceRequested') || ! $release instanceof DocumentationJsonFields || null === $tag || ! DocumentationReleaseIdentity::validTag($tag) || $envelope->value('revision') !== $release->value('revision')) {
            $issues[] = 'Invalid release identity.';

            return null;
        }

        return $tag;
    }

    private function safePath(string $path): bool
    {
        if ('' === $path || str_contains($path, '\\') || str_contains($path, ':') || str_contains($path, "\0")) {
            return false;
        }

        return array_all(explode('/', $path), fn($segment): bool => ! \in_array($segment, ['', '.', '..'], true));
    }

    /** @param array<array-key, mixed> $value */
    private function digest(array $value): string
    {
        return hash('sha256', json_encode($value, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    /** The decoded value, once it is known to encode again: a number beyond the float range decodes to INF, which the digests of the export cannot encode. */
    private function encodable(mixed $data): mixed
    {
        json_encode($data, JSON_THROW_ON_ERROR);

        return $data;
    }
}
