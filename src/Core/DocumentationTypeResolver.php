<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Documentation\Member;
use KaririCode\Devkit\Documentation\Method;
use KaririCode\Devkit\Documentation\MethodTypes;
use KaririCode\Devkit\Documentation\NamespaceContext;
use KaririCode\Devkit\Documentation\Parameter;
use KaririCode\Devkit\Documentation\SymbolKind;
use KaririCode\Devkit\Documentation\TypeAtom;
use KaririCode\Devkit\Documentation\TypeAtomKind;
use KaririCode\Devkit\Documentation\TypeResolution;
use KaririCode\Devkit\Documentation\TypeResolutions;
use PhpToken;

/**
 * Resolve native declaration type atoms without loading classes or evaluating PHPDoc.
 *
 * @internal
 */
final readonly class DocumentationTypeResolver
{
    private const array BUILTINS = ['array', 'bool', 'callable', 'false', 'float', 'int', 'iterable', 'mixed', 'never', 'null', 'object', 'string', 'true', 'void'];

    public function __construct(
        private DocumentationNamespaceResolver $names,
        private NamespaceContext $context,
        private string $owner,
        private SymbolKind $kind,
        private ?string $parent,
    ) {}

    /**
     * @param list<Method> $methods
     * @param list<Member> $members
     */
    public function collect(array $methods, array $members): TypeResolutions
    {
        return new TypeResolutions(
            methods: array_map(fn(Method $method): MethodTypes => new MethodTypes(
                return: $this->resolve($method->returnType),
                parameters: array_map(fn(Parameter $parameter): ?TypeResolution => $this->resolve($parameter->type), $method->parameters),
            ), $methods),
            members: array_map(fn(Member $member): ?TypeResolution => $this->resolve($member->type), $members),
        );
    }

    public function resolve(?string $type): ?TypeResolution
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
            $expression .= $atom->expression();
            $complete = $complete && null !== $atom->target;
        }

        return new TypeResolution($expression, $atoms, $complete && [] !== $atoms);
    }

    /** In a trait, `self` and `parent` belong to the type that uses it; `static` is known only at run time. */
    private function atom(string $raw): TypeAtom
    {
        $lower = strtolower($raw);
        if (\in_array($lower, self::BUILTINS, true)) {
            return new TypeAtom($raw, TypeAtomKind::Builtin, $lower);
        }

        return match ($lower) {
            'self' => new TypeAtom($raw, TypeAtomKind::Contextual, SymbolKind::Trait === $this->kind ? null : $this->owner),
            'parent' => new TypeAtom($raw, TypeAtomKind::Contextual, SymbolKind::Class_ === $this->kind ? $this->parent : null),
            'static' => new TypeAtom($raw, TypeAtomKind::Contextual, null),
            default => new TypeAtom($raw, TypeAtomKind::ClassLike, $this->names->resolve($raw, $this->context)),
        };
    }
}
