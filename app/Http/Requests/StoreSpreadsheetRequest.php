<?php

namespace App\Http\Requests;

use App\Models\Spreadsheet;
use Illuminate\Foundation\Http\FormRequest;

class StoreSpreadsheetRequest extends FormRequest
{
    /** Accept the full browser URL as well as the bare spreadsheet id. */
    protected function prepareForValidation(): void
    {
        $this->merge(['google_id' => Spreadsheet::extractGoogleId((string) $this->input('google_id'))]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'google_id' => ['required', 'string', 'max:128', 'regex:/^[a-zA-Z0-9_-]+$/', 'unique:spreadsheets,google_id'],
            'name' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'google_id.unique' => 'This spreadsheet is already configured.',
            'google_id.regex' => 'Paste the spreadsheet URL or its ID.',
        ];
    }
}
