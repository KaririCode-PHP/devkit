<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use PhpToken;

/**
 * Resolve native declaration type atoms without loading classes or evaluating PHPDoc.
 *
 * @internal
 *
 * @phpstan-import-type Context from DocumentationNamespaceResolver
 * @phpstan-import-type Method from DocumentationDeclarationDetails
 * @phpstan-import-type Member from DocumentationMembers
 * @phpstan-type Atom array{raw: string, kind: string, target: ?string}
 * @phpstan-type TypeResolution array{expression: string, atoms: list<Atom>, complete: bool}
 * @phpstan-type Resolutions array{methods: list<array{returnType: ?TypeResolution, parameters: list<TypeResolution|null>}>, members: list<TypeResolution|null>}
 */
final readonly class DocumentationTypeResolver
{
    private const array BUILTINS = ['array', 'bool', 'callable', 'false', 'float', 'int', 'iterable', 'mixed', 'never', 'null', 'object', 'string', 'true', 'void'];

    /** @param Context $context */
    public function __construct(
        private DocumentationNamespaceResolver $names,
        private array $context,
        private string $owner,
        private string $kind,
        private ?string $parent,
    ) {}

    /**
     * @param list<Method> $methods
     * @param list<Member> $members
     * @return Resolutions
     */
    public function collect(array $methods, array $members): array
    {
        return [
            'methods' => array_map(fn(array $method): array => [
                'returnType' => $this->resolve($method['returnType']),
                'parameters' => array_map(fn(array $parameter): ?array => $this->resolve($parameter['type']), $method['parameterDetails']),
            ], $methods),
            'members' => array_map(fn(array $member): ?array => $this->resolve($member['type']), $members),
        ];
    }

    /** @return TypeResolution|null */
    public function resolve(?string $type): ?array
    {
        if (null === $type) {
            return null;
        }

        $expression = '';
        $atoms = [];
        $complete = true;
        foreach (PhpToken::tokenize('<?php ' . $type) as $token) {
            if ($token->is([T_OPEN_TAG, T_WHITESPACE, T_COMMENT, T_DOC_COMMENT])) {
                continue;
            }
            if (\in_array($token->text, ['?', '|', '&', '(', ')'], true)) {
                $expression .= $token->text;

                continue;
            }
            if (! $token->is([T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE, T_ARRAY, T_CALLABLE, T_STATIC])) {
                $expression .= $token->text;
                $complete = false;

                continue;
            }
            $atom = $this->atom($token->text);
            $atoms[] = $atom;
            $expression .= 'builtin' === $atom['kind'] ? (string) $atom['target'] : (null === $atom['target'] ? $atom['raw'] : '\\' . $atom['target']);
            $complete = $complete && null !== $atom['target'];
        }

        return ['expression' => $expression, 'atoms' => $atoms, 'complete' => $complete && [] !== $atoms];
    }

    /** @return Atom */
    private function atom(string $raw): array
    {
        $lower = strtolower($raw);
        if (\in_array($lower, self::BUILTINS, true)) {
            return ['raw' => $raw, 'kind' => 'builtin', 'target' => $lower];
        }
        if (\in_array($lower, ['self', 'parent', 'static'], true)) {
            $target = match (true) {
                'trait' === $this->kind => null,
                'self' === $lower => $this->owner,
                'parent' === $lower && 'class' === $this->kind => $this->parent,
                default => null,
            };

            return ['raw' => $raw, 'kind' => 'contextual', 'target' => $target];
        }

        return ['raw' => $raw, 'kind' => 'class-like', 'target' => $this->names->resolve($raw, $this->context)];
    }
}
