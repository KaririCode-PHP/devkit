<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Documentation\EvidenceReport;
use KaririCode\Devkit\Documentation\FileDigest;
use KaririCode\Devkit\Documentation\Source;
use KaririCode\Devkit\Documentation\SourceRole;
use KaririCode\Devkit\Exception\InvalidDocumentationEvidenceManifestException;
use KaririCode\Devkit\Exception\UnreadableDocumentationEvidenceException;
use KaririCode\Devkit\ValueObject\Sha256;

/**
 * Checks the evidence files of a project against the digests that docs/evidence-manifest.json pins for them. The
 * manifest can only pin a file that the inventory gives the role of evidence.
 *
 * @internal
 */
final readonly class DocumentationEvidenceIntegrity
{
    private const string MANIFEST = 'docs/evidence-manifest.json';

    /** The only schema version of the manifest. */
    private const string SCHEMA_VERSION = '1.0';

    public function __construct(private DocumentationInventory $inventory = new DocumentationInventory()) {}

    public function verify(string $root, bool $required = false): EvidenceReport
    {
        $sources = [];
        foreach ($this->inventory->discover($root)->sources as $source) {
            $sources[$source->path] = $source;
        }
        $manifest = $sources[self::MANIFEST] ?? null;
        if (null === $manifest) {
            return new EvidenceReport(null, 0, $required ? ['Missing required evidence manifest: ' . self::MANIFEST] : []);
        }
        $issues = [];
        $checked = $this->check($this->artifacts($root, $manifest), $sources, $issues);
        if ($required && 0 === $checked) {
            $issues[] = 'No evidence artifacts checked.';
        }

        return new EvidenceReport($manifest->sha256, $checked, $issues);
    }

    /**
     * Check each artifact the manifest pins, in order, against the inventory, and count those compared.
     *
     * @param list<mixed> $artifacts
     * @param array<string, Source> $sources
     * @param list<string> $issues
     */
    private function check(array $artifacts, array $sources, array &$issues): int
    {
        $seen = [];
        $checked = 0;
        foreach (array_map($this->entry(...), $artifacts) as $index => $entry) {
            if (! $entry instanceof FileDigest) {
                $issues[] = 'Invalid evidence entry: ' . ($index + 1);

                continue;
            }
            $path = $entry->path;
            if (isset($seen[$path])) {
                $issues[] = 'Duplicate evidence entry: ' . $path;

                continue;
            }
            $seen[$path] = true;
            $source = $this->evidence($sources, $path);
            if (! $source instanceof Source) {
                $issues[] = 'Evidence source outside scope: ' . $path;

                continue;
            }
            ++$checked;
            if (! $entry->sha256->equals($source->sha256)) {
                $issues[] = 'Evidence digest mismatch: ' . $path;
            }
        }

        return $checked;
    }

    /**
     * The artifacts of the manifest, read from the bytes the inventory hashed.
     *
     * @return list<mixed>
     */
    private function artifacts(string $root, Source $source): array
    {
        $bytes = @file_get_contents($root . '/' . self::MANIFEST);
        if (false === $bytes || ! $source->matches($bytes)) {
            throw UnreadableDocumentationEvidenceException::manifestUnreadable();
        }
        $manifest = DocumentationJsonFields::of(json_decode($bytes, true, flags: JSON_THROW_ON_ERROR));
        $artifacts = $manifest?->list('artifacts');
        if (self::SCHEMA_VERSION !== $manifest?->value('schemaVersion') || null === $artifacts) {
            throw InvalidDocumentationEvidenceManifestException::schemaMismatch();
        }

        return $artifacts;
    }

    /** The file a manifest entry names and the digest it pins; null for an invalid entry. */
    private function entry(mixed $artifact): ?FileDigest
    {
        $fields = DocumentationJsonFields::of($artifact);
        $path = $fields?->string('path');
        $sha256 = Sha256::tryFrom($fields?->string('sha256') ?? '');

        return null === $path || ! $sha256 instanceof Sha256 ? null : new FileDigest($path, $sha256);
    }

    /**
     * The inventory source at the path when its role is evidence.
     *
     * @param array<string, Source> $sources
     */
    private function evidence(array $sources, string $path): ?Source
    {
        $source = $sources[$path] ?? null;

        return SourceRole::Evidence === $source?->role ? $source : null;
    }
}
