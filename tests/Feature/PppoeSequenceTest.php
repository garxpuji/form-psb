<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Odp;
use App\Models\Paket;
use App\Models\PsbOrder;
use App\Models\User;
use App\Services\MikrotikProvisionerService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use RouterOS\Interfaces\ClientInterface;
use RouterOS\Interfaces\QueryInterface;
use Tests\TestCase;

class PppoeSequenceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    /**
     * @return array<string, array{0: int, 1: list<string>, 2: int}>
     */
    public static function sequences(): array
    {
        return [
            'salah ketik di router diabaikan' => [2812, ['16_01_01_002812_BUDI', '16_01_02_0025674_VIRDANSYAH'], 2813],
            'nomor manual yang lebih baru tetap diikuti' => [2812, ['16_01_01_002815_BUDI'], 2816],
            'lompatan tepat di batas masih dihitung' => [2812, ['16_01_01_003812_BUDI'], 3813],
            'lompatan melewati batas diabaikan' => [2812, ['16_01_01_003813_BUDI'], 2813],
            'tanpa last seq memakai nomor router' => [0, ['16_01_01_002812_BUDI'], 2813],
            'kode odp lain tidak dihitung' => [2812, ['17_01_01_003317_BUDI'], 2813],
        ];
    }

    /**
     * @param  list<string>  $secretNames
     */
    #[DataProvider('sequences')]
    public function test_next_number_follows_router_except_for_far_jumps(int $lastSeq, array $secretNames, int $expected): void
    {
        $odp = $this->upgradedOdp('P', '16', $lastSeq);

        $username = $this->provision($odp, $secretNames);

        $this->assertMatchesRegularExpression(sprintf('/^16_01_\d{2}_%05d_/', $expected), $username);
        $this->assertSame($expected, $odp->fresh()->last_seq);
    }

    public function test_odps_with_the_same_code_share_the_highest_last_seq(): void
    {
        $odpM = $this->upgradedOdp('M', '13', 1258);
        $this->upgradedOdp('N', '13', 2500);

        // 2501 is far above M's own last_seq, but valid because N uses the same code.
        $this->assertMatchesRegularExpression('/^13_01_\d{2}_02502_/', $this->provision($odpM, ['13_01_01_002501_BUDI']));
        $this->assertSame(2502, $odpM->fresh()->last_seq);
    }

    private function upgradedOdp(string $name, string $code, int $lastSeq): Odp
    {
        return Odp::updateOrCreate(
            ['nama_odp' => $name],
            ['kode_odp' => $code, 'status_upgrade' => 'upgrade', 'last_seq' => $lastSeq],
        );
    }

    /**
     * @param  list<string>  $secretNames
     */
    private function provision(Odp $odp, array $secretNames): string
    {
        /** @var MikrotikProvisionerService&MockInterface $provisioner */
        $provisioner = Mockery::mock(MikrotikProvisionerService::class)->makePartial();
        $provisioner->shouldReceive('createClient')->once()->andReturn(Mockery::mock(ClientInterface::class));
        $provisioner->shouldReceive('queryAndRead')->twice()->andReturnUsing(
            fn (ClientInterface $client, QueryInterface $query): array => $query->getEndpoint() === '/ppp/secret/print'
                ? array_map(fn (string $name): array => ['name' => $name], $secretNames)
                : [],
        );

        return $provisioner->provisionOrder($this->createOrder($odp));
    }

    private function createOrder(Odp $odp): PsbOrder
    {
        return PsbOrder::create([
            'user_id' => User::where('username', 'andri')->firstOrFail()->id,
            'nama_pelanggan' => 'Uji Nomor',
            'alamat' => 'Jl. Uji 1',
            'shareloc' => '-6.2,106.8',
            'no_tlp' => '081200000000',
            'odp_id' => $odp->id,
            'port' => 1,
            'paket_id' => Paket::where('nama_paket', '10mbps')->firstOrFail()->id,
            'mac_address' => 'ZTEGC1234567',
            'brand_router' => 'ZTE',
            'jarak_kabel' => '50m',
            'signal_odp' => '-17',
            'signal_ont' => '-18',
            'nama_teknisi' => 'andri',
            'foto_mac_ont' => 'psb-photos/uji.jpg',
            'foto_odp' => 'psb-photos/uji.jpg',
            'foto_kertas_registrasi' => 'psb-photos/uji.jpg',
            'foto_ktp_pelanggan' => 'psb-photos/uji.jpg',
            'foto_rumah_pelanggan' => 'psb-photos/uji.jpg',
            'tipe_koneksi' => 'pppoe',
            'status_sync' => 'pending',
        ]);
    }
}
