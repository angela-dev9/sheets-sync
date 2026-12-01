<?php

namespace App\Services\Sheets;

use App\Enums\ColumnType;
use Carbon\CarbonImmutable;

/**
 * Converts raw Google Sheets cell values into values suitable for a database column type.
 */
class ValueCaster
{
    /** Google Sheets / Excel serial date epoch. */
    private const SERIAL_EPOCH = '1899-12-30';

    public function cast(mixed $value, ColumnType $type, ?string $dateFormat = null): mixed
    {
        if (is_string($value)) {
            $value = trim($value);
        }

        if ($value === '' || $value === null) {
            return null;
        }

        return match ($type) {
            ColumnType::String => mb_substr($this->stringify($value), 0, 255),
            ColumnType::Text => $this->stringify($value),
            ColumnType::Integer => $this->integer($value),
            ColumnType::Decimal => $this->decimal($value),
            ColumnType::Boolean => $this->boolean($value),
            ColumnType::Date => $this->date($value, $dateFormat)?->format('Y-m-d'),
            ColumnType::DateTime => $this->date($value, $dateFormat)?->format('Y-m-d H:i:s'),
        };
    }

    private function stringify(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? 'TRUE' : 'FALSE';
        }

        if (is_float($value) && floor($value) === $value && abs($value) < 1e15) {
            return (string) (int) $value;
        }

        return (string) $value;
    }

    private function integer(mixed $value): ?int
    {
        $number = $this->decimal($value);

        return $number === null ? null : (int) round((float) $number);
    }

    private function decimal(mixed $value): ?string
    {
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        $s = preg_replace('/[^\d.,\-]/u', '', (string) $value); // drop currency symbols, spaces, %
        $negative = str_starts_with(trim((string) $value), '(') || str_contains($s, '-');
        $s = str_replace('-', '', $s);

        if ($s === '') {
            return null;
        }

        $lastDot = strrpos($s, '.');
        $lastComma = strrpos($s, ',');

        if ($lastDot !== false && $lastComma !== false) {
            // Both present: whichever comes last is the decimal separator.
            $decimalSep = $lastDot > $lastComma ? '.' : ',';
            $thousandSep = $decimalSep === '.' ? ',' : '.';
            $s = str_replace([$thousandSep, $decimalSep], ['', '.'], $s);
        } elseif ($lastComma !== false) {
            // Only commas: "1,234,567" -> thousands; "12,5" -> decimal.
            $s = preg_match('/^\d{1,3}(,\d{3})+$/', $s) ? str_replace(',', '', $s) : str_replace(',', '.', $s);
        } elseif (substr_count($s, '.') > 1) {
            $s = str_replace('.', '', $s); // "1.234.567"
        }

        if (! is_numeric($s)) {
            return null;
        }

        return ($negative ? '-' : '').$s;
    }

    private function boolean(mixed $value): ?bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_int($value) || is_float($value)) {
            return $value != 0;
        }

        $v = mb_strtolower((string) $value);

        return match (true) {
            in_array($v, ['true', 'yes', 'y', '1', 'x', 'on', '✓', '✔', 'да'], true) => true,
            in_array($v, ['false', 'no', 'n', '0', 'off', '-', 'нет'], true) => false,
            default => null,
        };
    }

    private function date(mixed $value, ?string $format): ?CarbonImmutable
    {
        if (is_int($value) || is_float($value)) {
            // Serial number (cell formatted as a number): days since 1899-12-30.
            $days = (int) floor($value);
            $seconds = (int) round(($value - $days) * 86400);

            return CarbonImmutable::parse(self::SERIAL_EPOCH, 'UTC')->addDays($days)->addSeconds($seconds);
        }

        $value = (string) $value;

        try {
            if ($format) {
                return CarbonImmutable::createFromFormat($format, $value) ?: null;
            }

            // dd.mm.yyyy is common in EU sheets and is not understood by strtotime as such.
            if (preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{4})(.*)$/', $value, $m)) {
                $value = "{$m[3]}-{$m[2]}-{$m[1]}{$m[4]}";
            }

            return CarbonImmutable::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }
}
