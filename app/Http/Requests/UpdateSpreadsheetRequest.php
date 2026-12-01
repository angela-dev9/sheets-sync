<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateSpreadsheetRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    /** @return array{name: string, is_active: bool} an unticked checkbox is not sent, so it means false */
    public function toAttributes(): array
    {
        return ['name' => $this->validated('name'), 'is_active' => $this->boolean('is_active')];
    }
}
