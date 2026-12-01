<?php

namespace App\DTO;

/**
 * What a row writer did with the records of one mapping.
 */
final readonly class WriteResult
{
    /**
     * @param  list<string>  $warnings
     */
    public function __construct(
        public int $written = 0,
        public int $deleted = 0,
        public int $skipped = 0,
        public array $warnings = [],
    ) {}
}
