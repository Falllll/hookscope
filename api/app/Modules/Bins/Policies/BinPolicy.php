<?php

declare(strict_types=1);

namespace App\Modules\Bins\Policies;

use App\Modules\Bins\Models\Bin;
use App\Modules\Identity\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Every denial answers 404, so bin ids cannot be probed.
 */
final class BinPolicy
{
    /**
     * Read the bin, its requests and its live channel: the owner, or (anonymous
     * bins only) whoever holds the viewer secret the browser got at creation.
     */
    public function view(?User $user, Bin $bin, ?string $viewerSecret = null): Response
    {
        if ($bin->isAnonymous() && $bin->viewerSecretMatches($viewerSecret)) {
            return Response::allow();
        }

        return $this->owns($user, $bin);
    }

    /**
     * Change response/signature settings, clear requests, export, verify: the owner, or
     * for anonymous bins the viewer-secret holder (the only person who can use that bin).
     */
    public function update(?User $user, Bin $bin, ?string $viewerSecret = null): Response
    {
        return $this->view($user, $bin, $viewerSecret);
    }

    /** Deleting is for saved bins only; anonymous bins simply expire. */
    public function delete(?User $user, Bin $bin): Response
    {
        return $this->owns($user, $bin);
    }

    /** Claim needs a signed-in user and the anonymous bin's viewer secret. */
    public function claim(?User $user, Bin $bin, ?string $viewerSecret = null): Response
    {
        if ($user !== null && $bin->isAnonymous() && $bin->viewerSecretMatches($viewerSecret)) {
            return Response::allow();
        }

        return Response::denyAsNotFound();
    }

    private function owns(?User $user, Bin $bin): Response
    {
        if ($user !== null && $bin->user_id !== null && $bin->user_id === $user->id) {
            return Response::allow();
        }

        return Response::denyAsNotFound();
    }
}
