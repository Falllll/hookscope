<?php

declare(strict_types=1);

namespace App\Modules\Replay\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $captured_request_id
 * @property string $bin_id
 * @property string|null $user_id
 * @property string $target_url
 * @property ReplayStatus $status
 * @property string|null $resolved_ip
 * @property int|null $response_status
 * @property array<string, list<string>>|null $response_headers
 * @property string|resource|null $response_body_excerpt
 * @property bool $response_truncated
 * @property int|null $duration_ms
 * @property string|null $error
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class Replay extends Model
{
    use HasUuids;

    /** @var list<string> */
    protected $fillable = ['captured_request_id', 'bin_id', 'user_id', 'target_url', 'status'];

    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => 'queued',
        'response_truncated' => false,
    ];

    /** Postgres returns bytea as a stream, SQLite as a string. */
    public function bodyExcerpt(): string
    {
        $body = $this->response_body_excerpt;

        if (is_string($body)) {
            return $body;
        }

        if (is_resource($body)) {
            rewind($body);
            $contents = stream_get_contents($body);

            return $contents === false ? '' : $contents;
        }

        return '';
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ReplayStatus::class,
            'response_status' => 'integer',
            'response_headers' => 'array',
            'response_truncated' => 'boolean',
            'duration_ms' => 'integer',
        ];
    }
}
