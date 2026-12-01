<?php

namespace App\Models;

use App\Enums\ColumnType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ColumnMapping extends Model
{
    protected $fillable = ['table_mapping_id', 'source_column', 'target_column', 'data_type', 'date_format', 'is_key', 'position'];

    protected function casts(): array
    {
        return [
            'data_type' => ColumnType::class,
            'is_key' => 'boolean',
            'position' => 'integer',
        ];
    }

    public function mapping(): BelongsTo
    {
        return $this->belongsTo(TableMapping::class, 'table_mapping_id');
    }
}
