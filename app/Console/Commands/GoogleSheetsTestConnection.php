<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\GoogleSheetsClient;
use Illuminate\Console\Command;

class GoogleSheetsTestConnection extends Command
{
    protected $signature = 'gsheets:test
        {--spreadsheet= : Override Spreadsheet ID opsional untuk diuji}';

    protected $description = 'Uji autentikasi Service Account dan akses baca ke Google Spreadsheet tujuan';

    public function handle(GoogleSheetsClient $client): int
    {
        $spreadsheetOption = trim((string) $this->option('spreadsheet'));
        $result = $client->testConnection($spreadsheetOption !== '' ? $spreadsheetOption : null);

        if (! $result['ok']) {
            $this->error($result['message']);

            return self::FAILURE;
        }

        $this->info($result['message']);

        return self::SUCCESS;
    }
}
