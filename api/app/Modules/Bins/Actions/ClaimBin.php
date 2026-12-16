<?php

declare(strict_types=1);

namespace App\Modules\Bins\Actions;

use App\Modules\Bins\Models\Bin;
use App\Modules\Identity\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Support\Facades\DB;

/**
 * Turn an anonymous bin into a saved one. The viewer secret stops working:
 * from now on the owner's session opens the bin.
 */
final readonly class ClaimBin
{
    public function __construct(
        private Config $config,
        private CreateSavedBin $createSavedBin,
    ) {}

    public function handle(User $user, Bin $bin): Bin
    {
        return DB::transaction(function () use ($user, $bin): Bin {
            $this->createSavedBin->ensureRoomFor($user);

            $bin->forceFill([
                'user_id' => $user->id,
                'viewer_secret_hash' => null,
                'expires_at' => CarbonImmutable::now()->addDays($this->config->integer('hookscope.saved_ttl_days')),
            ])->save();

            return $bin->refresh();
        });
    }
}
