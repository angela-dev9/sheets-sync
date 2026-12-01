<?php

namespace App\Enums;

/**
 * Status of a sync run (and of a single mapping inside a run).
 */
enum SyncStatus: string
{
    case Queued = 'queued';
    case Running = 'running';
    case Success = 'success';
    case Partial = 'partial';
    case Failed = 'failed';

    public function isFinished(): bool
    {
        return in_array($this, [self::Success, self::Partial, self::Failed], true);
    }

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
