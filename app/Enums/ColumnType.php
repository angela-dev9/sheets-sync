<?php

namespace App\Enums;

/**
 * Data type of a mapped column. Decides both the database column type and how
 * sheet values are parsed (see ValueCaster).
 */
enum ColumnType: string
{
    case String = 'string';
    case Text = 'text';
    case Integer = 'integer';
    case Decimal = 'decimal';
    case Boolean = 'boolean';
    case Date = 'date';
    case DateTime = 'datetime';

    public function label(): string
    {
        return match ($this) {
            self::String => 'Text (up to 255 chars)',
            self::Text => 'Long text',
            self::Integer => 'Integer',
            self::Decimal => 'Decimal (18,4)',
            self::Boolean => 'Boolean',
            self::Date => 'Date',
            self::DateTime => 'Date & time',
        };
    }

    public function isDate(): bool
    {
        return $this === self::Date || $this === self::DateTime;
    }

    /** @return array<string, string> value => label, for select inputs */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $type) => [$type->value => $type->label()])->all();
    }
}
