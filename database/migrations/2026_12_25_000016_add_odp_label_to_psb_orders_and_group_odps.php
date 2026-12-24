<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('psb_orders', 'odp_label')) {
            Schema::table('psb_orders', function (Blueprint $table): void {
                $table->string('odp_label', 100)->nullable()->after('odp_id');
            });
        }

        // Preserve full historical ODP labels (e.g. U15 A, U15 B, K04 C) on existing PSB orders before grouping.
        $odps = DB::table('odps')->orderBy('id')->get();
        if ($odps->isEmpty()) {
            return;
        }

        $odpNameById = [];
        foreach ($odps as $odp) {
            $odpNameById[(int) $odp->id] = trim((string) $odp->nama_odp);
        }

        foreach ($odpNameById as $odpId => $namaOdp) {
            if ($namaOdp === '') {
                continue;
            }

            DB::table('psb_orders')
                ->where('odp_id', $odpId)
                ->where(function ($query): void {
                    $query->whereNull('odp_label')->orWhere('odp_label', '');
                })
                ->update(['odp_label' => $namaOdp]);
        }

        // Group existing ODPs by their leading alphabetic prefix (e.g. U15 A & U15 B -> U, B4 -> B, AA16C -> AA, GSMA-01 -> GSMA).
        /** @var array<string, list<object>> $groups */
        $groups = [];
        foreach ($odps as $odp) {
            $rawName = trim((string) $odp->nama_odp);
            $withoutPrefixWord = trim((string) preg_replace('/^ODP[\s\-_]+/i', '', $rawName));

            if (preg_match('/^([A-Za-z]+)/', $withoutPrefixWord, $matches) === 1) {
                $groupKey = strtoupper($matches[1]);
            } else {
                $groupKey = strtoupper($withoutPrefixWord !== '' ? $withoutPrefixWord : $rawName);
            }

            $groups[$groupKey][] = $odp;
        }

        DB::transaction(function () use ($groups): void {
            foreach ($groups as $groupName => $rows) {
                if ($groupName === '' || $rows === []) {
                    continue;
                }

                // Prefer an existing row already matching $groupName, otherwise highest last_seq / upgraded / lowest id.
                usort($rows, static function (object $a, object $b) use ($groupName): int {
                    $aExact = strtoupper(trim((string) $a->nama_odp)) === $groupName ? 0 : 1;
                    $bExact = strtoupper(trim((string) $b->nama_odp)) === $groupName ? 0 : 1;
                    if ($aExact !== $bExact) {
                        return $aExact <=> $bExact;
                    }

                    $aUp = ((string) $a->status_upgrade) === 'upgrade' ? 0 : 1;
                    $bUp = ((string) $b->status_upgrade) === 'upgrade' ? 0 : 1;
                    if ($aUp !== $bUp) {
                        return $aUp <=> $bUp;
                    }

                    $seqCompare = ((int) $b->last_seq) <=> ((int) $a->last_seq);
                    if ($seqCompare !== 0) {
                        return $seqCompare;
                    }

                    return ((int) $a->id) <=> ((int) $b->id);
                });

                $canonical = $rows[0];
                $canonicalId = (int) $canonical->id;

                $maxSeq = (int) $canonical->last_seq;
                $hasUpgrade = ((string) $canonical->status_upgrade) === 'upgrade';
                $spreadsheetId = trim((string) ($canonical->google_spreadsheet_id ?? '')) ?: null;
                $sheetTabName = trim((string) ($canonical->google_sheet_tab_name ?? '')) ?: null;

                $duplicateIds = [];
                foreach (array_slice($rows, 1) as $dup) {
                    $dupId = (int) $dup->id;
                    $duplicateIds[] = $dupId;
                    $maxSeq = max($maxSeq, (int) $dup->last_seq);
                    if (((string) $dup->status_upgrade) === 'upgrade') {
                        $hasUpgrade = true;
                    }
                    if ($spreadsheetId === null && trim((string) ($dup->google_spreadsheet_id ?? '')) !== '') {
                        $spreadsheetId = trim((string) $dup->google_spreadsheet_id);
                    }
                    if ($sheetTabName === null && trim((string) ($dup->google_sheet_tab_name ?? '')) !== '') {
                        $sheetTabName = trim((string) $dup->google_sheet_tab_name);
                    }
                }

                if ($duplicateIds !== []) {
                    DB::table('psb_orders')
                        ->whereIn('odp_id', $duplicateIds)
                        ->update(['odp_id' => $canonicalId]);

                    DB::table('odps')
                        ->whereIn('id', $duplicateIds)
                        ->delete();
                }

                DB::table('odps')
                    ->where('id', $canonicalId)
                    ->update([
                        'nama_odp' => $groupName,
                        'status_upgrade' => $hasUpgrade ? 'upgrade' : 'belum_upgrade',
                        'last_seq' => $maxSeq,
                        'google_spreadsheet_id' => $spreadsheetId,
                        'google_sheet_tab_name' => $sheetTabName,
                        'updated_at' => now(),
                    ]);
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasColumn('psb_orders', 'odp_label')) {
            Schema::table('psb_orders', function (Blueprint $table): void {
                $table->dropColumn('odp_label');
            });
        }
    }
};
