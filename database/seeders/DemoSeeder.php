<?php

namespace Database\Seeders;

use App\Services\Sheets\Config\ConfigImporter;
use Illuminate\Database\Seeder;

/**
 * Loads sheets-config.example.json (two demo files with different column layouts,
 * one tab feeding two tables). Combine with SHEETS_READER=demo to try the app
 * without a Google account:  php artisan db:seed --class=DemoSeeder && php artisan sheets:sync
 */
class DemoSeeder extends Seeder
{
    public function run(ConfigImporter $config): void
    {
        $config->import(json_decode(file_get_contents(base_path('sheets-config.example.json')), true));
    }
}
