<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * The fields of a Sigstore signing certificate that identify a GitHub Actions build. Each is null when the
 * certificate does not carry it as text.
 *
 * @internal
 */
final readonly class SigningCertificate
{
    /**
     * @param string|null $signer The workflow file that signed, with its ref
     * @param string|null $signerRevision The revision of that workflow file
     * @param string|null $runner Who hosts the runner
     * @param string|null $run Address of the workflow run
     */
    public function __construct(
        public ?string $issuer,
        public ?string $repository,
        public ?string $revision,
        public ?string $ref,
        public ?string $signer,
        public ?string $signerRevision,
        public ?string $runner,
        public ?string $run,
    ) {}
}
