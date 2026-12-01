<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateSheetTabRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'header_row' => ['required', 'integer', 'min:1', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    /** @return array{header_row: int, is_active: bool} an unticked checkbox is not sent, so it means false */
    public function toAttributes(): array
    {
        return ['header_row' => (int) $this->validated('header_row'), 'is_active' => $this->boolean('is_active')];
    }
}
