<?php

declare(strict_types=1);

namespace App\Modules\Bins\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class BroadcastAuthRequest extends FormRequest
{
    public const string CHANNEL_PATTERN = '/^private-bin\.([0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})$/';

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            // Pusher protocol socket ids look like "1234.5678".
            'socket_id' => ['required', 'string', 'regex:/^\d{1,20}\.\d{1,20}$/'],
            'channel_name' => ['required', 'string', 'max:64', 'regex:'.self::CHANNEL_PATTERN],
        ];
    }

    public function binId(): string
    {
        preg_match(self::CHANNEL_PATTERN, $this->string('channel_name')->toString(), $matches);

        return $matches[1] ?? '';
    }
}
