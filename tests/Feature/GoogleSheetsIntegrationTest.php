<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Jobs\SyncPsbOrderToGoogleSheetJob;
use App\Models\Odp;
use App\Models\Paket;
use App\Models\PsbOrder;
use App\Models\Router;
use App\Models\Sale;
use App\Models\User;
use App\Services\GoogleSheetsClient;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Tests\TestCase;

class GoogleSheetsIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private ?string $tempCredentialsFile = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Cache::flush();

        $this->tempCredentialsFile = $this->createTempServiceAccountFile();
        Config::set('services.google_sheets.enabled', true);
        Config::set('services.google_sheets.spreadsheet_id', 'spreadsheet-test-123');
        Config::set('services.google_sheets.credentials_path', $this->tempCredentialsFile);
        Config::set('services.google_sheets.tab_strategy', 'prefix');
        Config::set('services.google_sheets.all_tab', 'ALL_PSB');
        Config::set('services.google_sheets.rekap_tab', 'REKAP_SALES');
        Config::set('services.google_sheets.date_tab', 'DATA_PER_TANGGAL');
    }

    protected function tearDown(): void
    {
        if ($this->tempCredentialsFile !== null && is_file($this->tempCredentialsFile)) {
            @unlink($this->tempCredentialsFile);
        }

        parent::tearDown();
    }

    private function createTempServiceAccountFile(): string
    {
        $opensslConfig = $this->locateOpensslConfig();
        $keyOptions = [
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ];
        if ($opensslConfig !== null) {
            $keyOptions['config'] = $opensslConfig;
        }

        $resource = openssl_pkey_new($keyOptions);
        $this->assertNotFalse($resource, 'OpenSSL gagal membuat RSA key sementara untuk pengujian.');

        $privateKeyPem = '';
        $exported = openssl_pkey_export($resource, $privateKeyPem, null, $opensslConfig !== null ? ['config' => $opensslConfig] : []);
        $this->assertTrue($exported);

        $path = tempnam(sys_get_temp_dir(), 'psb_gsheet_sa_');
        $this->assertIsString($path);

        file_put_contents($path, json_encode([
            'type' => 'service_account',
            'client_email' => 'form-psb-sync@test-project.iam.gserviceaccount.com',
            'private_key' => $privateKeyPem,
            'token_uri' => 'https://oauth2.googleapis.com/token',
        ], JSON_THROW_ON_ERROR));

        return $path;
    }

    private function locateOpensslConfig(): ?string
    {
        $candidates = array_filter([
            getenv('OPENSSL_CONF') ?: null,
            dirname(PHP_BINARY).'\\extras\\ssl\\openssl.cnf',
            dirname(PHP_BINARY).'/extras/ssl/openssl.cnf',
        ]);

        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    private function createSampleOrder(Odp $odp, string $tipe, string $hasilPoeIp, string $deviceId, ?string $queueName = null): PsbOrder
    {
        $user = User::where('username', 'andri')->firstOrFail();
        $paket = Paket::where('nama_paket', '10mbps')->firstOrFail();
        $sale = Sale::where('kode_sales_ip', 'KD')->firstOrFail();
        $router = Router::where('is_pppoe_server', $tipe === 'pppoe')->firstOrFail();

        return PsbOrder::create([
            'user_id' => $user->id,
            'nama_pelanggan' => 'Pelanggan Sheet Uji',
            'alamat' => 'Jl. Merdeka No. 10',
            'shareloc' => 'https://www.google.com/maps?q=-6.200,106.816',
            'no_tlp' => '081234567890',
            'odp_id' => $odp->id,
            'port' => 5,
            'paket_id' => $paket->id,
            'mac_address' => $deviceId,
            'brand_router' => 'ZTE F609',
            'jarak_kabel' => '100m',
            'signal_odp' => '-17.1 dBm',
            'signal_ont' => '-18.4 dBm',
            'sales_id' => $sale->id,
            'nama_teknisi' => 'andri&nopal',
            'foto_mac_ont' => 'psb-photos/1.jpg',
            'foto_odp' => 'psb-photos/2.jpg',
            'foto_kertas_registrasi' => 'psb-photos/3.jpg',
            'foto_ktp_pelanggan' => 'psb-photos/4.jpg',
            'foto_rumah_pelanggan' => 'psb-photos/5.jpg',
            'tipe_koneksi' => $tipe,
            'hasil_poe_ip' => $hasilPoeIp,
            'provisioned_router_id' => $router->id,
            'queue_name' => $queueName,
            'status_sync' => 'success',
            'gsheet_status' => PsbOrder::GSHEET_STATUS_PENDING,
        ]);
    }

    public function test_prefix_tab_resolution_sanitization_and_odp_overrides(): void
    {
        $client = app(GoogleSheetsClient::class);

        $this->assertSame('ODP K', GoogleSheetsClient::extractOdpPrefixTabName('K04 C'));
        $this->assertSame('ODP U', GoogleSheetsClient::extractOdpPrefixTabName('U15 B'));
        $this->assertSame('ODP AX', GoogleSheetsClient::extractOdpPrefixTabName('AX14'));
        $this->assertSame('ODP GSMA', GoogleSheetsClient::extractOdpPrefixTabName('GSMA-01'));
        $this->assertSame('ODP L', GoogleSheetsClient::extractOdpPrefixTabName('ODP L5'));
        $this->assertSame('ODP- A-B-1-', GoogleSheetsClient::sanitizeSheetTitle('ODP: A/B*1?'));

        $odp = Odp::where('nama_odp', 'U')->firstOrFail();
        $this->assertSame('ODP U', $client->resolveTargetTabName($odp));
        $this->assertSame('spreadsheet-test-123', $client->resolveTargetSpreadsheetId($odp));

        $odp->update([
            'google_sheet_tab_name' => 'ODP-U-KHUSUS',
            'google_spreadsheet_id' => 'custom-sheet-999',
        ]);

        $this->assertSame('ODP-U-KHUSUS', $client->resolveTargetTabName($odp->fresh()));
        $this->assertSame('custom-sheet-999', $client->resolveTargetSpreadsheetId($odp->fresh()));
    }

    public function test_pppoe_and_static_ip_orders_auto_create_tabs_and_append_23_columns(): void
    {
        $createdTabs = [];
        $appendedPayloads = [];
        $rekapBatchRequests = [];

        Http::fake(function ($request) use (&$createdTabs, &$appendedPayloads, &$rekapBatchRequests) {
            $url = $request->url();

            if (str_contains($url, 'oauth2.googleapis.com/token')) {
                return Http::response(['access_token' => 'fake-access-token', 'expires_in' => 3600], 200);
            }

            if ($request->method() === 'GET' && str_contains($url, 'fields=')) {
                $sheets = [];
                foreach ($createdTabs as $idx => $t) {
                    $sheets[] = ['properties' => ['sheetId' => $idx + 1, 'title' => $t]];
                }

                return Http::response(['properties' => ['locale' => 'in_ID'], 'sheets' => $sheets], 200);
            }

            if ($request->method() === 'POST' && str_contains($url, ':batchUpdate')) {
                $reqs = $request->data()['requests'] ?? [];
                if (isset($reqs[0]['addSheet']['properties']['title'])) {
                    $title = (string) $reqs[0]['addSheet']['properties']['title'];
                    $createdTabs[] = $title;

                    return Http::response([
                        'replies' => [['addSheet' => ['properties' => ['sheetId' => count($createdTabs), 'title' => $title]]]],
                    ], 200);
                }
                if (isset($reqs[0]['updateCells'])) {
                    $rekapBatchRequests[] = $reqs;
                }

                return Http::response(['replies' => []], 200);
            }

            if ($request->method() === 'PUT' && str_contains($url, '/values/')) {
                return Http::response(['updatedCells' => 23], 200);
            }

            if ($request->method() === 'GET' && str_contains($url, '/values/')) {
                $tab = strstr(rawurldecode(basename((string) parse_url($url, PHP_URL_PATH))), '!', true);
                $rows = array_filter($appendedPayloads, fn (array $payload): bool => $payload['tab'] === $tab);

                return Http::response(['values' => [['Order ID'], ...array_map(fn (array $payload): array => [$payload['row'][0]], array_values($rows))]], 200);
            }

            if ($request->method() === 'POST' && str_contains($url, ':append')) {
                $appendedPayloads[] = [
                    'tab' => strstr(rawurldecode(basename((string) parse_url($url, PHP_URL_PATH))), '!', true),
                    'url' => $url,
                    'row' => $request->data()['values'][0] ?? [],
                ];

                return Http::response(['updates' => ['updatedRange' => "'ODP U'!A2:W2"]], 200);
            }

            return Http::response([], 404);
        });

        $upgradedOdp = Odp::where('nama_odp', 'U')->firstOrFail();
        $pppoeOrder = $this->createSampleOrder($upgradedOdp, 'pppoe', '12_01_17_00768_PELANGGAN', 'ZTEGC1234567');
        $pppoeOrder->update(['odp_label' => 'U15B']);
        (new SyncPsbOrderToGoogleSheetJob($pppoeOrder->id))->handle(app(GoogleSheetsClient::class));

        $pppoeOrder->refresh();
        $this->assertSame(PsbOrder::GSHEET_STATUS_SUCCESS, $pppoeOrder->gsheet_status);
        $this->assertSame('ODP U', $pppoeOrder->gsheet_tab_name);
        $this->assertContains('ALL_PSB', $createdTabs);
        $this->assertContains('REKAP_SALES', $createdTabs);
        $this->assertContains('ODP U', $createdTabs);
        $this->assertContains('DATA_PER_TANGGAL', $createdTabs);
        $this->assertCount(2, $rekapBatchRequests);
        $this->assertCount(2, $appendedPayloads);

        $pppoeRow = $appendedPayloads[1]['row'];
        $this->assertCount(23, $pppoeRow);
        $this->assertSame("PSB #{$pppoeOrder->id}", $pppoeRow[0]);
        $this->assertSame('U15B', $pppoeRow[2]);
        $this->assertSame('PPPoE', $pppoeRow[4]);
        $this->assertSame('12_01_17_00768_PELANGGAN', $pppoeRow[5]);
        $this->assertSame('-', $pppoeRow[6]);
        $this->assertSame('ZTEGC1234567', $pppoeRow[13]);
        $this->assertSame('-', $pppoeRow[14]);

        $staticOdp = Odp::where('nama_odp', 'GSMA')->firstOrFail();
        $staticOrder = $this->createSampleOrder($staticOdp, 'static_ip', '172.16.51.247', '14:79:F3:9E:31:5B', 'KD-51247-PELANGGAN');
        (new SyncPsbOrderToGoogleSheetJob($staticOrder->id))->handle(app(GoogleSheetsClient::class));

        $staticOrder->refresh();
        $this->assertSame(PsbOrder::GSHEET_STATUS_SUCCESS, $staticOrder->gsheet_status);
        $this->assertSame('ODP GSMA', $staticOrder->gsheet_tab_name);
        $this->assertContains('ODP GSMA', $createdTabs);

        $staticRow = $appendedPayloads[3]['row'];
        $this->assertCount(23, $staticRow);
        $this->assertSame('Static IP', $staticRow[4]);
        $this->assertSame('172.16.51.247', $staticRow[5]);
        $this->assertSame('KD-51247-PELANGGAN', $staticRow[6]);
        $this->assertSame('-', $staticRow[13]);
        $this->assertSame('14:79:F3:9E:31:5B', $staticRow[14]);

        // Only the first order of a tab skips row insertion, so orders never copy the header colors.
        $this->assertSame(
            ['OVERWRITE', 'OVERWRITE', 'INSERT_ROWS', 'OVERWRITE'],
            array_map(fn (array $payload): string => substr((string) strstr($payload['url'], 'insertDataOption='), 17), $appendedPayloads),
        );
    }

    public function test_idempotency_skips_duplicate_append_when_order_tag_already_exists(): void
    {
        $odp = Odp::where('nama_odp', 'U')->firstOrFail();
        $order = $this->createSampleOrder($odp, 'pppoe', '12_01_17_00770_IDEM', 'HWTC1A2B3C4D');
        $appendCount = 0;

        Http::fake(function ($request) use ($order, &$appendCount) {
            $url = $request->url();

            if (str_contains($url, 'oauth2.googleapis.com/token')) {
                return Http::response(['access_token' => 'fake-access-token', 'expires_in' => 3600], 200);
            }

            if ($request->method() === 'GET' && str_contains($url, 'fields=')) {
                return Http::response([
                    'properties' => ['locale' => 'in_ID'],
                    'sheets' => [
                        ['properties' => ['sheetId' => 1, 'title' => 'ALL_PSB']],
                        ['properties' => ['sheetId' => 2, 'title' => 'REKAP_SALES']],
                        ['properties' => ['sheetId' => 3, 'title' => 'ODP U']],
                        ['properties' => ['sheetId' => 4, 'title' => 'DATA_PER_TANGGAL']],
                    ],
                ], 200);
            }

            if ($request->method() === 'GET' && str_contains($url, '/values/')) {
                return Http::response([
                    'values' => [
                        ['Order ID'],
                        ["PSB #{$order->id}"],
                    ],
                ], 200);
            }

            if (str_contains($url, ':append')) {
                $appendCount++;

                return Http::response(['updates' => ['updatedRange' => "'ODP U'!A3:W3"]], 200);
            }

            return Http::response([], 404);
        });

        (new SyncPsbOrderToGoogleSheetJob($order->id))->handle(app(GoogleSheetsClient::class));

        $order->refresh();
        $this->assertSame(0, $appendCount);
        $this->assertSame(PsbOrder::GSHEET_STATUS_SUCCESS, $order->gsheet_status);
        $this->assertSame("'ODP U'!A2:W2", $order->gsheet_row_range);
    }

    public function test_replaced_ont_updates_only_the_ont_cells_of_the_existing_row(): void
    {
        $odp = Odp::where('nama_odp', 'U')->firstOrFail();
        $order = $this->createSampleOrder($odp, 'pppoe', '12_01_17_00770_GANTI', 'HWTC00000002');
        $order->ontReplacements()->create([
            'old_identifier' => 'HWTC00000001',
            'new_identifier' => 'HWTC00000002',
            'new_brand' => 'ZTE F609',
            'new_signal_ont' => '-18.4 dBm',
            'new_photo' => 'psb-photos/1.jpg',
        ]);
        $written = [];

        Http::fake(function ($request) use ($order, &$written) {
            $url = rawurldecode($request->url());

            if (str_contains($url, 'oauth2.googleapis.com/token')) {
                return Http::response(['access_token' => 'fake-access-token', 'expires_in' => 3600], 200);
            }

            if ($request->method() === 'GET' && str_contains($url, 'fields=')) {
                return Http::response([
                    'properties' => ['locale' => 'in_ID'],
                    'sheets' => [
                        ['properties' => ['sheetId' => 1, 'title' => 'ALL_PSB']],
                        ['properties' => ['sheetId' => 2, 'title' => 'REKAP_SALES']],
                        ['properties' => ['sheetId' => 3, 'title' => 'ODP U']],
                        ['properties' => ['sheetId' => 4, 'title' => 'DATA_PER_TANGGAL']],
                    ],
                ], 200);
            }

            if ($request->method() === 'GET' && str_contains($url, '/values/')) {
                return Http::response(['values' => [['Order ID'], ['PSB #0'], ["PSB #{$order->id}"]]], 200);
            }

            if ($request->method() === 'PUT') {
                $written[explode('?', explode('/values/', $url)[1])[0]] = $request->data()['values'];

                return Http::response([], 200);
            }

            return Http::response([], 404);
        });

        (new SyncPsbOrderToGoogleSheetJob($order->id))->handle(app(GoogleSheetsClient::class));

        $device = [['HWTC00000002', '-', 'ZTE F609']];
        $signal = [['-18.4 dBm']];
        $this->assertSame([
            "'ALL_PSB'!N3:P3" => $device,
            "'ALL_PSB'!S3" => $signal,
            "'ODP U'!N3:P3" => $device,
            "'ODP U'!S3" => $signal,
        ], $written);
        $this->assertSame(PsbOrder::GSHEET_STATUS_SUCCESS, $order->refresh()->gsheet_status);
    }

    public function test_job_retries_on_transient_429_and_marks_403_permanent_failure(): void
    {
        $odp = Odp::where('nama_odp', 'U')->firstOrFail();
        $order429 = $this->createSampleOrder($odp, 'pppoe', '12_01_17_00771_RETRY', 'ZTEGC4290001');

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'tok', 'expires_in' => 3600], 200),
            'https://sheets.googleapis.com/*' => Http::sequence()
                ->push(['error' => ['message' => 'Rate limit exceeded']], 429)
                ->push(['error' => ['message' => 'The caller does not have permission']], 403),
        ]);

        $threw429 = false;
        try {
            (new SyncPsbOrderToGoogleSheetJob($order429->id))->handle(app(GoogleSheetsClient::class));
        } catch (RuntimeException) {
            $threw429 = true;
        }
        $this->assertTrue($threw429);
        $this->assertSame(PsbOrder::GSHEET_STATUS_FAILED, $order429->fresh()->gsheet_status);

        $order403 = $this->createSampleOrder($odp, 'pppoe', '12_01_17_00772_PERM', 'ZTEGC4030001');
        (new SyncPsbOrderToGoogleSheetJob($order403->id))->handle(app(GoogleSheetsClient::class));

        $order403->refresh();
        $this->assertSame(PsbOrder::GSHEET_STATUS_FAILED, $order403->gsheet_status);
        $this->assertStringContainsString('Share sebagai Editor', (string) $order403->gsheet_error_log);
    }

    public function test_admin_noc_can_test_connection_retry_sheet_and_run_cli_commands(): void
    {
        Queue::fake();

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'tok', 'expires_in' => 3600], 200),
            'https://sheets.googleapis.com/*' => Http::response([
                'properties' => ['title' => 'DATA CLIENT PSB'],
                'sheets' => [
                    ['properties' => ['title' => 'ALL_PSB']],
                    ['properties' => ['title' => 'ODP U']],
                ],
            ], 200),
        ]);

        $admin = User::where('username', 'admin')->firstOrFail();
        $odp = Odp::where('nama_odp', 'U')->firstOrFail();

        $this->actingAs($admin)
            ->post(route('admin.odps.test-gsheet'))
            ->assertRedirect()
            ->assertSessionHas('success');

        $failedOrder = $this->createSampleOrder($odp, 'pppoe', '12_01_17_00773_MANUAL', 'ZTEGC7730001');
        $failedOrder->update(['gsheet_status' => PsbOrder::GSHEET_STATUS_FAILED]);

        $this->actingAs($admin)
            ->post(route('admin.orders.retry-gsheet', $failedOrder))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(PsbOrder::GSHEET_STATUS_PENDING, $failedOrder->fresh()->gsheet_status);
        Queue::assertPushed(SyncPsbOrderToGoogleSheetJob::class, 1);

        $this->artisan('gsheets:test')->assertExitCode(0);

        $failedOrder->refresh()->update(['gsheet_status' => PsbOrder::GSHEET_STATUS_FAILED]);
        $this->artisan('gsheets:retry-failed')->assertExitCode(0);
        Queue::assertPushed(SyncPsbOrderToGoogleSheetJob::class, 2);

        $skippedOrder = $this->createSampleOrder($odp, 'pppoe', '12_01_17_00774_BACKFILL', 'ZTEGC7740001');
        $skippedOrder->update(['gsheet_status' => PsbOrder::GSHEET_STATUS_SKIPPED]);
        $this->artisan('gsheets:backfill', ['--limit' => 10, '--delay' => 0])->assertExitCode(0);
        Queue::assertPushed(SyncPsbOrderToGoogleSheetJob::class, 3);
    }

    public function test_setup_rekap_sales_tab_command_creates_and_rebuilds_canonical_formulas(): void
    {
        $updateCellsCount = 0;
        $capturedFormulaJson = '';

        $this->assertSame(';', GoogleSheetsClient::formulaArgSeparator('in_ID'));
        $this->assertSame(';', GoogleSheetsClient::formulaArgSeparator('id_ID'));
        $this->assertSame(',', GoogleSheetsClient::formulaArgSeparator('en_US'));

        Http::fake(function ($request) use (&$updateCellsCount, &$capturedFormulaJson) {
            $url = $request->url();

            if (str_contains($url, 'oauth2.googleapis.com/token')) {
                return Http::response(['access_token' => 'tok', 'expires_in' => 3600], 200);
            }

            if ($request->method() === 'GET' && str_contains($url, 'fields=')) {
                return Http::response([
                    'properties' => ['locale' => 'in_ID'],
                    'sheets' => [
                        ['properties' => ['sheetId' => 0, 'title' => 'ALL_PSB']],
                        ['properties' => ['sheetId' => 77, 'title' => 'REKAP_SALES']],
                        ['properties' => ['sheetId' => 78, 'title' => 'DATA_PER_TANGGAL']],
                    ],
                ], 200);
            }

            if ($request->method() === 'POST' && str_contains($url, ':batchUpdate')) {
                $reqs = $request->data()['requests'] ?? [];
                if (isset($reqs[0]['updateCells'])) {
                    $updateCellsCount++;
                    if ($reqs[0]['updateCells']['start']['sheetId'] === 77) {
                        $capturedFormulaJson = json_encode($reqs[0]['updateCells'], JSON_UNESCAPED_SLASHES) ?: '';
                    }
                }

                return Http::response(['replies' => []], 200);
            }

            return Http::response([], 404);
        });

        // Without --rebuild, existing REKAP_SALES tab is left untouched.
        $this->artisan('gsheets:setup-rekap')->assertExitCode(0);
        $this->assertSame(0, $updateCellsCount);

        // With --rebuild on in_ID locale, semicolon-separated formulas for Sales, Non-Sales, and monthly breakdown are written.
        $this->artisan('gsheets:setup-rekap', ['--rebuild' => true])->assertExitCode(0);
        $this->assertSame(2, $updateCellsCount);
        $formulas = collect(json_decode($capturedFormulaJson, true)['rows'])
            ->flatMap(fn (array $row): array => $row['values'])
            ->pluck('userEnteredValue.formulaValue')
            ->filter();
        $this->assertContains('=COUNTA(INDIRECT("\'ALL_PSB\'!A2:A"))', $formulas);
        // The date filter covers G2 (from) through I2 (to), inclusive: 9 summary cells, 3 per-sales columns, and the daily table.
        $this->assertContains('=DATE(YEAR(TODAY());MONTH(TODAY());1)', $formulas);
        $this->assertContains('=TODAY()', $formulas);
        $this->assertCount(13, $formulas->filter(
            fn (string $formula): bool => str_contains($formula, '>=IF($G$2="";"";') && str_contains($formula, '<=IF($I$2="";"9999-12-31";')
        ));
        // The daily table starts at O10 (15th cell), under its own headers.
        $rows = json_decode($capturedFormulaJson, true)['rows'];
        $this->assertSame('RINCIAN PER HARI (PERIODE TERPILIH)', $rows[7]['values'][14]['userEnteredValue']['stringValue']);
        $this->assertSame('Tanggal', $rows[8]['values'][14]['userEnteredValue']['stringValue']);
        $this->assertStringContainsString('group by Col1, Col2', $rows[9]['values'][14]['userEnteredValue']['formulaValue']);
        // Every ALL_PSB range must be pinned: appended rows shift plain references past the data.
        foreach ($formulas as $formula) {
            $this->assertStringNotContainsString('ALL_PSB', preg_replace('/INDIRECT\("\'ALL_PSB\'![A-Z]2:[A-Z]"\)/', '', $formula));
        }
        $this->assertStringContainsString('TANPA SALES', $capturedFormulaJson);
        $this->assertStringContainsString('MAP(A10:A250;LAMBDA', $capturedFormulaJson);
        $this->assertStringContainsString('MAP(H10:H120;LAMBDA', $capturedFormulaJson);
    }

    public function test_date_tab_lists_all_order_columns_for_the_selected_period(): void
    {
        $rows = GoogleSheetsClient::buildDateTabBatchRequests(78, 'ALL_PSB', 'in_ID')[0]['updateCells']['rows'];

        $this->assertSame(
            GoogleSheetsClient::HEADERS,
            array_map(fn (array $cell): string => $cell['userEnteredValue']['stringValue'], $rows[3]['values']),
        );

        $listFormula = $rows[4]['values'][0]['userEnteredValue']['formulaValue'];
        $this->assertStringStartsWith('=IFERROR(SORT(FILTER(INDIRECT("\'ALL_PSB\'!A2:W");', $listFormula);
        foreach ([$listFormula, $rows[1]['values'][5]['userEnteredValue']['formulaValue']] as $formula) {
            $this->assertStringContainsString('>=IF($B$2="";"";', $formula);
            $this->assertStringContainsString('<=IF($D$2="";"9999-12-31";', $formula);
        }
    }

    public function test_google_sheets_hardening_401_token_refresh_token_uri_guard_audit_log_and_dashboard_filter(): void
    {
        // H-1: Job timeout must allow cold multi-tab creation while staying below queue retry_after.
        $job = new SyncPsbOrderToGoogleSheetJob(1);
        $this->assertSame(90, $job->timeout);
        $this->assertLessThan((int) config('queue.connections.database.retry_after'), $job->timeout);

        // H-2: Stale cached OAuth2 token receiving 401 must be cleared and refreshed once automatically.
        $tokenRequests = 0;
        $metaAttempts = 0;
        Http::fake(function ($request) use (&$tokenRequests, &$metaAttempts) {
            $url = $request->url();

            if (str_contains($url, 'oauth2.googleapis.com/token')) {
                $tokenRequests++;

                return Http::response(['access_token' => "token-v{$tokenRequests}", 'expires_in' => 3600], 200);
            }

            if (str_contains($url, 'sheets.googleapis.com/v4/spreadsheets/')) {
                $metaAttempts++;
                if ($metaAttempts === 1) {
                    return Http::response(['error' => ['message' => 'Invalid Credentials']], 401);
                }

                return Http::response([
                    'properties' => ['title' => 'DATA CLIENT PSB'],
                    'sheets' => [['properties' => ['title' => 'ALL_PSB']]],
                ], 200);
            }

            return Http::response([], 404);
        });

        $testResult = app(GoogleSheetsClient::class)->testConnection();
        $this->assertTrue($testResult['ok']);
        $this->assertSame(2, $tokenRequests);
        $this->assertSame(2, $metaAttempts);

        // M-2: Non-Google token_uri in credentials JSON must be rejected as permanent error.
        $badPath = tempnam(sys_get_temp_dir(), 'psb_gsheet_bad_');
        $this->assertIsString($badPath);
        try {
            file_put_contents($badPath, json_encode([
                'client_email' => 'bot@example.iam.gserviceaccount.com',
                'private_key' => 'dummy-key',
                'token_uri' => 'https://evil.example/oauth/token',
            ], JSON_THROW_ON_ERROR));

            Config::set('services.google_sheets.credentials_path', $badPath);
            $badResult = app(GoogleSheetsClient::class)->testConnection();
            $this->assertFalse($badResult['ok']);
            $this->assertStringContainsString('domain resmi Google OAuth2', $badResult['message']);
        } finally {
            @unlink($badPath);
            Config::set('services.google_sheets.credentials_path', $this->tempCredentialsFile);
        }

        // M-3: Toggling ODP upgrade status records an entry to the audit log channel.
        $admin = User::where('username', 'admin')->firstOrFail();
        $odp = Odp::where('nama_odp', 'U')->firstOrFail();

        $auditLogger = Mockery::mock(LoggerInterface::class);
        $auditLogger->shouldReceive('info')
            ->once()
            ->with('odp.upgrade_toggled', Mockery::on(static fn (array $ctx): bool => ($ctx['odp_id'] ?? 0) === $odp->id));
        Log::shouldReceive('channel')->with('audit')->andReturn($auditLogger);

        $this->actingAs($admin)
            ->patch(route('admin.odps.toggle-upgrade', $odp))
            ->assertRedirect();

        // L-1: Dashboard filters orders by gsheet_status cleanly.
        $failedOrder = $this->createSampleOrder($odp, 'pppoe', '12_01_17_00780_FAIL', 'ZTEGC7800001');
        $failedOrder->update(['nama_pelanggan' => 'Pelanggan Sheet Gagal Unik', 'gsheet_status' => PsbOrder::GSHEET_STATUS_FAILED]);

        $okOrder = $this->createSampleOrder($odp, 'pppoe', '12_01_17_00781_OK', 'ZTEGC7810001');
        $okOrder->update(['nama_pelanggan' => 'Pelanggan Sheet Sukses Unik', 'gsheet_status' => PsbOrder::GSHEET_STATUS_SUCCESS]);

        $this->actingAs($admin)
            ->get(route('admin.dashboard', ['gsheet_status' => 'failed']))
            ->assertOk()
            ->assertSee('Pelanggan Sheet Gagal Unik')
            ->assertDontSee('Pelanggan Sheet Sukses Unik');
    }
}
