<?php

declare(strict_types=1);

namespace App\Modules\Bins\Enums;

/** Which signature check a bin runs on its captured requests. */
enum SignatureScheme: string
{
    case HmacSha256 = 'hmac_sha256';
    case Github = 'github';
    case Stripe = 'stripe';
}
