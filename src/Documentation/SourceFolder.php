<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * A folder of a project that the documentation reads: which of its files are sources, and what each of them is.
 *
 * @internal
 */
enum SourceFolder: string
{
    case Documents = 'docs';
    case Implementation = 'src';
    case Tests = 'tests';
    case Examples = 'examples';

    /** The only folder whose images are sources. */
    private const string ASSETS = 'docs/assets/';

    /** What the files of a folder inside docs/ are, by its name in lower case; the files of any other one are documents. */
    private const array DOCUMENT_ROLES = [
        'adr' => SourceRole::Decision,
        'spec' => SourceRole::Specification,
        'quality' => SourceRole::Evidence,
    ];

    /** The folder that a path of the project starts with, or null when it starts with none of them. */
    public static function ofPath(string $path): ?self
    {
        $segments = explode('/', $path, 2);

        return \count($segments) < 2 ? null : self::tryFrom($segments[0]);
    }

    /** Whether a file of the folder is a source, which its extension decides. */
    public function accepts(string $path): bool
    {
        return RasterFormat::ofPath($path) instanceof RasterFormat
            ? str_starts_with($path, self::ASSETS)
            : \in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), $this->extensions(), true);
    }

    /** What a source of the folder is to the documentation. */
    public function role(string $path): SourceRole
    {
        return match ($this) {
            self::Documents => self::documentRole($path),
            self::Implementation => SourceRole::Implementation,
            self::Tests => SourceRole::Test,
            self::Examples => SourceRole::Example,
        };
    }

    private static function documentRole(string $path): SourceRole
    {
        if (RasterFormat::ofPath($path) instanceof RasterFormat) {
            return SourceRole::Asset;
        }

        return self::DOCUMENT_ROLES[strtolower(explode('/', $path)[1] ?? '')] ?? SourceRole::Document;
    }

    /** @return list<string> The extensions of its sources that are no image, in lower case */
    private function extensions(): array
    {
        return match ($this) {
            self::Documents => ['md', 'adoc', 'rst', 'json', 'yaml', 'yml', 'php', 'csv', 'tsv', 'sh'],
            self::Implementation, self::Tests => ['php'],
            self::Examples => ['php', 'md', 'json', 'yaml', 'yml'],
        };
    }
}
