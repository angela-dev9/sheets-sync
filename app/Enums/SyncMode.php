<?php

namespace App\Enums;

/**
 * How a table mapping writes its rows on every sync.
 */
enum SyncMode: string
{
    /** Update rows by their key columns, insert new ones. */
    case Upsert = 'upsert';

    /** Delete the rows this mapping wrote before, then insert the current sheet content. */
    case Replace = 'replace';

    /** Insert every row on every run (keeps a daily history). */
    case Append = 'append';

    public function label(): string
    {
        return match ($this) {
            self::Upsert => 'Upsert (update by key columns, insert new)',
            self::Replace => 'Replace (delete this mapping\'s rows, insert fresh copy)',
            self::Append => 'Append (insert every row on every run, keeps history)',
        };
    }

    /** @return array<string, string> value => label, for select inputs */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $mode) => [$mode->value => $mode->label()])->all();
    }
}
