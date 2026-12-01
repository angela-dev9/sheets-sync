<?php

namespace App\Services\Sheets;

use RuntimeException;

/**
 * Locates, validates and stores the Google service-account key.
 */
class GoogleCredentials
{
    public function path(): string
    {
        $path = (string) config('sheets.credentials_path');

        return str_starts_with($path, '/') ? $path : base_path($path);
    }

    public function exists(): bool
    {
        return is_file($this->path()) && is_readable($this->path());
    }

    /** @return array<string, mixed> */
    public function read(): array
    {
        if (! $this->exists()) {
            throw new RuntimeException('Google credentials not found at '.$this->path().'. Upload the service-account JSON key on the Settings page or set GOOGLE_APPLICATION_CREDENTIALS.');
        }

        return self::validate((string) file_get_contents($this->path()));
    }

    public function clientEmail(): ?string
    {
        try {
            return $this->read()['client_email'] ?? null;
        } catch (\Throwable) {
            return null;
        }
    }

    public function store(string $json): array
    {
        $data = self::validate($json);
        $path = $this->path();

        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0750, true);
        }

        file_put_contents($path, $json);
        @chmod($path, 0600);

        return $data;
    }

    /** @return array<string, mixed> */
    public static function validate(string $json): array
    {
        $data = json_decode($json, true);

        if (! is_array($data)) {
            throw new RuntimeException('The credentials file is not valid JSON.');
        }

        if (($data['type'] ?? null) !== 'service_account') {
            throw new RuntimeException('The credentials file must be a *service account* key (its "type" must be "service_account").');
        }

        foreach (['client_email', 'private_key', 'project_id'] as $key) {
            if (empty($data[$key])) {
                throw new RuntimeException("The credentials file is missing \"{$key}\".");
            }
        }

        return $data;
    }
}
