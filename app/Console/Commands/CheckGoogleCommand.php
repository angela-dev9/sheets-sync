<?php

namespace App\Console\Commands;

use App\Models\Spreadsheet;
use App\Services\Sheets\GoogleCredentials;
use App\Services\Sheets\Readers\SpreadsheetReader;
use Illuminate\Console\Command;

class CheckGoogleCommand extends Command
{
    protected $signature = 'sheets:check {spreadsheet? : A Google spreadsheet id or URL to test access to}';

    protected $description = 'Verify the Google credentials (and optionally access to one spreadsheet)';

    public function handle(GoogleCredentials $credentials, SpreadsheetReader $reader): int
    {
        try {
            $data = $credentials->read();
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->components->twoColumnDetail('Credentials file', $credentials->path());
        $this->components->twoColumnDetail('Project', $data['project_id']);
        $this->components->twoColumnDetail('Service account', '<info>'.$data['client_email'].'</info>');
        $this->line('  Share every spreadsheet with the service account e-mail above (Viewer access).');

        if ($id = $this->argument('spreadsheet')) {
            try {
                $meta = $reader->metadata(Spreadsheet::extractGoogleId($id));
                $this->components->info("Access OK: \"{$meta->title}\" with tabs: ".implode(', ', $meta->tabs));
            } catch (\Throwable $e) {
                $this->error($e->getMessage());

                return self::FAILURE;
            }
        }

        return self::SUCCESS;
    }
}
