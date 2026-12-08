<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

enum ExecutableAdmission: string
{
    case Verified = 'verified';
    case InvalidPin = 'invalid_pin';
    case Missing = 'missing';
    case UnsafePath = 'unsafe_path';
    case UnsafeMode = 'unsafe_mode';
    case Unreadable = 'unreadable';
    case DigestMismatch = 'digest_mismatch';
    case Changed = 'changed';
}
