<?php

declare(strict_types=1);

namespace App\Modules\Bins\Actions;

use App\Modules\Bins\Models\Bin;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Support\Str;

final readonly class CreateAnonymousBin
{
    public const int TOKEN_LENGTH = 22;

    public const int VIEWER_SECRET_LENGTH = 40;

    public function __construct(private Config $config) {}

    /**
     * @return array{bin: Bin, viewerSecret: string}
     */
    public function handle(): array
    {
        $viewerSecret = Str::random(self::VIEWER_SECRET_LENGTH);

        $bin = Bin::query()->create([
            'token' => Str::random(self::TOKEN_LENGTH),
            'viewer_secret_hash' => Bin::hashViewerSecret($viewerSecret),
            'expires_at' => CarbonImmutable::now()->addHours($this->config->integer('hookscope.anonymous_ttl_hours')),
        ]);

        return ['bin' => $bin->refresh(), 'viewerSecret' => $viewerSecret];
    }
}
