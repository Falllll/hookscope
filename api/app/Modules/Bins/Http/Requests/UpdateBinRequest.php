<?php

declare(strict_types=1);

namespace App\Modules\Bins\Http\Requests;

use App\Modules\Bins\Enums\SignatureScheme;
use App\Modules\Bins\Models\Bin;
use App\Modules\Bins\Support\ResponseHeaders;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Every field is optional; only the ones sent are changed.
 * The signature secret is write-only: it is stored encrypted and never returned.
 */
final class UpdateBinRequest extends FormRequest
{
    /**
     * Authorise before validating, so someone else's bin answers 404 rather than 422.
     */
    public function authorize(): bool
    {
        $bin = $this->route('bin');

        if ($bin instanceof Bin) {
            Gate::authorize('update', [$bin, $this->header('X-Viewer-Secret')]);
        }

        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $maxBody = config()->integer('hookscope.max_response_body_bytes');

        return [
            'name' => ['sometimes', 'nullable', 'string', 'max:80'],
            'responseStatus' => ['sometimes', 'integer', 'between:100,599'],
            'responseHeaders' => ['sometimes', 'array', 'max:'.ResponseHeaders::MAX_HEADERS, $this->headersRule()],
            'responseHeaders.*' => ['string'],
            'responseBody' => ['sometimes', 'string', function (string $attribute, mixed $value, Closure $fail) use ($maxBody): void {
                if (is_string($value) && strlen($value) > $maxBody) {
                    $fail("The response body may not be larger than {$maxBody} bytes.");
                }
            }],
            'signatureScheme' => ['sometimes', 'nullable', Rule::enum(SignatureScheme::class)],
            'signatureSecret' => ['sometimes', 'nullable', 'string', 'max:512'],
        ];
    }

    private function headersRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_array($value)) {
                return;
            }

            foreach ($value as $name => $headerValue) {
                $name = (string) $name;

                if (preg_match(ResponseHeaders::NAME_PATTERN, $name) !== 1) {
                    $fail("Header name \"{$name}\" is not a valid HTTP token.");
                } elseif (ResponseHeaders::isForbidden($name)) {
                    $fail("Header \"{$name}\" cannot be set on a capture response.");
                } elseif (! is_string($headerValue) || ! ResponseHeaders::validValue($headerValue)) {
                    $fail("Header \"{$name}\" has an invalid value (no line breaks, at most ".ResponseHeaders::MAX_VALUE_LENGTH.' characters).');
                }
            }
        };
    }

    /**
     * Validated changes as model attributes.
     *
     * @return array<string, mixed>
     */
    public function changes(): array
    {
        /** @var array<string, mixed> $data */
        $data = $this->validated();
        $map = [
            'name' => 'name',
            'responseStatus' => 'response_status',
            'responseHeaders' => 'response_headers',
            'responseBody' => 'response_body',
            'signatureScheme' => 'signature_scheme',
            'signatureSecret' => 'signature_secret_encrypted',
        ];

        $changes = [];
        foreach ($map as $input => $column) {
            if (array_key_exists($input, $data)) {
                $changes[$column] = $data[$input];
            }
        }

        if (array_key_exists('name', $changes) && is_string($changes['name'])) {
            $changes['name'] = trim($changes['name']) === '' ? null : trim($changes['name']);
        }

        return $changes;
    }
}
