<?php

namespace Tests\Unit;

use App\Enums\ColumnType;
use App\Services\Sheets\MappingProcessor;
use App\Services\Sheets\SchemaManager;
use App\Services\Sheets\ValueCaster;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ValueCasterTest extends TestCase
{
    public static function cases(): array
    {
        return [
            'empty string' => ['', 'string', null, null],
            'number as string column' => [1234.0, 'string', null, '1234'],
            'currency' => ['€1,234.50', 'decimal', null, '1234.50'],
            'eu decimal' => ['1.234,50', 'decimal', null, '1234.50'],
            'comma decimal' => ['12,5', 'decimal', null, '12.5'],
            'thousands only' => ['1,234,567', 'decimal', null, '1234567'],
            'negative accounting' => ['(15.00)', 'decimal', null, '-15.00'],
            'percent' => ['5%', 'decimal', null, '5'],
            'not a number' => ['n/a', 'decimal', null, null],
            'integer rounding' => ['7.6', 'integer', null, 8],
            'raw int' => [42, 'integer', null, 42],
            'bool yes' => ['Yes', 'boolean', null, true],
            'bool google' => [false, 'boolean', null, false],
            'iso date' => ['2026-11-05', 'date', null, '2026-11-05'],
            'us date' => ['11/05/2026', 'date', null, '2026-11-05'],
            'eu dotted date' => ['05.11.2026', 'date', null, '2026-11-05'],
            'explicit format' => ['05/11/2026', 'date', 'd/m/Y', '2026-11-05'],
            'serial date' => [46331, 'date', null, '2026-11-05'],
            'serial datetime' => [46331.5, 'datetime', null, '2026-11-05 12:00:00'],
            'garbage date' => ['someday', 'date', null, null],
        ];
    }

    #[DataProvider('cases')]
    public function test_cast(mixed $input, string $type, ?string $format, mixed $expected): void
    {
        $this->assertSame($expected, (new ValueCaster)->cast($input, ColumnType::from($type), $format));
    }

    public function test_header_normalization_and_column_name_suggestion(): void
    {
        $this->assertSame('product name', MappingProcessor::normalizeHeader("  Product\u{00A0}  NAME "));
        $this->assertSame('price', SchemaManager::suggestColumnName('Price ($)'));
        $this->assertSame('col_2026_total', SchemaManager::suggestColumnName('2026 total'));
        $this->assertSame('cena_eur', SchemaManager::suggestColumnName('Cena (€)'));
    }
}
