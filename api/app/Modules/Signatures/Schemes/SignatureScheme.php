<?php

declare(strict_types=1);

namespace App\Modules\Signatures\Schemes;

use App\Modules\Capture\Contracts\CapturedRequestData;
use App\Modules\Signatures\SignatureResult;

interface SignatureScheme
{
    /** Verify against the exact raw body bytes; compare only with hash_equals. */
    public function verify(CapturedRequestData $request, string $secret): SignatureResult;
}
