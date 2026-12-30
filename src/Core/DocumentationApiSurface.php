<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * Classify direct API candidates and measure PHPDoc presence.
 *
 * @internal
 *
 * @phpstan-import-type Symbol from DocumentationSymbols
 * @phpstan-type Item array{kind: string, name: string, line: int, status: string, documented: bool}
 * @phpstan-type Surface array{name: string, items: list<Item>, candidates: int, documented: int, undocumented: int}
 */
final class DocumentationApiSurface
{
    /**
     * @param list<Symbol> $symbols
     * @return list<Surface>
     */
    public function build(array $symbols): array
    {
        $surfaces = [];
        foreach ($symbols as $symbol) {
            $items = [$this->item(new DocumentationApiDeclaration($symbol['kind'], $symbol['name'], $symbol['line'], $symbol['phpDoc']), $symbol['internal'], true)];
            foreach ($symbol['methods'] as $method) {
                $declaration = new DocumentationApiDeclaration('method', $method['name'], $method['line'], $method['phpDoc']);
                $items[] = $this->item($declaration, $symbol['internal'] || $method['internal'], 'public' === $method['visibility']);
            }
            foreach ($symbol['members'] as $member) {
                $public = ! \in_array('private', $member['modifiers'], true) && ! \in_array('protected', $member['modifiers'], true);
                $declaration = new DocumentationApiDeclaration($member['kind'], $member['name'], $member['line'], $member['phpDoc']);
                $items[] = $this->item($declaration, $symbol['internal'] || $member['internal'], $public);
            }
            [$candidates, $documented] = $this->counts($items);
            $surfaces[] = [
                'name' => $symbol['name'],
                'items' => $items,
                'candidates' => $candidates,
                'documented' => $documented,
                'undocumented' => $candidates - $documented,
            ];
        }

        return $surfaces;
    }

    /**
     * @param list<Item> $items
     * @return array{int, int}
     */
    private function counts(array $items): array
    {
        $candidates = 0;
        $documented = 0;
        foreach ($items as $item) {
            if (! \in_array($item['status'], ['candidate', 'explicit-api'], true)) {
                continue;
            }
            ++$candidates;
            if ($item['documented']) {
                ++$documented;
            }
        }

        return [$candidates, $documented];
    }

    /** @return Item */
    private function item(DocumentationApiDeclaration $declaration, bool $internal, bool $public): array
    {
        $doc = $declaration->phpDoc;
        $status = match (true) {
            $internal => 'internal',
            ! $public => 'non-public',
            null !== $doc && 1 === preg_match('~(?:^|\s|\*)@api(?:\s|\*|$)~i', $doc) => 'explicit-api',
            default => 'candidate',
        };

        return ['kind' => $declaration->kind, 'name' => $declaration->name, 'line' => $declaration->line, 'status' => $status, 'documented' => null !== $doc];
    }
}
