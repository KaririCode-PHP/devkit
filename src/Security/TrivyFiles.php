<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * The files of a Trivy scan: the directory where Trivy keeps its vulnerability database between runs, and the
 * file in the private directory of this run that Trivy writes its report to. TrivyImageAdapter checks the cache.
 *
 * @internal
 */
final readonly class TrivyFiles
{
    public function __construct(public string $cache, public string $output) {}
}
