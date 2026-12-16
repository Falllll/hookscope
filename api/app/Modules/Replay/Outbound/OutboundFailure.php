<?php

declare(strict_types=1);

namespace App\Modules\Replay\Outbound;

use RuntimeException;

/** The target could not be reached or did not answer in time. */
final class OutboundFailure extends RuntimeException {}
