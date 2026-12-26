<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Quality;

use InvalidArgumentException;
use Override;
use PhpParser\Node;
use PhpParser\Node\Stmt\Class_;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassNode;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Preserves the independently configured legacy class constraint.
 *
 * @implements Rule<InClassNode>
 *
 * @internal
 */
final readonly class LegacyClassComplexityRule implements Rule
{
    /** @param list<string> $dependencyTreeTypes */
    public function __construct(private int $ceiling, array $dependencyTreeTypes)
    {
        if ($ceiling < 0 || [] !== $dependencyTreeTypes) {
            throw new InvalidArgumentException('Invalid class budget or unsupported dependency-tree selectors; retain the existing independent control.');
        }
    }

    #[Override]
    public function getNodeType(): string
    {
        return InClassNode::class;
    }

    #[Override]
    public function processNode(Node $node, Scope $scope): array
    {
        $class = $node->getOriginalNode();
        if (! $class instanceof Class_) {
            return [];
        }

        $score = new LegacyClassComplexity()->score($class);
        if ($score <= $this->ceiling) {
            return [];
        }

        return [RuleErrorBuilder::message(\sprintf('Legacy class complexity is %d, limit %d.', $score, $this->ceiling))
            ->identifier('kariricode.classComplexity')->nonIgnorable()->build()];
    }
}
