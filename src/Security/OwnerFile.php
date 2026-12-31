<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use Closure;
use InvalidArgumentException;
use KaririCode\Devkit\ValueObject\Sha256;

/**
 * Reads a document that the owner of a project gives to a command, as a file and the SHA-256 the file must have. Each
 * method reads one kind of document and gives null when the file cannot be read or is not admitted: a command says which
 * document it refused, and never what the document held.
 *
 * @internal
 */
final readonly class OwnerFile
{
    public function __construct(
        private string $path,
        private Sha256 $sha256,
    ) {}

    public function configuration(): ?SecurityConfiguration
    {
        return $this->admitted(TrustedPolicyLoader::configuration(...));
    }

    public function policy(): ?SecurityPolicy
    {
        return $this->admitted(TrustedPolicyLoader::policy(...));
    }

    public function authorization(): ?ActiveScanAuthorization
    {
        return $this->admitted(TrustedPolicyLoader::authorization(...));
    }

    /**
     * @template T of object
     *
     * @param Closure(string, Sha256): T $load
     *
     * @return T|null
     */
    private function admitted(Closure $load): ?object
    {
        $bytes = DocumentFile::read($this->path, TrustedPolicyLoader::MAX_BYTES);

        try {
            return null === $bytes ? null : $load($bytes, $this->sha256);
        } catch (InvalidArgumentException) {
            return null;
        }
    }
}
