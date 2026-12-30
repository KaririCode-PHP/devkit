<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use KaririCode\Devkit\Exception\InvalidSecurityFindingException;

/**
 * A CVSS 3 or 4 vector and, when the provider gives one, the base score computed from it. A score alone cannot
 * be checked, so there is none without its vector.
 *
 * @internal
 */
final readonly class CvssRating
{
    public const string VECTOR = '~\ACVSS:(?:3\.[01]|4\.0)(?:/[A-Z]{1,4}:[A-Z0-9]{1,4}){1,40}\z~';

    private const int MAX_TENTHS = 100;

    /** @param int|null $tenths Base score in tenths, from 0 to 100 */
    public function __construct(public string $vector, public ?int $tenths = null)
    {
        if (1 !== preg_match(self::VECTOR, $vector) || (null !== $tenths && ($tenths < 0 || $tenths > self::MAX_TENTHS))) {
            throw InvalidSecurityFindingException::invalidCvss();
        }
    }
}
