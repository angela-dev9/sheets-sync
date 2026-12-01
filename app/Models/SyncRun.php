<?php

namespace App\Models;

use App\Enums\SyncStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SyncRun extends Model
{
    use MassPrunable;

    protected $fillable = ['spreadsheet_id', 'triggered_by', 'status', 'rows_read', 'rows_written', 'details', 'message', 'started_at', 'finished_at'];

    protected function casts(): array
    {
        return [
            'status' => SyncStatus::class,
            'details' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /** Runs older than 90 days are removed by the weekly model:prune. */
    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subDays(90));
    }

    public function spreadsheet(): BelongsTo
    {
        return $this->belongsTo(Spreadsheet::class);
    }

    public function isFinished(): bool
    {
        return $this->status->isFinished();
    }

    public function duration(): ?string
    {
        if (! $this->started_at || ! $this->finished_at) {
            return null;
        }

        $seconds = $this->started_at->diffInMilliseconds($this->finished_at) / 1000;

        return $seconds < 60 ? number_format($seconds, 1).'s' : gmdate('i\m s\s', (int) $seconds);
    }
}
