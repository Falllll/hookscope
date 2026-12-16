<?php

declare(strict_types=1);

namespace App\Modules\Bins\Actions;

use App\Modules\Bins\Models\Bin;
use App\Modules\Identity\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final readonly class CreateSavedBin
{
    public function __construct(private Config $config) {}

    public function handle(User $user, ?string $name = null): Bin
    {
        return DB::transaction(function () use ($user, $name): Bin {
            $this->ensureRoomFor($user);

            $bin = Bin::query()->create([
                'user_id' => $user->id,
                'token' => Str::random(CreateAnonymousBin::TOKEN_LENGTH),
                'name' => $name,
                'expires_at' => CarbonImmutable::now()->addDays($this->config->integer('hookscope.saved_ttl_days')),
            ]);

            return $bin->refresh();
        });
    }

    /**
     * Max bins per user. Locks the user's row so two parallel creates cannot both pass the check.
     */
    public function ensureRoomFor(User $user): void
    {
        User::query()->whereKey($user->id)->lockForUpdate()->first();

        $max = $this->config->integer('hookscope.max_bins_per_user');

        if (Bin::query()->where('user_id', $user->id)->count() >= $max) {
            throw ValidationException::withMessages([
                'bins' => "You can keep at most {$max} bins. Delete one first.",
            ]);
        }
    }
}
