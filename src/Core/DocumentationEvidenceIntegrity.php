<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Exception\InvalidDocumentationEvidenceManifestException;
use KaririCode\Devkit\Exception\UnreadableDocumentationEvidenceException;

/**
 * Compare explicitly pinned evidence bytes to the source inventory.
 *
 * @internal
 *
 * @phpstan-type Source array{path: string, role: string, sha256: string}
 */
final readonly class DocumentationEvidenceIntegrity
{
    private const string MANIFEST = 'docs/evidence-manifest.json';

    public function __construct(private DocumentationInventory $inventory = new DocumentationInventory()) {}

    /** @return array{schemaVersion: string, configured: bool, manifestSha256: ?string, checked: int, issues: list<string>} */
    public function verify(string $root, bool $required = false): array
    {
        $sources = [];
        foreach ($this->inventory->discover($root)['sources'] as $source) {
            $sources[$source['path']] = $source;
        }
        $manifest = $sources[self::MANIFEST] ?? null;
        $result = match (true) {
            null !== $manifest => $this->check($root, $manifest['sha256'], $sources, $required),
            $required => ['checked' => 0, 'issues' => ['Missing required evidence manifest: ' . self::MANIFEST]],
            default => ['checked' => 0, 'issues' => []],
        };

        return ['schemaVersion' => '1.0', 'configured' => null !== $manifest, 'manifestSha256' => $manifest['sha256'] ?? null, 'checked' => $result['checked'], 'issues' => $result['issues']];
    }

    /**
     * Check each artifact the manifest pins, in order, against the inventory.
     *
     * @param array<string, Source> $sources
     * @return array{checked: int, issues: list<string>}
     */
    private function check(string $root, string $sha256, array $sources, bool $required): array
    {
        $issues = [];
        $seen = [];
        $checked = 0;
        foreach (array_map($this->entry(...), $this->artifacts($root, $sha256)) as $index => $entry) {
            if (null === $entry) {
                $issues[] = 'Invalid evidence entry: ' . ($index + 1);

                continue;
            }
            $path = $entry['path'];
            if (isset($seen[$path])) {
                $issues[] = 'Duplicate evidence entry: ' . $path;

                continue;
            }
            $seen[$path] = true;
            $source = $this->evidence($sources, $path);
            if (null === $source) {
                $issues[] = 'Evidence source outside scope: ' . $path;

                continue;
            }
            ++$checked;
            if ($entry['sha256'] !== $source['sha256']) {
                $issues[] = 'Evidence digest mismatch: ' . $path;
            }
        }
        if ($required && 0 === $checked) {
            $issues[] = 'No evidence artifacts checked.';
        }

        return ['checked' => $checked, 'issues' => $issues];
    }

    /**
     * The artifacts of the manifest, read from the bytes the inventory hashed.
     *
     * @return list<mixed>
     */
    private function artifacts(string $root, string $sha256): array
    {
        $bytes = file_get_contents($root . '/' . self::MANIFEST);
        if (false === $bytes || hash('sha256', $bytes) !== $sha256) {
            throw UnreadableDocumentationEvidenceException::manifestUnreadable();
        }
        $manifest = DocumentationJsonFields::of(json_decode($bytes, true, 512, JSON_THROW_ON_ERROR));
        $artifacts = $manifest?->list('artifacts');
        if ('1.0' !== $manifest?->value('schemaVersion') || null === $artifacts) {
            throw InvalidDocumentationEvidenceManifestException::schemaMismatch();
        }

        return $artifacts;
    }

    /**
     * The path and the lowercase hexadecimal SHA-256 digest of a manifest entry; null for
     * an invalid entry.
     *
     * @return array{path: string, sha256: string}|null
     */
    private function entry(mixed $artifact): ?array
    {
        $fields = DocumentationJsonFields::of($artifact);
        $path = $fields?->string('path');
        $sha256 = $fields?->string('sha256');
        if (null === $path || null === $sha256 || 1 !== preg_match('/^[0-9a-f]{64}$/D', $sha256)) {
            return null;
        }

        return ['path' => $path, 'sha256' => $sha256];
    }

    /**
     * The inventory source at the path when its role is evidence.
     *
     * @param array<string, Source> $sources
     * @return Source|null
     */
    private function evidence(array $sources, string $path): ?array
    {
        $source = $sources[$path] ?? null;

        return null !== $source && 'evidence' === $source['role'] ? $source : null;
    }
}
