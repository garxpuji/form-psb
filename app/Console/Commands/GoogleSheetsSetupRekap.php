<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\GoogleSheetsClient;
use Illuminate\Console\Command;

class GoogleSheetsSetupRekap extends Command
{
    protected $signature = 'gsheets:setup-rekap
        {--spreadsheet= : Override Spreadsheet ID opsional}
        {--rebuild : Tulis ulang seluruh rumus dan format pada tab rekap yang sudah ada}';

    protected $description = 'Buat atau perbarui tab rekapitulasi pemasangan Sales & Non-Sales (REKAP_SALES) dan data per tanggal (DATA_PER_TANGGAL) di Google Sheets';

    public function handle(GoogleSheetsClient $client): int
    {
        $spreadsheetOption = trim((string) $this->option('spreadsheet'));
        $rebuild = (bool) $this->option('rebuild');

        $result = $client->setupRekapSalesTab(
            spreadsheetId: $spreadsheetOption !== '' ? $spreadsheetOption : null,
            rebuild: $rebuild,
        );

        if (! $result['ok']) {
            $this->error($result['message']);

            return self::FAILURE;
        }

        $this->info($result['message']);

        return self::SUCCESS;
    }
}
