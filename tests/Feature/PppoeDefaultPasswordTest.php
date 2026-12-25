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
use Illuminate\Support\Facades\Config;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use RouterOS\Interfaces\ClientInterface;
use RouterOS\Interfaces\QueryInterface;
use RuntimeException;
use Tests\TestCase;

class PppoeDefaultPasswordTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    /**
     * @return array<string, array{0: ?string, 1: string}>
     */
    public static function unsafePasswords(): array
    {
        return [
            'tidak diatur' => [null, 'belum diisi'],
            'kosong' => ['', 'belum diisi'],
            'hanya spasi' => ['   ', 'belum diisi'],
            'bawaan lama' => ['123456', 'nilai contoh'],
            'contoh dokumentasi' => ['GANTI_PASSWORD_PPPOE', 'nilai contoh'],
            'contoh huruf kecil' => [' ganti_password_pppoe ', 'nilai contoh'],
        ];
    }

    #[DataProvider('unsafePasswords')]
    public function test_production_rejects_unsafe_password_before_contacting_router(?string $password, string $expectedMessage): void
    {
        $this->app->instance('env', 'production');
        Config::set('services.mikrotik.pppoe_default_password', $password);

        /** @var MikrotikProvisionerService&MockInterface $provisioner */
        $provisioner = Mockery::mock(MikrotikProvisionerService::class)->makePartial();
        $provisioner->shouldNotReceive('createClient');

        $order = $this->createPppoeOrder();
        $lastSeq = $order->odp->last_seq;

        try {
            $provisioner->provisionOrder($order);
            $this->fail('Provisioning seharusnya ditolak.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('PPPOE_DEFAULT_PASSWORD', $e->getMessage());
            $this->assertStringContainsString($expectedMessage, $e->getMessage());
        }

        $this->assertSame($lastSeq, $order->odp->fresh()->last_seq);
    }

    public function test_production_uses_configured_password(): void
    {
        $this->app->instance('env', 'production');

        $this->assertProvisionedWithPassword('kata-sandi-uji-lokal');
    }

    public function test_non_production_keeps_working_with_example_password(): void
    {
        $this->assertProvisionedWithPassword('GANTI_PASSWORD_PPPOE');
    }

    private function assertProvisionedWithPassword(string $password): void
    {
        Config::set('services.mikrotik.pppoe_default_password', $password);
        $sentAttributes = [];

        /** @var MikrotikProvisionerService&MockInterface $provisioner */
        $provisioner = Mockery::mock(MikrotikProvisionerService::class)->makePartial();
        $provisioner->shouldReceive('createClient')->once()->andReturn(Mockery::mock(ClientInterface::class));
        $provisioner->shouldReceive('queryAndRead')->twice()->andReturnUsing(
            function (ClientInterface $client, QueryInterface $query) use (&$sentAttributes): array {
                if ($query->getEndpoint() === '/ppp/secret/add') {
                    $sentAttributes = $query->getAttributes();
                }

                return [];
            }
        );

        $provisioner->provisionOrder($this->createPppoeOrder());

        $this->assertContains("=password={$password}", $sentAttributes);
    }

    private function createPppoeOrder(): PsbOrder
    {
        return PsbOrder::create([
            'user_id' => User::where('username', 'andri')->firstOrFail()->id,
            'nama_pelanggan' => 'Uji Password',
            'alamat' => 'Jl. Uji 1',
            'shareloc' => '-6.2,106.8',
            'no_tlp' => '081200000000',
            'odp_id' => Odp::where('status_upgrade', 'upgrade')->firstOrFail()->id,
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
