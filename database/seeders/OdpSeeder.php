<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Odp;
use Illuminate\Database\Seeder;

class OdpSeeder extends Seeder
{
    public function run(): void
    {
        foreach (Odp::defaultMasterNames() as $namaOdp) {
            Odp::firstOrCreate(
                ['nama_odp' => $namaOdp],
                [
                    'kode_odp' => '00',
                    'status_upgrade' => 'belum_upgrade',
                    'last_seq' => 0,
                ]
            );
        }
    }
}
