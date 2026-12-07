<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use RuntimeException;

/**
 * Verify explicit documentation links against inventoried source identities.
 *
 * @phpstan-type Endpoint array{kind: string, id: string, path: string, line: ?int, sha256: string, role: string}
 * @phpstan-type Link array{relation: string, from: Endpoint, to: Endpoint}
 */
final readonly class DocumentationTraceability
{
    private const string MANIFEST = 'docs/traceability.json';

    private const array RELATIONS = ['implements', 'specifies', 'decides', 'verifies', 'documents', 'supports'];

    public function __construct(
        private DocumentationInventory $inventory = new DocumentationInventory(),
        private DocumentationSymbols $symbols = new DocumentationSymbols(),
    ) {
    }

    /** @return array{schemaVersion: string, configured: bool, manifestSha256: ?string, sources: list<Endpoint>, contracts: list<Endpoint>, links: list<Link>, issues: list<string>} */
    public function build(string $root, bool $required = false): array
    {
        $files = [];
        $sources = [];
        $contracts = [];
        $symbols = [];
        foreach ($this->inventory->discover($root)['sources'] as $source) {
            $endpoint = [
                'kind' => 'file',
                'id' => $source['path'],
                'path' => $source['path'],
                'line' => null,
                'sha256' => $source['sha256'],
                'role' => $source['role'],
            ];
            $files[$source['path']] = $endpoint;
            if (\in_array($source['role'], ['specification', 'decision', 'evidence', 'test'], true)) {
                $sources[] = $endpoint;
            }
        }
        foreach ($this->symbols->extract($root)['symbols'] as $symbol) {
            $endpoint = [
                'kind' => 'symbol',
                'id' => $symbol['name'],
                'path' => $symbol['path'],
                'line' => $symbol['line'],
                'sha256' => $symbol['sha256'],
                'role' => $symbol['kind'],
            ];
            $symbols[strtolower($symbol['name'])][] = $endpoint;
            if ('interface' === $symbol['kind']) {
                $contracts[] = $endpoint;
            }
        }

        $manifest = $files[self::MANIFEST] ?? null;
        $issues = [];
        $links = [];
        if (null === $manifest) {
            if ($required) {
                $issues[] = 'Missing required traceability manifest: ' . self::MANIFEST;
            }
        } else {
            $bytes = file_get_contents($root . '/' . self::MANIFEST);
            if (false === $bytes || hash('sha256', $bytes) !== $manifest['sha256']) {
                throw new RuntimeException('Cannot read stable traceability manifest.');
            }
            $data = json_decode($bytes, true, 512, JSON_THROW_ON_ERROR);
            if (! \is_array($data) || '1.0' !== ($data['schemaVersion'] ?? null) || ! \is_array($data['links'] ?? null) || ! array_is_list($data['links'])) {
                throw new RuntimeException('Invalid traceability manifest: expected schemaVersion 1.0 and a links list.');
            }
            $seen = [];
            foreach ($data['links'] as $index => $record) {
                $number = $index + 1;
                if (! \is_array($record) || ! \is_string($record['relation'] ?? null) || ! \in_array($record['relation'], self::RELATIONS, true)) {
                    $issues[] = 'Link ' . $number . ': invalid relation.';

                    continue;
                }
                $from = $this->resolve($record['from'] ?? null, $files, $symbols);
                $to = $this->resolve($record['to'] ?? null, $files, $symbols);
                if (null === $from || null === $to) {
                    $issues[] = 'Link ' . $number . ': unresolved or ambiguous endpoint.';

                    continue;
                }
                if ($from === $to) {
                    $issues[] = 'Link ' . $number . ': identical endpoints.';

                    continue;
                }
                $key = $from['kind'] . ':' . $from['id'] . "\0" . $record['relation'] . "\0" . $to['kind'] . ':' . $to['id'];
                if (isset($seen[$key])) {
                    $issues[] = 'Link ' . $number . ': duplicate link.';

                    continue;
                }
                $seen[$key] = true;
                $links[] = ['relation' => $record['relation'], 'from' => $from, 'to' => $to];
            }
        }

        return [
            'schemaVersion' => '1.0',
            'configured' => null !== $manifest,
            'manifestSha256' => $manifest['sha256'] ?? null,
            'sources' => $sources,
            'contracts' => $contracts,
            'links' => $links,
            'issues' => $issues,
        ];
    }

    /**
     * @param array<string, Endpoint> $files
     * @param array<string, list<Endpoint>> $symbols
     * @return Endpoint|null
     */
    private function resolve(mixed $reference, array $files, array $symbols): ?array
    {
        if (! \is_array($reference) || ! \is_string($reference['id'] ?? null)) {
            return null;
        }
        $id = $reference['id'];
        if ('file' === ($reference['kind'] ?? null)) {
            return $files[$id] ?? null;
        }
        if ('symbol' !== ($reference['kind'] ?? null)) {
            return null;
        }
        $matches = $symbols[strtolower(ltrim($id, '\\'))] ?? [];

        return 1 === \count($matches) ? $matches[0] : null;
    }
}
