<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Odp;
use App\Models\PsbOrder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class GoogleSheetsClient
{
    private const SHEETS_SCOPE = 'https://www.googleapis.com/auth/spreadsheets';

    private const SHEETS_API_BASE = 'https://sheets.googleapis.com/v4/spreadsheets';

    private const DATE_FILTER_NOTE = 'Klik dua kali untuk memilih tanggal. Isi tanggal yang sama di kedua kolom untuk satu hari. Kosongkan untuk tanpa batas.';

    private const DEFAULT_TOKEN_URI = 'https://oauth2.googleapis.com/token';

    /**
     * @var list<string>
     */
    private const ALLOWED_TOKEN_HOSTS = [
        'oauth2.googleapis.com',
        'accounts.google.com',
    ];

    private ?string $activeTokenCacheKey = null;

    /**
     * @var list<string>
     */
    public const HEADERS = [
        'Order ID',
        'Tanggal Pasang',
        'ODP',
        'Port',
        'Tipe',
        'User PPPoE / IP',
        'Queue MikroTik',
        'Nama Pelanggan',
        'No. HP / WA',
        'Alamat',
        'Shareloc',
        'Paket',
        'Sales',
        'SN ONT',
        'MAC Address',
        'Brand ONT',
        'Jarak Kabel',
        'Signal ODP',
        'Signal ONT',
        'Teknisi',
        'Jatuh Tempo',
        'Router',
        'Billing Tenant',
    ];

    public function isEnabled(): bool
    {
        return (bool) config('services.google_sheets.enabled', false);
    }

    public function resolveTargetSpreadsheetId(?Odp $odp = null): string
    {
        $override = trim((string) ($odp?->google_spreadsheet_id ?? ''));
        if ($override !== '') {
            return $override;
        }

        return trim((string) config('services.google_sheets.spreadsheet_id', ''));
    }

    public static function sanitizeSheetTitle(string $rawTitle): string
    {
        $cleaned = preg_replace('/[:\\\\\/\?\*\[\]]+/', '-', trim($rawTitle));
        $cleaned = trim((string) preg_replace('/\s+/', ' ', (string) $cleaned), " \t\n\r\0\x0B'");
        $cleaned = mb_substr($cleaned, 0, 100);

        return $cleaned !== '' ? $cleaned : 'ODP LAINNYA';
    }

    public static function extractOdpPrefixTabName(string $namaOdp): string
    {
        $withoutOdp = trim((string) preg_replace('/^ODP[\s\-_]+/i', '', trim($namaOdp)));

        if (preg_match('/^([A-Za-z]+)/', $withoutOdp, $matches) === 1) {
            return self::sanitizeSheetTitle('ODP '.strtoupper($matches[1]));
        }

        if (preg_match('/^([A-Za-z0-9]+)/', $withoutOdp, $matches) === 1) {
            return self::sanitizeSheetTitle('ODP '.strtoupper($matches[1]));
        }

        return 'ODP LAINNYA';
    }

    public function resolveTargetTabName(?Odp $odp): string
    {
        $override = trim((string) ($odp?->google_sheet_tab_name ?? ''));
        if ($override !== '') {
            return self::sanitizeSheetTitle($override);
        }

        $namaOdp = trim((string) ($odp?->nama_odp ?? ''));
        if ($namaOdp === '') {
            return 'ODP LAINNYA';
        }

        $strategy = strtolower(trim((string) config('services.google_sheets.tab_strategy', 'prefix')));
        if ($strategy === 'odp') {
            return self::sanitizeSheetTitle($namaOdp);
        }

        return self::extractOdpPrefixTabName($namaOdp);
    }

    /**
     * Build the 23-column row aligned with HEADERS (A..W).
     *
     * @return list<string>
     */
    public function buildOrderRow(PsbOrder $order): array
    {
        $order->loadMissing(['odp', 'paket', 'sales', 'provisionedRouter', 'ipSlot', 'billingTenant']);

        $timezone = (string) config('services.google_sheets.timezone', 'Asia/Jakarta');
        $installedAt = ($order->created_at ?? now())->copy()->timezone($timezone);

        // Must match the day_before_install policy in scripts/ci3/Psb_sync.php.
        $dueDay = $installedAt->day > 28 ? 1 : max(1, $installedAt->day - 1);

        $isPppoe = $order->tipe_koneksi === 'pppoe';
        $usesSn = $order->usesSerialNumber();
        $deviceValue = trim((string) $order->mac_address);

        $queueName = '-';
        if (! $isPppoe) {
            $resolvedQueue = trim((string) ($order->queue_name ?: $order->ipSlot?->queue_name ?: ''));
            $queueName = $resolvedQueue !== '' ? $resolvedQueue : '-';
        }

        return [
            "PSB #{$order->id}",
            $installedAt->format('Y-m-d H:i'),
            trim($order->displayOdpName()),
            (string) $order->port,
            $isPppoe ? 'PPPoE' : 'Static IP',
            trim((string) ($order->hasil_poe_ip ?? '-')),
            $queueName,
            trim((string) $order->nama_pelanggan),
            trim((string) $order->no_tlp),
            trim((string) $order->alamat),
            trim((string) $order->shareloc),
            trim((string) ($order->paket?->nama_paket ?? '-')),
            trim((string) ($order->sales?->kode_sales_ip ?? 'TANPA SALES')),
            $usesSn ? $deviceValue : '-',
            $usesSn ? '-' : $deviceValue,
            trim((string) $order->brand_router),
            trim((string) $order->jarak_kabel),
            trim((string) $order->signal_odp),
            trim((string) $order->signal_ont),
            trim((string) $order->nama_teknisi),
            "Tgl {$dueDay}",
            trim((string) ($order->provisionedRouter?->nama_router ?? '-')),
            trim((string) ($order->billingTenant?->code ?? '-')),
        ];
    }

    /**
     * Append a provisioned PSB order to ALL_PSB (when configured) and its target ODP tab.
     *
     * @return array{ok: bool, permanent: bool, http_status: int, tab_name: ?string, row_range: ?string, message: string}
     */
    public function syncOrder(PsbOrder $order): array
    {
        $order->loadMissing(['odp', 'paket', 'sales', 'provisionedRouter', 'ipSlot', 'billingTenant']);

        $spreadsheetId = $this->resolveTargetSpreadsheetId($order->odp);
        if ($spreadsheetId === '') {
            return [
                'ok' => false,
                'permanent' => true,
                'http_status' => 0,
                'tab_name' => null,
                'row_range' => null,
                'message' => 'GOOGLE_SHEETS_SPREADSHEET_ID belum dikonfigurasi.',
            ];
        }

        $odpTabName = $this->resolveTargetTabName($order->odp);
        $allTabRaw = trim((string) config('services.google_sheets.all_tab', 'ALL_PSB'));
        $allTabName = $allTabRaw !== '' ? self::sanitizeSheetTitle($allTabRaw) : null;
        $rekapTabRaw = trim((string) config('services.google_sheets.rekap_tab', 'REKAP_SALES'));
        $rekapTabName = $rekapTabRaw !== '' ? self::sanitizeSheetTitle($rekapTabRaw) : null;
        $dateTabName = $this->resolveDateTabName();

        try {
            $odpRange = $this->withTokenRetry(function (string $token) use (
                $order,
                $spreadsheetId,
                $odpTabName,
                $allTabName,
                $rekapTabName,
                $dateTabName
            ): string {
                $row = $this->buildOrderRow($order);
                $orderTag = $row[0];
                $refreshOnt = $order->ontReplacements()->exists();

                if ($allTabName !== null && strcasecmp($allTabName, $odpTabName) !== 0) {
                    $this->syncRowToTab($token, $spreadsheetId, $allTabName, $orderTag, $row, $refreshOnt);
                }

                if ($allTabName !== null && $rekapTabName !== null) {
                    $this->ensureRekapSalesTab($token, $spreadsheetId, $rekapTabName, $allTabName);
                }

                if ($allTabName !== null && $dateTabName !== null) {
                    $this->ensureDateTab($token, $spreadsheetId, $dateTabName, $allTabName);
                }

                return $this->syncRowToTab($token, $spreadsheetId, $odpTabName, $orderTag, $row, $refreshOnt);
            });

            return [
                'ok' => true,
                'permanent' => false,
                'http_status' => 200,
                'tab_name' => $odpTabName,
                'row_range' => $odpRange,
                'message' => "Order tersinkron ke tab {$odpTabName}.",
            ];
        } catch (GoogleSheetsException $e) {
            return [
                'ok' => false,
                'permanent' => $e->permanent,
                'http_status' => $e->httpStatus,
                'tab_name' => $odpTabName,
                'row_range' => null,
                'message' => $e->getMessage(),
            ];
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'permanent' => false,
                'http_status' => 0,
                'tab_name' => $odpTabName,
                'row_range' => null,
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * Test Service Account authentication and read access to the configured Spreadsheet.
     *
     * @return array{ok: bool, title: ?string, sheets_count: int, message: string}
     */
    public function testConnection(?string $spreadsheetId = null): array
    {
        $targetId = trim((string) ($spreadsheetId ?? config('services.google_sheets.spreadsheet_id', '')));

        if ($targetId === '') {
            return [
                'ok' => false,
                'title' => null,
                'sheets_count' => 0,
                'message' => 'GOOGLE_SHEETS_SPREADSHEET_ID belum diisi di file .env.',
            ];
        }

        try {
            $response = $this->withTokenRetry(function (string $token) use ($targetId): Response {
                return $this->requestGet(
                    $token,
                    self::SHEETS_API_BASE.'/'.rawurlencode($targetId),
                    ['fields' => 'properties.title,sheets.properties.title']
                );
            });

            $title = (string) ($response->json('properties.title') ?? 'Tanpa Judul');
            $sheets = $response->json('sheets');
            $sheetCount = is_array($sheets) ? count($sheets) : 0;

            return [
                'ok' => true,
                'title' => $title,
                'sheets_count' => $sheetCount,
                'message' => "Terhubung ke Spreadsheet \"{$title}\" ({$sheetCount} tab).",
            ];
        } catch (GoogleSheetsException $e) {
            return [
                'ok' => false,
                'title' => null,
                'sheets_count' => 0,
                'message' => $e->getMessage(),
            ];
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'title' => null,
                'sheets_count' => 0,
                'message' => 'Gagal menguji koneksi Google Sheets: '.$e->getMessage(),
            ];
        }
    }

    /**
     * Create or rebuild the formula-driven REKAP_SALES and DATA_PER_TANGGAL tabs referencing ALL_PSB.
     *
     * @return array{ok: bool, tab_name: ?string, message: string}
     */
    public function setupRekapSalesTab(?string $spreadsheetId = null, bool $rebuild = false): array
    {
        $targetId = trim((string) ($spreadsheetId ?? config('services.google_sheets.spreadsheet_id', '')));
        $allTabRaw = trim((string) config('services.google_sheets.all_tab', 'ALL_PSB'));
        $rekapTabRaw = trim((string) config('services.google_sheets.rekap_tab', 'REKAP_SALES'));

        if ($targetId === '') {
            return ['ok' => false, 'tab_name' => null, 'message' => 'GOOGLE_SHEETS_SPREADSHEET_ID belum diisi di file .env.'];
        }

        if ($allTabRaw === '' || $rekapTabRaw === '') {
            return ['ok' => false, 'tab_name' => null, 'message' => 'GOOGLE_SHEETS_ALL_TAB dan GOOGLE_SHEETS_REKAP_TAB harus aktif untuk membuat tab rekap.'];
        }

        $allTabName = self::sanitizeSheetTitle($allTabRaw);
        $rekapTabName = self::sanitizeSheetTitle($rekapTabRaw);
        $dateTabName = $this->resolveDateTabName();

        try {
            $this->withTokenRetry(function (string $token) use ($targetId, $allTabName, $rekapTabName, $dateTabName, $rebuild): void {
                $this->ensureTabWithHeader($token, $targetId, $allTabName);
                $this->ensureRekapSalesTab($token, $targetId, $rekapTabName, $allTabName, $rebuild);
                if ($dateTabName !== null) {
                    $this->ensureDateTab($token, $targetId, $dateTabName, $allTabName, $rebuild);
                }
            });

            $verb = $rebuild ? 'dibangun ulang' : 'disiapkan';

            return [
                'ok' => true,
                'tab_name' => $rekapTabName,
                'message' => 'Tab rekap "'.$rekapTabName.'"'.($dateTabName !== null ? ' dan "'.$dateTabName.'"' : '')." berhasil {$verb} (sumber data: {$allTabName}).",
            ];
        } catch (GoogleSheetsException $e) {
            return ['ok' => false, 'tab_name' => $rekapTabName, 'message' => $e->getMessage()];
        } catch (\Throwable $e) {
            return ['ok' => false, 'tab_name' => $rekapTabName, 'message' => 'Gagal menyiapkan tab rekap: '.$e->getMessage()];
        }
    }

    public static function formulaArgSeparator(string $locale): string
    {
        $lang = strtolower(explode('_', trim($locale))[0] ?? 'en');
        $semicolonLocales = [
            'in', 'id', 'de', 'fr', 'es', 'it', 'nl', 'pt', 'pl', 'ru', 'tr', 'vi',
            'cs', 'da', 'fi', 'hu', 'nb', 'nn', 'no', 'ro', 'sk', 'sv', 'uk', 'el',
            'bg', 'hr', 'sr', 'sl', 'et', 'lv', 'lt',
        ];

        return in_array($lang, $semicolonLocales, true) ? ';' : ',';
    }

    /**
     * Build batchUpdate requests (formulas + styling) for the REKAP_SALES tab.
     * Argument separator follows the spreadsheet locale (";" for in_ID, "," for en_US).
     *
     * @return list<array<string, mixed>>
     */
    public static function buildRekapSalesBatchRequests(int $sheetId, string $allTabName, string $locale = 'en_US'): array
    {
        $s = self::formulaArgSeparator($locale);
        [$colA, $colB, $colE, $colM] = array_map(
            static fn (string $col): string => self::pinnedRange($allTabName, $col, $col),
            ['A', 'B', 'E', 'M'],
        );
        $monthExpr = "LEFT(TEXT({$colB}{$s}\"yyyy-mm-dd\"){$s}7)";
        $dayExpr = self::dayExpression($colB, $s);
        $inPeriod = self::periodCondition($dayExpr, '$G$2', '$I$2', $s);

        // One pass over ALL_PSB: a row per day and sales code inside the period, newest day first.
        $dailyFormula = "=IFERROR(ARRAYFORMULA(QUERY(HSTACK({$dayExpr}{$s}{$colM}{$s}({$colE}=\"PPPoE\")*1{$s}({$colE}=\"Static IP\")*1{$s}{$inPeriod}){$s}"
            ."\"select Col1, Col2, count(Col1), sum(Col3), sum(Col4) where Col2 <> '' and Col5 = 1 group by Col1, Col2 order by Col1 desc, Col2 "
            ."label count(Col1) '', sum(Col3) '', sum(Col4) ''\"{$s}0)){$s}\"Belum ada data\")";

        ['navy' => $navyBg, 'white' => $white, 'ink' => $ink, 'border' => $borderColor] = self::palette();

        $strCell = static fn (string $v, ?array $fmt = null): array => array_filter([
            'userEnteredValue' => ['stringValue' => $v],
            'userEnteredFormat' => $fmt,
        ], static fn (mixed $x): bool => $x !== null);

        $formulaCell = static fn (string $f, ?array $fmt = null): array => array_filter([
            'userEnteredValue' => ['formulaValue' => $f],
            'userEnteredFormat' => $fmt,
        ], static fn (mixed $x): bool => $x !== null);

        $emptyCell = static fn (): array => ['userEnteredValue' => new \stdClass];

        $headerFmt = [
            'backgroundColor' => $navyBg,
            'textFormat' => ['bold' => true, 'foregroundColor' => $white],
        ];
        $titleFmt = [
            'textFormat' => ['bold' => true, 'fontSize' => 13, 'foregroundColor' => $ink],
        ];
        $sectionFmt = [
            'textFormat' => ['bold' => true, 'fontSize' => 10, 'foregroundColor' => $ink],
        ];
        $boldLabelFmt = [
            'textFormat' => ['bold' => true, 'foregroundColor' => $ink],
        ];
        $numBoldFmt = [
            'horizontalAlignment' => 'RIGHT',
            'textFormat' => ['bold' => true, 'foregroundColor' => $ink],
        ];
        $numFmt = [
            'horizontalAlignment' => 'RIGHT',
            'textFormat' => ['foregroundColor' => $ink],
        ];
        $filterValFmt = self::dateFilterFormat();

        $rows = [
            ['values' => [$strCell('REKAPITULASI TOTAL PEMASANGAN (PSB)', $titleFmt)]],
            ['values' => [
                $strCell("Sumber data real-time dari tab {$allTabName} (otomatis terbarui setiap pemasangan masuk).", ['textFormat' => ['foregroundColor' => $ink]]),
                $emptyCell(),
                $emptyCell(),
                $emptyCell(),
                $emptyCell(),
                $strCell('Dari Tanggal', $boldLabelFmt),
                $formulaCell("=DATE(YEAR(TODAY()){$s}MONTH(TODAY()){$s}1)", $filterValFmt) + ['note' => self::DATE_FILTER_NOTE],
                $strCell('Sampai Tanggal', $boldLabelFmt),
                $formulaCell('=TODAY()', $filterValFmt) + ['note' => self::DATE_FILTER_NOTE],
            ]],
            ['values' => [
                $strCell('Kategori', $headerFmt),
                $strCell('Total PSB', $headerFmt),
                $strCell('PPPoE (Upgrade)', $headerFmt),
                $strCell('Static IP (Belum)', $headerFmt),
                $emptyCell(),
                $strCell('Kategori (Periode Terpilih)', $headerFmt),
                $strCell('Total', $headerFmt),
                $strCell('PPPoE', $headerFmt),
                $strCell('Static IP', $headerFmt),
            ]],
            ['values' => [
                $strCell('Total Semua Pemasangan', $boldLabelFmt),
                $formulaCell("=COUNTA({$colA})", $numBoldFmt),
                $formulaCell("=COUNTIF({$colE}{$s}\"PPPoE\")", $numBoldFmt),
                $formulaCell("=COUNTIF({$colE}{$s}\"Static IP\")", $numBoldFmt),
                $emptyCell(),
                $strCell('Total Periode Terpilih', $boldLabelFmt),
                $formulaCell("=SUMPRODUCT({$inPeriod}*({$colA}<>\"\"))", $numBoldFmt),
                $formulaCell("=SUMPRODUCT({$inPeriod}*({$colE}=\"PPPoE\"))", $numBoldFmt),
                $formulaCell("=SUMPRODUCT({$inPeriod}*({$colE}=\"Static IP\"))", $numBoldFmt),
            ]],
            ['values' => [
                $strCell('Dengan Sales'),
                $formulaCell("=COUNTIFS({$colA}{$s}\"<>\"{$s}{$colM}{$s}\"<>TANPA SALES\"{$s}{$colM}{$s}\"<>\")", $numFmt),
                $formulaCell("=COUNTIFS({$colE}{$s}\"PPPoE\"{$s}{$colM}{$s}\"<>TANPA SALES\"{$s}{$colM}{$s}\"<>\")", $numFmt),
                $formulaCell("=COUNTIFS({$colE}{$s}\"Static IP\"{$s}{$colM}{$s}\"<>TANPA SALES\"{$s}{$colM}{$s}\"<>\")", $numFmt),
                $emptyCell(),
                $strCell('Dengan Sales (Periode Terpilih)'),
                $formulaCell("=SUMPRODUCT({$inPeriod}*({$colA}<>\"\")*({$colM}<>\"TANPA SALES\")*({$colM}<>\"\"))", $numFmt),
                $formulaCell("=SUMPRODUCT({$inPeriod}*({$colE}=\"PPPoE\")*({$colM}<>\"TANPA SALES\")*({$colM}<>\"\"))", $numFmt),
                $formulaCell("=SUMPRODUCT({$inPeriod}*({$colE}=\"Static IP\")*({$colM}<>\"TANPA SALES\")*({$colM}<>\"\"))", $numFmt),
            ]],
            ['values' => [
                $strCell('Non-Sales (Tanpa Sales)'),
                $formulaCell("=COUNTIF({$colM}{$s}\"TANPA SALES\")", $numFmt),
                $formulaCell("=COUNTIFS({$colE}{$s}\"PPPoE\"{$s}{$colM}{$s}\"TANPA SALES\")", $numFmt),
                $formulaCell("=COUNTIFS({$colE}{$s}\"Static IP\"{$s}{$colM}{$s}\"TANPA SALES\")", $numFmt),
                $emptyCell(),
                $strCell('Non-Sales (Periode Terpilih)'),
                $formulaCell("=SUMPRODUCT({$inPeriod}*({$colM}=\"TANPA SALES\"))", $numFmt),
                $formulaCell("=SUMPRODUCT({$inPeriod}*({$colE}=\"PPPoE\")*({$colM}=\"TANPA SALES\"))", $numFmt),
                $formulaCell("=SUMPRODUCT({$inPeriod}*({$colE}=\"Static IP\")*({$colM}=\"TANPA SALES\"))", $numFmt),
            ]],
            ['values' => []],
            ['values' => [
                $strCell('RINCIAN PER KODE SALES & NON-SALES (PERIODE TERPILIH)', $sectionFmt),
                $emptyCell(),
                $emptyCell(),
                $emptyCell(),
                $emptyCell(),
                $emptyCell(),
                $emptyCell(),
                $strCell('REKAPITULASI PER BULAN', $sectionFmt),
                ...array_fill(0, 6, $emptyCell()),
                $strCell('RINCIAN PER HARI (PERIODE TERPILIH)', $sectionFmt),
            ]],
            ['values' => [
                $strCell('Kode Sales / Non-Sales', $headerFmt),
                $strCell('Kategori', $headerFmt),
                $strCell('Total PSB', $headerFmt),
                $strCell('PPPoE', $headerFmt),
                $strCell('Static IP', $headerFmt),
                $strCell('Semua Tanggal', $headerFmt),
                $emptyCell(),
                $strCell('Bulan (YYYY-MM)', $headerFmt),
                $strCell('Total PSB', $headerFmt),
                $strCell('Dengan Sales', $headerFmt),
                $strCell('Non-Sales', $headerFmt),
                $strCell('PPPoE', $headerFmt),
                $strCell('Static IP', $headerFmt),
                $emptyCell(),
                $strCell('Tanggal', $headerFmt),
                $strCell('Kode Sales / Non-Sales', $headerFmt),
                $strCell('Total PSB', $headerFmt),
                $strCell('PPPoE', $headerFmt),
                $strCell('Static IP', $headerFmt),
            ]],
            ['values' => [
                $formulaCell("=IFERROR(SORT(UNIQUE(FILTER({$colM}{$s}{$colA}<>\"\"))){$s}\"Belum ada data\")"),
                $formulaCell("=MAP(A10:A250{$s}LAMBDA(s{$s}IF(OR(s=\"\"{$s}s=\"Belum ada data\"){$s}\"\"{$s}IF(s=\"TANPA SALES\"{$s}\"Non-Sales\"{$s}\"Sales\"))))"),
                $formulaCell("=MAP(A10:A250{$s}LAMBDA(s{$s}IF(OR(s=\"\"{$s}s=\"Belum ada data\"){$s}\"\"{$s}SUMPRODUCT(({$colM}=s)*{$inPeriod}))))", $numFmt),
                $formulaCell("=MAP(A10:A250{$s}LAMBDA(s{$s}IF(OR(s=\"\"{$s}s=\"Belum ada data\"){$s}\"\"{$s}SUMPRODUCT(({$colM}=s)*{$inPeriod}*({$colE}=\"PPPoE\")))))", $numFmt),
                $formulaCell("=MAP(A10:A250{$s}LAMBDA(s{$s}IF(OR(s=\"\"{$s}s=\"Belum ada data\"){$s}\"\"{$s}SUMPRODUCT(({$colM}=s)*{$inPeriod}*({$colE}=\"Static IP\")))))", $numFmt),
                $formulaCell("=MAP(A10:A250{$s}LAMBDA(s{$s}IF(OR(s=\"\"{$s}s=\"Belum ada data\"){$s}\"\"{$s}COUNTIF({$colM}{$s}s))))", $numFmt),
                $emptyCell(),
                $formulaCell("=IFERROR(SORT(UNIQUE(FILTER(LEFT(TEXT({$colB}{$s}\"yyyy-mm-dd\"){$s}7){$s}{$colA}<>\"\")){$s}1{$s}FALSE){$s}\"Belum ada data\")"),
                $formulaCell("=MAP(H10:H120{$s}LAMBDA(m{$s}IF(OR(m=\"\"{$s}m=\"Belum ada data\"){$s}\"\"{$s}SUMPRODUCT(({$monthExpr}=m)*({$colA}<>\"\")))))", $numFmt),
                $formulaCell("=MAP(H10:H120{$s}LAMBDA(m{$s}IF(OR(m=\"\"{$s}m=\"Belum ada data\"){$s}\"\"{$s}SUMPRODUCT(({$monthExpr}=m)*({$colA}<>\"\")*({$colM}<>\"TANPA SALES\")*({$colM}<>\"\")))))", $numFmt),
                $formulaCell("=MAP(H10:H120{$s}LAMBDA(m{$s}IF(OR(m=\"\"{$s}m=\"Belum ada data\"){$s}\"\"{$s}SUMPRODUCT(({$monthExpr}=m)*({$colM}=\"TANPA SALES\")))))", $numFmt),
                $formulaCell("=MAP(H10:H120{$s}LAMBDA(m{$s}IF(OR(m=\"\"{$s}m=\"Belum ada data\"){$s}\"\"{$s}SUMPRODUCT(({$monthExpr}=m)*({$colE}=\"PPPoE\")))))", $numFmt),
                $formulaCell("=MAP(H10:H120{$s}LAMBDA(m{$s}IF(OR(m=\"\"{$s}m=\"Belum ada data\"){$s}\"\"{$s}SUMPRODUCT(({$monthExpr}=m)*({$colE}=\"Static IP\")))))", $numFmt),
                $emptyCell(),
                $formulaCell($dailyFormula),
            ]],
        ];

        $borderStyle = ['style' => 'SOLID', 'color' => $borderColor];

        return [
            [
                'updateCells' => [
                    'start' => ['sheetId' => $sheetId, 'rowIndex' => 0, 'columnIndex' => 0],
                    'rows' => $rows,
                    'fields' => 'userEnteredValue,userEnteredFormat,note',
                ],
            ],
            [
                'updateBorders' => [
                    'range' => ['sheetId' => $sheetId, 'startRowIndex' => 2, 'endRowIndex' => 6, 'startColumnIndex' => 0, 'endColumnIndex' => 4],
                    'top' => $borderStyle,
                    'bottom' => $borderStyle,
                    'left' => $borderStyle,
                    'right' => $borderStyle,
                    'innerHorizontal' => $borderStyle,
                    'innerVertical' => $borderStyle,
                ],
            ],
            [
                'updateBorders' => [
                    'range' => ['sheetId' => $sheetId, 'startRowIndex' => 2, 'endRowIndex' => 6, 'startColumnIndex' => 5, 'endColumnIndex' => 9],
                    'top' => $borderStyle,
                    'bottom' => $borderStyle,
                    'left' => $borderStyle,
                    'right' => $borderStyle,
                    'innerHorizontal' => $borderStyle,
                    'innerVertical' => $borderStyle,
                ],
            ],
            [
                'autoResizeDimensions' => [
                    'dimensions' => [
                        'sheetId' => $sheetId,
                        'dimension' => 'COLUMNS',
                        'startIndex' => 0,
                        'endIndex' => 19,
                    ],
                ],
            ],
            ...self::dateFilterCellRequests($sheetId, [6, 8]),
        ];
    }

    /**
     * Build batchUpdate requests for the DATA_PER_TANGGAL tab: every ALL_PSB column for the orders
     * installed between B2 and D2, newest first.
     *
     * @return list<array<string, mixed>>
     */
    public static function buildDateTabBatchRequests(int $sheetId, string $allTabName, string $locale = 'en_US'): array
    {
        $s = self::formulaArgSeparator($locale);
        $all = self::pinnedRange($allTabName, 'A', 'W');
        $colA = self::pinnedRange($allTabName, 'A', 'A');
        $inPeriod = self::periodCondition(self::dayExpression(self::pinnedRange($allTabName, 'B', 'B'), $s), '$B$2', '$D$2', $s);

        ['navy' => $navy, 'white' => $white, 'ink' => $ink] = self::palette();
        $label = ['textFormat' => ['bold' => true, 'foregroundColor' => $ink]];
        $header = ['backgroundColor' => $navy, 'textFormat' => ['bold' => true, 'foregroundColor' => $white]];
        $text = static fn (string $value, array $format): array => ['userEnteredValue' => ['stringValue' => $value], 'userEnteredFormat' => $format];
        $formula = static fn (string $value, array $format = []): array => ['userEnteredValue' => ['formulaValue' => $value]] + ($format === [] ? [] : ['userEnteredFormat' => $format]);

        $widths = [100, 130, 115, 110, 90, 190, 190, 180, 120, 240, 240, 110, 110, 140, 150, 110, 100, 100, 100, 150, 110, 110, 130];
        $widthRequests = [];
        foreach ($widths as $column => $width) {
            $widthRequests[] = self::columnWidthRequest($sheetId, $column, $width);
        }

        return [
            [
                'updateCells' => [
                    'start' => ['sheetId' => $sheetId, 'rowIndex' => 0, 'columnIndex' => 0],
                    'rows' => [
                        ['values' => [$text('DATA PEMASANGAN PER TANGGAL', ['textFormat' => ['bold' => true, 'fontSize' => 13, 'foregroundColor' => $ink]])]],
                        ['values' => [
                            $text('Dari Tanggal', $label),
                            $formula("=DATE(YEAR(TODAY()){$s}MONTH(TODAY()){$s}1)", self::dateFilterFormat()) + ['note' => self::DATE_FILTER_NOTE],
                            $text('Sampai Tanggal', $label),
                            $formula('=TODAY()', self::dateFilterFormat()) + ['note' => self::DATE_FILTER_NOTE],
                            $text('Jumlah', $label),
                            $formula("=SUMPRODUCT(({$colA}<>\"\")*{$inPeriod})", $label + ['horizontalAlignment' => 'LEFT']),
                        ]],
                        ['values' => []],
                        ['values' => array_map(static fn (string $title): array => $text($title, $header), self::HEADERS)],
                        ['values' => [
                            $formula("=IFERROR(SORT(FILTER({$all}{$s}{$colA}<>\"\"{$s}{$inPeriod}){$s}2{$s}FALSE){$s}\"Tidak ada pemasangan di tanggal ini\")"),
                        ]],
                    ],
                    'fields' => 'userEnteredValue,userEnteredFormat,note',
                ],
            ],
            [
                'updateSheetProperties' => [
                    'properties' => ['sheetId' => $sheetId, 'gridProperties' => ['frozenRowCount' => 4]],
                    'fields' => 'gridProperties.frozenRowCount',
                ],
            ],
            ...$widthRequests,
            ...self::dateFilterCellRequests($sheetId, [1, 3]),
        ];
    }

    /**
     * Data rows of the given columns. INDIRECT pins the rows: plain references shift down whenever an
     * order is appended with INSERT_ROWS, so a tab built before the first order would read empty rows.
     */
    private static function pinnedRange(string $tabName, string $firstColumn, string $lastColumn): string
    {
        $source = str_replace('"', '""', "'".str_replace("'", "''", $tabName)."'");

        return "INDIRECT(\"{$source}!{$firstColumn}2:{$lastColumn}\")";
    }

    private static function dayExpression(string $dateRange, string $separator): string
    {
        return "LEFT(TEXT({$dateRange}{$separator}\"yyyy-mm-dd\"){$separator}10)";
    }

    /**
     * Both days are inclusive. An empty filter cell leaves that side open.
     */
    private static function periodCondition(string $dayExpr, string $fromCell, string $toCell, string $s): string
    {
        return "({$dayExpr}>=IF({$fromCell}=\"\"{$s}\"\"{$s}TEXT({$fromCell}{$s}\"yyyy-mm-dd\")))"
            ."*({$dayExpr}<=IF({$toCell}=\"\"{$s}\"9999-12-31\"{$s}TEXT({$toCell}{$s}\"yyyy-mm-dd\")))";
    }

    /**
     * @return array<string, array{red: float|int, green: float|int, blue: float|int}>
     */
    private static function palette(): array
    {
        return [
            'navy' => ['red' => round(7 / 255, 4), 'green' => round(42 / 255, 4), 'blue' => round(71 / 255, 4)],
            'tint' => ['red' => round(237 / 255, 4), 'green' => round(245 / 255, 4), 'blue' => round(252 / 255, 4)],
            'white' => ['red' => 1, 'green' => 1, 'blue' => 1],
            'ink' => ['red' => round(6 / 255, 4), 'green' => round(35 / 255, 4), 'blue' => round(59 / 255, 4)],
            'accent' => ['red' => 0, 'green' => round(95 / 255, 4), 'blue' => round(153 / 255, 4)],
            'border' => ['red' => round(127 / 255, 4), 'green' => round(166 / 255, 4), 'blue' => round(201 / 255, 4)],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function dateFilterFormat(): array
    {
        ['tint' => $tint, 'accent' => $accent] = self::palette();

        return [
            'backgroundColor' => $tint,
            'horizontalAlignment' => 'CENTER',
            'textFormat' => ['bold' => true, 'foregroundColor' => $accent],
            // Spell out the month so day and month cannot be mixed up in any spreadsheet locale.
            'numberFormat' => ['type' => 'DATE', 'pattern' => 'dd mmm yyyy'],
        ];
    }

    /**
     * Outline the date filter cells in row 2 and accept valid dates only, which also enables the date picker.
     *
     * @param  list<int>  $columns
     * @return list<array<string, mixed>>
     */
    private static function dateFilterCellRequests(int $sheetId, array $columns): array
    {
        $border = ['style' => 'SOLID_MEDIUM', 'color' => self::palette()['accent']];
        $requests = [];
        foreach ($columns as $column) {
            $range = ['sheetId' => $sheetId, 'startRowIndex' => 1, 'endRowIndex' => 2, 'startColumnIndex' => $column, 'endColumnIndex' => $column + 1];
            $requests[] = ['updateBorders' => ['range' => $range, 'top' => $border, 'bottom' => $border, 'left' => $border, 'right' => $border]];
            // Fixed width: a date that does not fit its column is shown as "###".
            $requests[] = self::columnWidthRequest($sheetId, $column, 130);
            $requests[] = [
                'setDataValidation' => [
                    'range' => $range,
                    'rule' => [
                        'condition' => ['type' => 'DATE_IS_VALID'],
                        'inputMessage' => 'Isi dengan tanggal yang valid.',
                        'strict' => true,
                    ],
                ],
            ];
        }

        return $requests;
    }

    /**
     * @return array<string, mixed>
     */
    private static function columnWidthRequest(int $sheetId, int $column, int $width): array
    {
        return [
            'updateDimensionProperties' => [
                'range' => ['sheetId' => $sheetId, 'dimension' => 'COLUMNS', 'startIndex' => $column, 'endIndex' => $column + 1],
                'properties' => ['pixelSize' => $width],
                'fields' => 'pixelSize',
            ],
        ];
    }

    private function resolveDateTabName(): ?string
    {
        $raw = trim((string) config('services.google_sheets.date_tab', 'DATA_PER_TANGGAL'));

        return $raw !== '' ? self::sanitizeSheetTitle($raw) : null;
    }

    private function ensureDateTab(string $token, string $spreadsheetId, string $dateTabName, string $allTabName, bool $rebuild = false): void
    {
        $this->ensureFormulaTab(
            $token,
            $spreadsheetId,
            $dateTabName,
            2,
            static fn (int $sheetId, string $locale): array => self::buildDateTabBatchRequests($sheetId, $allTabName, $locale),
            $rebuild,
        );
    }

    private function ensureRekapSalesTab(string $token, string $spreadsheetId, string $rekapTabName, string $allTabName, bool $rebuild = false): void
    {
        $this->ensureFormulaTab(
            $token,
            $spreadsheetId,
            $rekapTabName,
            1,
            static fn (int $sheetId, string $locale): array => self::buildRekapSalesBatchRequests($sheetId, $allTabName, $locale),
            $rebuild,
        );
    }

    /**
     * Create a formula-driven tab once, or rewrite its formulas and formatting when $rebuild is set.
     *
     * @param  callable(int, string): list<array<string, mixed>>  $buildRequests  Receives the sheet ID and spreadsheet locale.
     */
    private function ensureFormulaTab(
        string $token,
        string $spreadsheetId,
        string $tabName,
        int $position,
        callable $buildRequests,
        bool $rebuild
    ): void {
        $cacheKey = $this->tabListCacheKey($spreadsheetId);

        if (! $rebuild) {
            $cachedTabs = Cache::get($cacheKey);
            if (is_array($cachedTabs) && in_array($tabName, $cachedTabs, true)) {
                return;
            }
        }

        $lock = Cache::lock('gsheet-tab-write:'.sha1($spreadsheetId.'|'.$tabName), 30);
        $lock->block(5);

        try {
            $metaResponse = $this->requestGet(
                $token,
                self::SHEETS_API_BASE.'/'.rawurlencode($spreadsheetId),
                ['fields' => 'properties.locale,sheets.properties(sheetId,title)']
            );

            $locale = (string) ($metaResponse->json('properties.locale') ?? 'en_US');
            $existingTabs = [];
            $existingSheetId = null;
            $sheets = $metaResponse->json('sheets');
            if (is_array($sheets)) {
                foreach ($sheets as $sheet) {
                    $title = (string) ($sheet['properties']['title'] ?? '');
                    if ($title === '') {
                        continue;
                    }
                    $existingTabs[] = $title;
                    if ($title === $tabName && isset($sheet['properties']['sheetId'])) {
                        $existingSheetId = (int) $sheet['properties']['sheetId'];
                    }
                }
            }

            if ($existingSheetId !== null && ! $rebuild) {
                Cache::put($cacheKey, $existingTabs, now()->addMinutes(10));

                return;
            }

            if ($existingSheetId === null) {
                $createResponse = $this->requestPost(
                    $token,
                    self::SHEETS_API_BASE.'/'.rawurlencode($spreadsheetId).':batchUpdate',
                    [
                        'requests' => [
                            [
                                'addSheet' => [
                                    'properties' => [
                                        'title' => $tabName,
                                        'index' => $position,
                                    ],
                                ],
                            ],
                        ],
                    ]
                );

                $createdId = $createResponse->json('replies.0.addSheet.properties.sheetId');
                if (! is_int($createdId)) {
                    throw new GoogleSheetsException("Google Sheets tidak mengembalikan sheetId untuk tab {$tabName}.");
                }
                $existingSheetId = $createdId;
                $existingTabs[] = $tabName;
            }

            $this->requestPost(
                $token,
                self::SHEETS_API_BASE.'/'.rawurlencode($spreadsheetId).':batchUpdate',
                ['requests' => $buildRequests($existingSheetId, $locale)]
            );

            Cache::put($cacheKey, $existingTabs, now()->addMinutes(10));
        } finally {
            $lock->release();
        }
    }

    /**
     * @param  list<string>  $row
     */
    private function syncRowToTab(
        string $token,
        string $spreadsheetId,
        string $tabName,
        string $orderTag,
        array $row,
        bool $refreshOnt = false
    ): string {
        $lock = Cache::lock('gsheet-tab-write:'.sha1($spreadsheetId.'|'.$tabName), 30);
        $lock->block(5);

        try {
            $this->ensureTabWithHeader($token, $spreadsheetId, $tabName);

            try {
                $orderTags = $this->readOrderTags($token, $spreadsheetId, $tabName);
                $rowIndex = array_search($orderTag, $orderTags, true);
                if ($rowIndex !== false) {
                    $rowNumber = $rowIndex + 1;

                    if ($refreshOnt) {
                        $this->updateOntCells($token, $spreadsheetId, $tabName, $rowNumber, $row);
                    }

                    return $this->formatA1Range($tabName, "A{$rowNumber}:W{$rowNumber}");
                }

                return $this->appendRow($token, $spreadsheetId, $tabName, $row, isFirstRow: count($orderTags) <= 1);
            } catch (GoogleSheetsException $e) {
                // If a tab was deleted manually in Google Sheets while cached, refresh metadata and recreate it once.
                if ($e->httpStatus === 400 && str_contains(strtolower($e->getMessage()), 'unable to parse range')) {
                    Cache::forget($this->tabListCacheKey($spreadsheetId));
                    $this->ensureTabWithHeader($token, $spreadsheetId, $tabName, forceRefresh: true);

                    return $this->appendRow($token, $spreadsheetId, $tabName, $row, isFirstRow: true);
                }

                throw $e;
            }
        } finally {
            $lock->release();
        }
    }

    /**
     * Overwrite only the ONT columns of an existing row, so manual edits in the other columns survive.
     *
     * @param  list<string>  $row
     */
    private function updateOntCells(string $token, string $spreadsheetId, string $tabName, int $rowNumber, array $row): void
    {
        $firstIndex = (int) array_search('SN ONT', self::HEADERS, true);
        $signalIndex = (int) array_search('Signal ONT', self::HEADERS, true);

        // N:P = SN ONT, MAC Address, Brand ONT. S = Signal ONT.
        $ranges = [
            "N{$rowNumber}:P{$rowNumber}" => array_slice($row, $firstIndex, 3),
            "S{$rowNumber}" => [$row[$signalIndex]],
        ];

        foreach ($ranges as $cells => $values) {
            $url = self::SHEETS_API_BASE.'/'.rawurlencode($spreadsheetId).'/values/'
                .rawurlencode($this->formatA1Range($tabName, $cells)).'?valueInputOption=RAW';

            $this->requestPut($token, $url, ['majorDimension' => 'ROWS', 'values' => [$values]]);
        }
    }

    private function ensureTabWithHeader(
        string $token,
        string $spreadsheetId,
        string $tabName,
        bool $forceRefresh = false
    ): void {
        $cacheKey = $this->tabListCacheKey($spreadsheetId);

        if (! $forceRefresh) {
            $cachedTabs = Cache::get($cacheKey);
            if (is_array($cachedTabs) && in_array($tabName, $cachedTabs, true)) {
                return;
            }
        }

        $metaResponse = $this->requestGet(
            $token,
            self::SHEETS_API_BASE.'/'.rawurlencode($spreadsheetId),
            ['fields' => 'sheets.properties.title']
        );

        $existingTabs = [];
        $sheets = $metaResponse->json('sheets');
        if (is_array($sheets)) {
            foreach ($sheets as $sheet) {
                $title = (string) ($sheet['properties']['title'] ?? '');
                if ($title !== '') {
                    $existingTabs[] = $title;
                }
            }
        }

        if (in_array($tabName, $existingTabs, true)) {
            Cache::put($cacheKey, $existingTabs, now()->addMinutes(10));

            return;
        }

        $createResponse = $this->requestPost(
            $token,
            self::SHEETS_API_BASE.'/'.rawurlencode($spreadsheetId).':batchUpdate',
            [
                'requests' => [
                    [
                        'addSheet' => [
                            'properties' => [
                                'title' => $tabName,
                                'gridProperties' => [
                                    'frozenRowCount' => 1,
                                ],
                            ],
                        ],
                    ],
                ],
            ]
        );

        $sheetId = $createResponse->json('replies.0.addSheet.properties.sheetId');

        $this->writeHeaderRow($token, $spreadsheetId, $tabName);

        if (is_int($sheetId)) {
            try {
                $this->requestPost(
                    $token,
                    self::SHEETS_API_BASE.'/'.rawurlencode($spreadsheetId).':batchUpdate',
                    [
                        'requests' => [
                            [
                                'repeatCell' => [
                                    'range' => [
                                        'sheetId' => $sheetId,
                                        'startRowIndex' => 0,
                                        'endRowIndex' => 1,
                                        'startColumnIndex' => 0,
                                        'endColumnIndex' => count(self::HEADERS),
                                    ],
                                    'cell' => [
                                        'userEnteredFormat' => [
                                            'backgroundColor' => [
                                                'red' => round(7 / 255, 4),
                                                'green' => round(42 / 255, 4),
                                                'blue' => round(71 / 255, 4),
                                            ],
                                            'textFormat' => [
                                                'bold' => true,
                                                'foregroundColor' => [
                                                    'red' => 1,
                                                    'green' => 1,
                                                    'blue' => 1,
                                                ],
                                            ],
                                        ],
                                    ],
                                    'fields' => 'userEnteredFormat(backgroundColor,textFormat)',
                                ],
                            ],
                        ],
                    ]
                );
            } catch (\Throwable) {
                // Header styling is non-critical; data rows can still be appended cleanly.
            }
        }

        $existingTabs[] = $tabName;
        Cache::put($cacheKey, $existingTabs, now()->addMinutes(10));
    }

    private function writeHeaderRow(string $token, string $spreadsheetId, string $tabName): void
    {
        $range = $this->formatA1Range($tabName, 'A1:W1');
        $url = self::SHEETS_API_BASE.'/'.rawurlencode($spreadsheetId).'/values/'.rawurlencode($range).'?valueInputOption=RAW';

        $this->requestPut($token, $url, [
            'range' => $range,
            'majorDimension' => 'ROWS',
            'values' => [self::HEADERS],
        ]);
    }

    /**
     * Column A of the tab, header included, so index 0 is row 1.
     *
     * @return list<string>
     */
    private function readOrderTags(string $token, string $spreadsheetId, string $tabName): array
    {
        $range = $this->formatA1Range($tabName, 'A:A');
        $response = $this->requestGet(
            $token,
            self::SHEETS_API_BASE.'/'.rawurlencode($spreadsheetId).'/values/'.rawurlencode($range)
        );

        $values = $response->json('values');
        if (! is_array($values) || $values === []) {
            $this->writeHeaderRow($token, $spreadsheetId, $tabName);

            return [];
        }

        return array_map(
            static fn (mixed $row): string => is_array($row) ? trim((string) ($row[0] ?? '')) : '',
            array_values($values),
        );
    }

    /**
     * @param  list<string>  $row
     */
    private function appendRow(
        string $token,
        string $spreadsheetId,
        string $tabName,
        array $row,
        bool $isFirstRow
    ): string {
        $range = $this->formatA1Range($tabName, 'A:W');
        // An inserted row copies the format of the row above it. Under the header that would paint
        // every order in the header colors, so the first order fills the empty row 2 instead.
        $insertOption = $isFirstRow ? 'OVERWRITE' : 'INSERT_ROWS';
        $url = self::SHEETS_API_BASE.'/'.rawurlencode($spreadsheetId).'/values/'.rawurlencode($range).':append'
            .'?valueInputOption=RAW&insertDataOption='.$insertOption;

        $response = $this->requestPost($token, $url, [
            'majorDimension' => 'ROWS',
            'values' => [$row],
        ]);

        return (string) ($response->json('updates.updatedRange') ?? $this->formatA1Range($tabName, 'A:W'));
    }

    /**
     * Execute a Google Sheets API action and retry once with a fresh OAuth2 token if HTTP 401 occurs.
     *
     * @template T
     *
     * @param  callable(string): T  $callback
     * @return T
     */
    private function withTokenRetry(callable $callback): mixed
    {
        $token = $this->getAccessToken();

        try {
            return $callback($token);
        } catch (GoogleSheetsException $e) {
            if ($e->httpStatus !== 401) {
                throw $e;
            }

            $this->forgetCachedAccessToken();
            $freshToken = $this->getAccessToken(forceRefresh: true);

            return $callback($freshToken);
        }
    }

    private function forgetCachedAccessToken(): void
    {
        if ($this->activeTokenCacheKey !== null) {
            Cache::forget($this->activeTokenCacheKey);
        }
    }

    private function getAccessToken(bool $forceRefresh = false): string
    {
        $credentials = $this->loadCredentials();
        $clientEmail = $credentials['client_email'];
        $privateKey = $credentials['private_key'];
        $tokenUri = $credentials['token_uri'];

        $cacheKey = 'gsheet-oauth-token:'.sha1($clientEmail.'|'.$tokenUri);
        $this->activeTokenCacheKey = $cacheKey;

        if (! $forceRefresh) {
            $cached = Cache::get($cacheKey);
            if (is_string($cached) && $cached !== '') {
                return $cached;
            }
        }

        $now = time();
        $headerJson = json_encode(['alg' => 'RS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR);
        $claimsJson = json_encode([
            'iss' => $clientEmail,
            'scope' => self::SHEETS_SCOPE,
            'aud' => $tokenUri,
            'iat' => $now,
            'exp' => $now + 3600,
        ], JSON_THROW_ON_ERROR);

        $signingInput = $this->base64UrlEncode($headerJson).'.'.$this->base64UrlEncode($claimsJson);
        $signature = '';
        $signed = @openssl_sign($signingInput, $signature, $privateKey, OPENSSL_ALGO_SHA256);

        if (! $signed || $signature === '') {
            throw new GoogleSheetsException('Private key Service Account Google tidak valid untuk tanda tangan RS256.', permanent: true);
        }

        $jwt = $signingInput.'.'.$this->base64UrlEncode($signature);

        try {
            $response = Http::timeout($this->timeout())
                ->connectTimeout(min($this->timeout(), 5))
                ->withoutRedirecting()
                ->asForm()
                ->post($tokenUri, [
                    'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                    'assertion' => $jwt,
                ]);
        } catch (ConnectionException $e) {
            throw new GoogleSheetsException('Gagal menghubungi Google OAuth2 server: '.$e->getMessage(), permanent: false, previous: $e);
        }

        if (! $response->successful()) {
            $status = $response->status();
            $permanent = $status >= 400 && $status < 500 && $status !== 429;
            $errorDetail = (string) ($response->json('error_description') ?? $response->json('error') ?? $response->body());

            throw new GoogleSheetsException(
                "Autentikasi Google Service Account gagal (HTTP {$status}): ".trim($errorDetail),
                permanent: $permanent,
                httpStatus: $status
            );
        }

        $accessToken = trim((string) ($response->json('access_token') ?? ''));
        if ($accessToken === '') {
            throw new GoogleSheetsException('Google OAuth2 tidak mengembalikan access_token.', permanent: false, httpStatus: $response->status());
        }

        $expiresIn = max(60, min(3000, ((int) ($response->json('expires_in') ?? 3600)) - 300));
        Cache::put($cacheKey, $accessToken, now()->addSeconds($expiresIn));

        return $accessToken;
    }

    /**
     * @return array{client_email: string, private_key: string, token_uri: string}
     */
    private function loadCredentials(): array
    {
        $configuredPath = trim((string) config('services.google_sheets.credentials_path', ''));
        if ($configuredPath === '') {
            throw new GoogleSheetsException('GOOGLE_SHEETS_CREDENTIALS_PATH belum dikonfigurasi.', permanent: true);
        }

        $resolvedPath = $this->resolveCredentialsPath($configuredPath);
        if (! is_file($resolvedPath) || ! is_readable($resolvedPath)) {
            throw new GoogleSheetsException("File kredensial Google Service Account tidak ditemukan: {$configuredPath}", permanent: true);
        }

        $raw = file_get_contents($resolvedPath);
        if ($raw === false || trim($raw) === '') {
            throw new GoogleSheetsException('File kredensial Google Service Account kosong atau tidak dapat dibaca.', permanent: true);
        }

        $decoded = json_decode($raw, true);
        if (! is_array($decoded)) {
            throw new GoogleSheetsException('Format JSON kredensial Google Service Account tidak valid.', permanent: true);
        }

        $clientEmail = trim((string) ($decoded['client_email'] ?? ''));
        $privateKey = (string) ($decoded['private_key'] ?? '');
        $tokenUri = trim((string) ($decoded['token_uri'] ?? self::DEFAULT_TOKEN_URI));
        $tokenUri = $tokenUri !== '' ? $tokenUri : self::DEFAULT_TOKEN_URI;

        if ($clientEmail === '' || trim($privateKey) === '') {
            throw new GoogleSheetsException('File JSON Service Account harus berisi client_email dan private_key.', permanent: true);
        }

        $parsedTokenUri = parse_url($tokenUri);
        $tokenScheme = strtolower((string) ($parsedTokenUri['scheme'] ?? ''));
        $tokenHost = strtolower((string) ($parsedTokenUri['host'] ?? ''));

        if ($tokenScheme !== 'https' || ! in_array($tokenHost, self::ALLOWED_TOKEN_HOSTS, true)) {
            throw new GoogleSheetsException('URL token_uri pada file Service Account harus memakai HTTPS domain resmi Google OAuth2.', permanent: true);
        }

        return [
            'client_email' => $clientEmail,
            'private_key' => $privateKey,
            'token_uri' => $tokenUri,
        ];
    }

    private function resolveCredentialsPath(string $path): string
    {
        if (str_starts_with($path, '/') || preg_match('/^[A-Za-z]:[\\\\\/]/', $path) === 1) {
            return $path;
        }

        return base_path($path);
    }

    /**
     * @param  array<string, mixed>  $query
     */
    private function requestGet(string $token, string $url, array $query = []): Response
    {
        try {
            $response = Http::withToken($token)
                ->timeout($this->timeout())
                ->connectTimeout(min($this->timeout(), 5))
                ->withoutRedirecting()
                ->get($url, $query);
        } catch (ConnectionException $e) {
            throw new GoogleSheetsException('Koneksi ke Google Sheets API gagal: '.$e->getMessage(), permanent: false, previous: $e);
        }

        return $this->ensureSuccess($response);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function requestPost(string $token, string $url, array $payload): Response
    {
        try {
            $response = Http::withToken($token)
                ->timeout($this->timeout())
                ->connectTimeout(min($this->timeout(), 5))
                ->withoutRedirecting()
                ->acceptJson()
                ->post($url, $payload);
        } catch (ConnectionException $e) {
            throw new GoogleSheetsException('Koneksi ke Google Sheets API gagal: '.$e->getMessage(), permanent: false, previous: $e);
        }

        return $this->ensureSuccess($response);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function requestPut(string $token, string $url, array $payload): Response
    {
        try {
            $response = Http::withToken($token)
                ->timeout($this->timeout())
                ->connectTimeout(min($this->timeout(), 5))
                ->withoutRedirecting()
                ->acceptJson()
                ->put($url, $payload);
        } catch (ConnectionException $e) {
            throw new GoogleSheetsException('Koneksi ke Google Sheets API gagal: '.$e->getMessage(), permanent: false, previous: $e);
        }

        return $this->ensureSuccess($response);
    }

    private function ensureSuccess(Response $response): Response
    {
        if ($response->successful()) {
            return $response;
        }

        $status = $response->status();
        if ($status === 401) {
            $this->forgetCachedAccessToken();
        }

        $permanent = $status >= 400 && $status < 500 && $status !== 429;
        $apiMessage = (string) ($response->json('error.message') ?? $response->body());

        if ($status === 403) {
            $apiMessage = 'Akses ditolak (403). Pastikan Google Sheet sudah di-Share sebagai Editor ke email Service Account. Detail: '.$apiMessage;
        } elseif ($status === 404) {
            $apiMessage = 'Spreadsheet tidak ditemukan (404). Periksa GOOGLE_SHEETS_SPREADSHEET_ID. Detail: '.$apiMessage;
        }

        throw new GoogleSheetsException(trim($apiMessage), permanent: $permanent, httpStatus: $status);
    }

    private function formatA1Range(string $tabName, string $cells): string
    {
        $escaped = str_replace("'", "''", $tabName);

        return "'{$escaped}'!{$cells}";
    }

    private function tabListCacheKey(string $spreadsheetId): string
    {
        return 'gsheet-tabs:'.sha1($spreadsheetId);
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private function timeout(): int
    {
        return max(3, (int) config('services.google_sheets.timeout', 15));
    }
}
