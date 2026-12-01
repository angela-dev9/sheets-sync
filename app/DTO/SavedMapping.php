<?php

namespace App\DTO;

use App\Models\TableMapping;

/**
 * Result of saving a mapping. keysChanged tells the UI to warn that rows synced
 * with the old key columns will no longer be matched.
 */
final readonly class SavedMapping
{
    public function __construct(
        public TableMapping $mapping,
        public bool $keysChanged = false,
    ) {}
}
