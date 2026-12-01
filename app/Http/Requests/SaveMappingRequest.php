<?php

namespace App\Http\Requests;

use App\DTO\MappingData;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The mapping editor form. Checks the input shape here; naming rules are
 * checked by MappingService when the mapping is saved.
 */
class SaveMappingRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return MappingData::rules();
    }

    public function toData(): MappingData
    {
        return MappingData::fromArray([
            'target_table' => $this->input('target_table'),
            'sync_mode' => $this->input('sync_mode'),
            'prune_missing' => $this->boolean('prune_missing'),
            'skip_empty_rows' => $this->boolean('skip_empty_rows'),
            'is_active' => $this->boolean('is_active'),
            'columns' => array_values((array) $this->input('columns', [])),
        ]);
    }
}
