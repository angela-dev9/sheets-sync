<?php

namespace App\Models;

use App\Enums\SyncMode;
use App\Services\Sheets\SchemaManager;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class TableMapping extends Model
{
    protected $fillable = ['sheet_tab_id', 'target_table', 'sync_mode', 'prune_missing', 'skip_empty_rows', 'is_active'];

    protected function casts(): array
    {
        return [
            'sync_mode' => SyncMode::class,
            'prune_missing' => 'boolean',
            'skip_empty_rows' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function tab(): BelongsTo
    {
        return $this->belongsTo(SheetTab::class, 'sheet_tab_id');
    }

    public function columns(): HasMany
    {
        return $this->hasMany(ColumnMapping::class)->orderBy('position')->orderBy('id');
    }

    /** @return Collection<int, ColumnMapping> */
    public function keyColumns(): Collection
    {
        return $this->columns->where('is_key', true)->values();
    }

    /** Delete every row this mapping wrote to its target table. */
    public function purgeRows(): int
    {
        $table = app(SchemaManager::class)->physicalTable($this->target_table);

        return Schema::hasTable($table)
            ? DB::table($table)->where('_mapping_id', $this->id)->delete()
            : 0;
    }

    /** Human-readable "date=>date, product_name=>name" summary used in the UI. */
    public function summary(): string
    {
        return $this->columns
            ->map(fn (ColumnMapping $c) => $c->source_column.' => '.$c->target_column)
            ->implode(', ');
    }
}
