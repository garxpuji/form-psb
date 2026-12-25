<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $existingNames = DB::table('odps')
            ->pluck('nama_odp')
            ->map(static fn (mixed $name): string => strtoupper(trim((string) $name)))
            ->flip()
            ->all();

        $now = now();
        $rowsToInsert = [];

        foreach ($this->masterOdpNames() as $prefix) {
            if (isset($existingNames[$prefix])) {
                continue;
            }

            $rowsToInsert[] = [
                'nama_odp' => $prefix,
                'kode_odp' => '00',
                'status_upgrade' => 'belum_upgrade',
                'last_seq' => 0,
                'google_spreadsheet_id' => null,
                'google_sheet_tab_name' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($rowsToInsert === []) {
            return;
        }

        DB::transaction(static function () use ($rowsToInsert): void {
            DB::table('odps')->insertOrIgnore($rowsToInsert);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $referencedIds = DB::table('psb_orders')
            ->select('odp_id')
            ->distinct()
            ->pluck('odp_id')
            ->all();

        $query = DB::table('odps')
            ->whereIn('nama_odp', $this->masterOdpNames())
            ->where('kode_odp', '00')
            ->where('status_upgrade', 'belum_upgrade')
            ->where('last_seq', 0)
            ->whereNull('google_spreadsheet_id')
            ->whereNull('google_sheet_tab_name');

        if ($referencedIds !== []) {
            $query->whereNotIn('id', $referencedIds);
        }

        $query->delete();
    }

    /**
     * @return list<string>
     */
    private function masterOdpNames(): array
    {
        $singleLetters = range('A', 'Z');
        $doubleALetters = array_map(
            static fn (string $letter): string => 'A'.$letter,
            range('A', 'Z')
        );

        return [
            ...$singleLetters,
            ...$doubleALetters,
            'BA',
            'GSA',
            'GSB',
            'GSK',
            'GSMA',
        ];
    }
};
