<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Odp extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'nama_odp',
        'kode_odp',
        'status_upgrade',
        'last_seq',
        'google_spreadsheet_id',
        'google_sheet_tab_name',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_seq' => 'integer',
        ];
    }

    /**
     * Default master ODP prefix names (A-Z, AA-AZ, BA, GSA, GSB, GSK, GSMA).
     *
     * @return list<string>
     */
    public static function defaultMasterNames(): array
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

    /**
     * Order ODP prefixes naturally (A-Z, AA-AZ, BA, GSA/GSB/GSK, GSMA).
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeOrderedByPrefix(Builder $query): Builder
    {
        return $query
            ->orderByRaw('LENGTH(nama_odp) ASC')
            ->orderBy('nama_odp');
    }

    /**
     * Determine whether this ODP has been upgraded to PPPoE.
     */
    public function isUpgraded(): bool
    {
        return $this->status_upgrade === 'upgrade';
    }

    /**
     * PSB orders connected to this ODP.
     *
     * @return HasMany<PsbOrder, $this>
     */
    public function psbOrders(): HasMany
    {
        return $this->hasMany(PsbOrder::class, 'odp_id');
    }
}
