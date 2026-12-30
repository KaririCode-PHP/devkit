<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Quality;

use InvalidArgumentException;
use Override;
use PhpParser\Node;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Function_;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Applies the admitted 1.3.0 reference to the actual PHPStan analysis scope.
 *
 * @implements Rule<FunctionLike>
 *
 * @internal
 */
final readonly class MethodComplexityRule implements Rule
{
    private LegacyCognitiveTransport $transport;

    public function __construct(private int $ceiling)
    {
        if ($ceiling < 1 || $ceiling > CognitiveComplexity::LIMIT) {
            throw new InvalidArgumentException(\sprintf('Cognitive complexity ceiling must be between 1 and %d.', CognitiveComplexity::LIMIT));
        }
        $this->transport = LegacyCognitiveTransport::load(\dirname(__DIR__, 2), __DIR__ . '/legacy-manifest.json', __DIR__ . '/legacy-lanes.json');
    }

    #[Override]
    public function getNodeType(): string
    {
        return FunctionLike::class;
    }

    #[Override]
    public function processNode(Node $node, Scope $scope): array
    {
        if (! $node instanceof ClassMethod && ! $node instanceof Function_) {
            return [];
        }

        $score = new CognitiveComplexity()->score($node);
        if ($score <= $this->ceiling) {
            return [];
        }

        $class = $scope->getClassReflection();
        if ($node instanceof ClassMethod && $class instanceof ClassReflection) {
            $identity = $class->getName() . '::' . $node->name->toString();
            if ($this->transport->accepts($scope->getFile(), $identity, $score)) {
                fwrite(STDERR, \sprintf("E-100: %s cognitive %d (transported historical exception)\n", $identity, $score));

                return [];
            }
        }

        return [RuleErrorBuilder::message(\sprintf('Reference cognitive complexity for %s is %d, limit %d.', $node->name->toString(), $score, $this->ceiling))
            ->identifier('kariricode.cognitiveComplexity')->nonIgnorable()->build()];
    }
}
