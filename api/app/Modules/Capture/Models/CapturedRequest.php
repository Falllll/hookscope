<?php

declare(strict_types=1);

namespace App\Modules\Capture\Models;

use App\Modules\Bins\Models\Bin;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $bin_id
 * @property int $sequence
 * @property string $method
 * @property string $path
 * @property array<string, mixed> $query
 * @property array<string, list<string|null>> $headers
 * @property string|null $content_type
 * @property string|resource|null $body
 * @property int $body_size
 * @property string|null $ip
 * @property Carbon $received_at
 */
final class CapturedRequest extends Model
{
    use HasUuids;

    public $timestamps = false;

    /** Keep microseconds so arrival order and timing are visible in the viewer. */
    protected $dateFormat = 'Y-m-d H:i:s.u';

    /** @var list<string> */
    protected $fillable = [
        'bin_id',
        'sequence',
        'method',
        'path',
        'query',
        'headers',
        'content_type',
        'body',
        'body_size',
        'ip',
        'received_at',
    ];

    /**
     * @return BelongsTo<Bin, $this>
     */
    public function bin(): BelongsTo
    {
        return $this->belongsTo(Bin::class);
    }

    /**
     * The exact bytes received. Postgres returns bytea as a stream, SQLite as a string.
     */
    public function rawBody(): string
    {
        $body = $this->body;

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
            'sequence' => 'integer',
            'query' => 'array',
            'headers' => 'array',
            'body_size' => 'integer',
            'received_at' => 'datetime',
        ];
    }
}
