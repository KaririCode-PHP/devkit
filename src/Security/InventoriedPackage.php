<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * One locked package an SBOM lists.
 *
 * @internal
 */
final readonly class InventoriedPackage
{
    /**
     * @param list<DependencyScope> $scopes At least one, each once
     * @param list<string> $unresolved Requirements of the package that no locked package satisfies
     */
    public function __construct(
        public PackageVersion $identity,
        public array $scopes,
        public DeclaredLicenses $licenses,
        public array $unresolved,
    ) {}

    /** @return list<string> The provider that audits each lock that holds the package, in the order of the scopes */
    public function audits(): array
    {
        $held = array_filter(DependencyScope::cases(), fn(DependencyScope $scope): bool => \in_array($scope, $this->scopes, true));

        return array_values(array_unique(array_map(static fn(DependencyScope $scope): string => $scope->audit(), $held)));
    }
}
