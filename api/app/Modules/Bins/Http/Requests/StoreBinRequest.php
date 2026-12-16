<?php

declare(strict_types=1);

namespace App\Modules\Bins\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class StoreBinRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['nullable', 'string', 'max:80'],
        ];
    }

    public function binName(): ?string
    {
        $name = trim($this->string('name')->toString());

        return $name === '' ? null : $name;
    }
}
