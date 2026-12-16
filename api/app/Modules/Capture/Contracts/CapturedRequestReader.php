<?php

declare(strict_types=1);

namespace App\Modules\Capture\Contracts;

/**
 * The only way other modules read captured requests (Deptrac: CaptureContracts).
 */
interface CapturedRequestReader
{
    /** The request, only if it belongs to the given bin. */
    public function findInBin(string $binId, string $requestId): ?CapturedRequestData;
}
