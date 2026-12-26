<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

enum PortalAdmissionResult: string
{
    case ReadyForPromotion = 'ready-for-promotion';
    case Rejected = 'rejected';
    case Incomplete = 'incomplete';
    case PublicationVerified = 'publication-verified';
}
