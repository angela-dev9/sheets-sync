<?php

namespace App\Services\Sheets\Writers;

use App\Enums\SyncMode;
use Illuminate\Contracts\Container\Container;

/**
 * Picks the writer for a mapping's sync mode.
 */
final class RowWriterFactory
{
    public function __construct(private readonly Container $container) {}

    public function for(SyncMode $mode): RowWriter
    {
        return $this->container->make(match ($mode) {
            SyncMode::Upsert => UpsertWriter::class,
            SyncMode::Replace => ReplaceWriter::class,
            SyncMode::Append => AppendWriter::class,
        });
    }
}
