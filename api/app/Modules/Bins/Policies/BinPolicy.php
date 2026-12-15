<?php

declare(strict_types=1);

namespace App\Modules\Bins\Policies;

use App\Modules\Bins\Models\Bin;
use App\Modules\Identity\Models\User;
use Illuminate\Auth\Access\Response;

final class BinPolicy
{
    /**
     * Anonymous bins are opened with the viewer secret the browser got at creation.
     * A failed check answers 404 so bin ids cannot be probed.
     */
    public function view(?User $user, Bin $bin, ?string $viewerSecret = null): Response
    {
        if ($bin->isAnonymous() && $bin->viewerSecretMatches($viewerSecret)) {
            return Response::allow();
        }

        if ($user !== null && $bin->user_id === $user->id) {
            return Response::allow();
        }

        return Response::denyAsNotFound();
    }
}
