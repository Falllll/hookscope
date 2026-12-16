<?php

declare(strict_types=1);

namespace App\Modules\Signatures;

enum SignatureStatus: string
{
    case Valid = 'valid';
    case Invalid = 'invalid';
    /** Stripe-style: the signature matches but the signed timestamp is outside the tolerance. */
    case TooOld = 'too_old';
    case MissingHeader = 'missing_header';
    case Malformed = 'malformed';
    case NotConfigured = 'not_configured';
}
