<?php

namespace App\Models;

use App\Enums\SyncStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class Spreadsheet extends Model
{
    protected $fillable = ['name', 'google_id', 'is_active', 'last_synced_at', 'last_sync_status'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'last_synced_at' => 'datetime',
            'last_sync_status' => SyncStatus::class,
        ];
    }

    public function tabs(): HasMany
    {
        return $this->hasMany(SheetTab::class)->orderBy('name');
    }

    public function mappings(): HasManyThrough
    {
        return $this->hasManyThrough(TableMapping::class, SheetTab::class);
    }

    public function runs(): HasMany
    {
        return $this->hasMany(SyncRun::class)->latest('id');
    }

    public function url(): string
    {
        return 'https://docs.google.com/spreadsheets/d/'.$this->google_id.'/edit';
    }

    /**
     * Accepts either a bare spreadsheet id or any docs.google.com URL and returns the id.
     */
    public static function extractGoogleId(string $value): string
    {
        $value = trim($value);

        if (preg_match('~/spreadsheets/d/([a-zA-Z0-9_-]+)~', $value, $m)) {
            return $m[1];
        }

        return $value;
    }
}
