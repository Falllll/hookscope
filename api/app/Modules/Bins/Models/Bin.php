<?php

declare(strict_types=1);

namespace App\Modules\Bins\Models;

use App\Modules\Bins\Enums\SignatureScheme;
use App\Modules\Identity\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string|null $user_id
 * @property string $token
 * @property string|null $viewer_secret_hash
 * @property string|null $name
 * @property int $response_status
 * @property array<string, string> $response_headers
 * @property string $response_body
 * @property SignatureScheme|null $signature_scheme
 * @property string|null $signature_secret_encrypted
 * @property int $request_count
 * @property Carbon|null $last_request_at
 * @property Carbon $expires_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Hidden(['viewer_secret_hash', 'signature_secret_encrypted'])]
final class Bin extends Model
{
    use HasUuids;

    public const string DEFAULT_RESPONSE_BODY = '{"ok":true}';

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'token',
        'viewer_secret_hash',
        'name',
        'response_status',
        'response_headers',
        'response_body',
        'signature_scheme',
        'signature_secret_encrypted',
        'expires_at',
    ];

    /** @var array<string, mixed> */
    protected $attributes = [
        'response_status' => 200,
        'response_headers' => '{"Content-Type":"application/json"}',
        'response_body' => self::DEFAULT_RESPONSE_BODY,
        'request_count' => 0,
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isAnonymous(): bool
    {
        return $this->user_id === null;
    }

    public function isExpired(?CarbonImmutable $now = null): bool
    {
        return $this->expires_at->lessThanOrEqualTo($now ?? CarbonImmutable::now());
    }

    public function viewerSecretMatches(?string $secret): bool
    {
        if ($secret === null || $secret === '' || $this->viewer_secret_hash === null) {
            return false;
        }

        return hash_equals($this->viewer_secret_hash, self::hashViewerSecret($secret));
    }

    public function hasSignatureSecret(): bool
    {
        return $this->signature_secret_encrypted !== null && $this->signature_secret_encrypted !== '';
    }

    public static function hashViewerSecret(string $secret): string
    {
        return hash('sha256', $secret);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'response_status' => 'integer',
            'response_headers' => 'array',
            'request_count' => 'integer',
            'last_request_at' => 'datetime',
            'expires_at' => 'datetime',
            'signature_scheme' => SignatureScheme::class,
            'signature_secret_encrypted' => 'encrypted',
        ];
    }
}
