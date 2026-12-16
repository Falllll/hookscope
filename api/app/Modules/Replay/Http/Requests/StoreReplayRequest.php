<?php

declare(strict_types=1);

namespace App\Modules\Replay\Http\Requests;

use App\Modules\Bins\Models\Bin;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class StoreReplayRequest extends FormRequest
{
    /** Authorise before validating, so someone else's bin answers 404 rather than 422. */
    public function authorize(): bool
    {
        $bin = $this->route('bin');

        if ($bin instanceof Bin) {
            Gate::authorize('update', [$bin, $this->header('X-Viewer-Secret')]);
        }

        return true;
    }

    /**
     * Only the URL shape is checked here; the SSRF guard (resolve, ranges, pinning) runs in the job.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'targetUrl' => ['required', 'string', 'max:2048', 'url:http,https'],
        ];
    }
}
