<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use RuntimeException;

/** Compare explicitly pinned evidence bytes to the source inventory. */
final readonly class DocumentationEvidenceIntegrity
{
    private const string MANIFEST = 'docs/evidence-manifest.json';

    public function __construct(private DocumentationInventory $inventory = new DocumentationInventory())
    {
    }

    /** @return array{schemaVersion: string, configured: bool, manifestSha256: ?string, checked: int, issues: list<string>} */
    public function verify(string $root, bool $required = false): array
    {
        $sources = [];
        foreach ($this->inventory->discover($root)['sources'] as $source) {
            $sources[$source['path']] = $source;
        }
        $manifest = $sources[self::MANIFEST] ?? null;
        $issues = [];
        $checked = 0;
        if (null === $manifest) {
            if ($required) {
                $issues[] = 'Missing required evidence manifest: ' . self::MANIFEST;
            }
        } else {
            $bytes = file_get_contents($root . '/' . self::MANIFEST);
            if (false === $bytes || hash('sha256', $bytes) !== $manifest['sha256']) {
                throw new RuntimeException('Cannot read stable evidence manifest.');
            }
            $data = json_decode($bytes, true, 512, JSON_THROW_ON_ERROR);
            if (! \is_array($data) || '1.0' !== ($data['schemaVersion'] ?? null) || ! \is_array($data['artifacts'] ?? null) || ! array_is_list($data['artifacts'])) {
                throw new RuntimeException('Expected evidence manifest schemaVersion 1.0 and an artifacts list.');
            }

            $seen = [];
            foreach ($data['artifacts'] as $index => $artifact) {
                if (! \is_array($artifact) || ! \is_string($artifact['path'] ?? null) || ! \is_string($artifact['sha256'] ?? null) || 1 !== preg_match('/^[0-9a-f]{64}$/D', $artifact['sha256'])) {
                    $issues[] = 'Invalid evidence entry: ' . ($index + 1);

                    continue;
                }
                $path = $artifact['path'];
                if (isset($seen[$path])) {
                    $issues[] = 'Duplicate evidence entry: ' . $path;

                    continue;
                }
                $seen[$path] = true;
                $source = $sources[$path] ?? null;
                if (null === $source || 'evidence' !== $source['role']) {
                    $issues[] = 'Evidence source outside scope: ' . $path;

                    continue;
                }
                ++$checked;
                if ($artifact['sha256'] !== $source['sha256']) {
                    $issues[] = 'Evidence digest mismatch: ' . $path;
                }
            }
            if ($required && 0 === $checked) {
                $issues[] = 'No evidence artifacts checked.';
            }
        }

        return ['schemaVersion' => '1.0', 'configured' => null !== $manifest, 'manifestSha256' => $manifest['sha256'] ?? null, 'checked' => $checked, 'issues' => $issues];
    }
}
