<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

use InvalidArgumentException;
use KaririCode\Devkit\Core\ProjectContext;
use KaririCode\Devkit\Core\Specification;

/**
 * Tells the complexity checks which lanes the project measures, as the JSON document that both of them read. A plan that
 * is refused offers no lane, and the document says why.
 *
 * @internal
 */
final class ComplexityLaneContext
{
    public static function document(ProjectContext $context): string
    {
        try {
            $plan = BenchmarkPlanReader::read($context->performance, $context->projectRoot, Specification::bundled()->performance);
            $fields = ComplexityLanesRecord::fields($plan, $context);
        } catch (InvalidArgumentException $exception) {
            $fields = ComplexityLanesRecord::refused($exception->getMessage());
        }

        return json_encode($fields, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }
}
