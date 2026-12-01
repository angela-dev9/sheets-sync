<?php

namespace App\DTO;

/**
 * Counts reported after importing a JSON configuration file.
 */
final readonly class ImportResult
{
    public function __construct(
        public int $spreadsheets = 0,
        public int $tabs = 0,
        public int $mappings = 0,
        public int $removed = 0,
    ) {}
}
