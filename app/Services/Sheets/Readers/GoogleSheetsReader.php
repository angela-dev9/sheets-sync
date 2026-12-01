<?php

namespace App\Services\Sheets\Readers;

use App\DTO\SpreadsheetMetadata;
use App\Services\Sheets\GoogleCredentials;
use Google\Client;
use Google\Service\Exception as GoogleException;
use Google\Service\Sheets;
use Google\Task\Runner;
use RuntimeException;

class GoogleSheetsReader implements SpreadsheetReader
{
    private ?Sheets $service = null;

    public function __construct(private readonly GoogleCredentials $credentials) {}

    public function metadata(string $spreadsheetId): SpreadsheetMetadata
    {
        $spreadsheet = $this->call(fn () => $this->service()->spreadsheets->get($spreadsheetId, [
            'fields' => 'properties.title,sheets.properties.title',
        ]), $spreadsheetId);

        return new SpreadsheetMetadata(
            title: (string) $spreadsheet->getProperties()->getTitle(),
            tabs: array_map(fn ($sheet) => (string) $sheet->getProperties()->getTitle(), $spreadsheet->getSheets()),
        );
    }

    public function readTab(string $spreadsheetId, string $tab): array
    {
        // A range consisting only of the quoted sheet name returns the whole used range.
        $range = "'".str_replace("'", "''", $tab)."'";

        $response = $this->call(fn () => $this->service()->spreadsheets_values->get($spreadsheetId, $range, [
            // Raw numbers (no currency/thousand separators), dates as the displayed string.
            'valueRenderOption' => 'UNFORMATTED_VALUE',
            'dateTimeRenderOption' => 'FORMATTED_STRING',
            'majorDimension' => 'ROWS',
        ]), $spreadsheetId, $tab);

        return array_values(array_map(fn ($row) => array_values((array) $row), $response->getValues() ?? []));
    }

    private function service(): Sheets
    {
        if ($this->service) {
            return $this->service;
        }

        $client = new Client;
        $client->setApplicationName((string) config('sheets.application_name'));
        $client->setAuthConfig($this->credentials->read());
        $client->setScopes([Sheets::SPREADSHEETS_READONLY]);

        // Sheets API quota is 60 read requests/min per user (a service account is one user).
        // Retry quota (429) and transient (5xx / network) errors with exponential backoff.
        $client->setConfig('retry', ['retries' => 5, 'initial_delay' => 2, 'max_delay' => 64, 'factor' => 2, 'jitter' => 0.5]);
        $client->setConfig('retry_map', [
            '429' => Runner::TASK_RETRY_ALWAYS,
            '500' => Runner::TASK_RETRY_ALWAYS,
            '502' => Runner::TASK_RETRY_ALWAYS,
            '503' => Runner::TASK_RETRY_ALWAYS,
            '504' => Runner::TASK_RETRY_ALWAYS,
            'rateLimitExceeded' => Runner::TASK_RETRY_ALWAYS,
            'userRateLimitExceeded' => Runner::TASK_RETRY_ALWAYS,
            6 => Runner::TASK_RETRY_ALWAYS,
            7 => Runner::TASK_RETRY_ALWAYS,
            28 => Runner::TASK_RETRY_ALWAYS,
            35 => Runner::TASK_RETRY_ALWAYS,
            52 => Runner::TASK_RETRY_ALWAYS,
        ]);

        return $this->service = new Sheets($client);
    }

    private function call(callable $fn, string $spreadsheetId, ?string $tab = null): mixed
    {
        try {
            return $fn();
        } catch (GoogleException $e) {
            $reason = $e->getErrors()[0]['message'] ?? $e->getMessage();
            $hint = match ($e->getCode()) {
                403 => ' Share the spreadsheet with the service account '.($this->credentials->clientEmail() ?? '(unknown)').' (Viewer is enough) and make sure the Google Sheets API is enabled for the project.',
                404 => ' Check the spreadsheet ID.',
                400 => $tab ? " Check that a tab named \"{$tab}\" exists." : '',
                default => '',
            };

            throw new RuntimeException("Google API error {$e->getCode()} for spreadsheet {$spreadsheetId}: {$reason}.{$hint}", $e->getCode(), $e);
        }
    }
}
