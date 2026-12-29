<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class PsbOrder extends Model
{
    use HasFactory;

    public const BILLING_STATUS_SKIPPED = 'skipped';

    public const BILLING_STATUS_UNMATCHED = 'unmatched';

    public const BILLING_STATUS_PENDING = 'pending';

    public const BILLING_STATUS_SUCCESS = 'success';

    public const BILLING_STATUS_FAILED = 'failed';

    /** The ONT is not online on its IP yet. */
    public const ARP_STATUS_WAITING = 'waiting';

    public const ARP_STATUS_LOCKED = 'locked';

    /** NOC has to check the router. */
    public const ARP_STATUS_CONFLICT = 'conflict';

    public const GSHEET_STATUS_SKIPPED = 'skipped';

    public const GSHEET_STATUS_PENDING = 'pending';

    public const GSHEET_STATUS_SUCCESS = 'success';

    public const GSHEET_STATUS_FAILED = 'failed';

    /**
     * Mandatory installation photo fields and human-readable labels.
     *
     * @var array<string, string>
     */
    public const PHOTO_FIELDS = [
        'foto_mac_ont' => '1. Foto MAC ONT',
        'foto_odp' => '2. Foto ODP',
        'foto_kertas_registrasi' => '3. Foto Kertas Registrasi',
        'foto_ktp_pelanggan' => '4. Foto KTP Pelanggan',
        'foto_rumah_pelanggan' => '5. Foto Rumah Pelanggan',
    ];

    /**
     * Trusted Google Maps domains allowed for direct Shareloc linking.
     *
     * @var list<string>
     */
    private const TRUSTED_MAP_HOSTS = [
        'google.com',
        'www.google.com',
        'maps.google.com',
        'maps.app.goo.gl',
        'goo.gl',
    ];

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'nama_pelanggan',
        'alamat',
        'shareloc',
        'no_tlp',
        'odp_id',
        'odp_label',
        'port',
        'paket_id',
        'mac_address',
        'wan_mac',
        'arp_status',
        'arp_message',
        'arp_locked_at',
        'arp_ignored_mac',
        'arp_ignored_until',
        'brand_router',
        'jarak_kabel',
        'signal_odp',
        'signal_ont',
        'sales_id',
        'nama_teknisi',
        'foto_mac_ont',
        'foto_odp',
        'foto_kertas_registrasi',
        'foto_ktp_pelanggan',
        'foto_rumah_pelanggan',
        'tipe_koneksi',
        'hasil_poe_ip',
        'provisioned_router_id',
        'queue_name',
        'status_sync',
        'error_log',
        'billing_tenant_id',
        'billing_status',
        'billing_customer_id',
        'billing_synced_at',
        'billing_error_log',
        'gsheet_status',
        'gsheet_tab_name',
        'gsheet_row_range',
        'gsheet_synced_at',
        'gsheet_error_log',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'odp_id' => 'integer',
            'port' => 'integer',
            'paket_id' => 'integer',
            'sales_id' => 'integer',
            'provisioned_router_id' => 'integer',
            'billing_tenant_id' => 'integer',
            'arp_locked_at' => 'datetime',
            'arp_ignored_until' => 'datetime',
            'billing_synced_at' => 'datetime',
            'gsheet_synced_at' => 'datetime',
        ];
    }

    /**
     * Return a safe Google Maps URL without exposing NOC operators to arbitrary external domains.
     */
    public function safeSharelocUrl(): string
    {
        $raw = trim((string) $this->shareloc);
        if ($raw === '') {
            return 'https://www.google.com/maps';
        }

        if (preg_match('/^https?:\/\//i', $raw) === 1) {
            $parsed = parse_url($raw);
            $scheme = strtolower((string) ($parsed['scheme'] ?? ''));
            $host = strtolower((string) ($parsed['host'] ?? ''));

            if (in_array($scheme, ['http', 'https'], true) && in_array($host, self::TRUSTED_MAP_HOSTS, true)) {
                return $raw;
            }
        }

        return 'https://www.google.com/maps/search/?api=1&query='.urlencode($raw);
    }

    /**
     * Combine an ODP group prefix (e.g. "U", "B", "AA") with technician-entered detail (e.g. "15A", "4", "16C")
     * while preventing accidental double-prefixing (e.g. "U" + "U15A" -> "U15A").
     */
    public static function formatOdpLabel(string $groupName, string $detail): string
    {
        $group = strtoupper(trim($groupName));
        $cleanDetail = strtoupper((string) preg_replace('/\s+/', '', trim($detail)));

        if ($cleanDetail === '') {
            return $group;
        }

        if ($group !== '' && str_starts_with($cleanDetail, $group) && strlen($cleanDetail) > strlen($group)) {
            $suffix = substr($cleanDetail, strlen($group));

            return $group.$suffix;
        }

        return $group.$cleanDetail;
    }

    /**
     * Return the full ODP label for display, reports, billing, and exports.
     */
    public function displayOdpName(): string
    {
        $label = trim((string) ($this->odp_label ?? ''));
        if ($label !== '') {
            return $label;
        }

        $group = trim((string) ($this->odp?->nama_odp ?? ''));

        return $group !== '' ? $group : '-';
    }

    public function usesSerialNumber(): bool
    {
        if ($this->tipe_koneksi !== null && $this->tipe_koneksi !== '') {
            return $this->tipe_koneksi === 'pppoe';
        }

        return $this->odp?->status_upgrade === 'upgrade';
    }

    public function deviceIdentifierLabel(): string
    {
        return $this->usesSerialNumber() ? 'SN' : 'MAC';
    }

    /**
     * @return array<string, string>
     */
    public function photoFields(): array
    {
        $fields = self::PHOTO_FIELDS;
        $fields['foto_mac_ont'] = $this->usesSerialNumber() ? '1. Foto SN ONT' : '1. Foto MAC ONT';

        return $fields;
    }

    /**
     * Build the structured payload for the NOC Split Photo Verification Lightbox.
     *
     * @return array<string, mixed>
     */
    public function adminPhotoModalPayload(): array
    {
        $photos = [];
        foreach ($this->photoFields() as $field => $label) {
            $photos[] = [
                'field' => $field,
                'label' => $label,
                'url' => route('admin.orders.photo', ['order' => $this->id, 'field' => $field]),
            ];
        }

        return [
            'order_id' => $this->id,
            'nama_pelanggan' => $this->nama_pelanggan,
            'no_tlp' => $this->no_tlp,
            'alamat' => $this->alamat,
            'odp' => $this->displayOdpName().' / Port '.$this->port,
            'paket' => $this->paket?->nama_paket ?? '-',
            'mac_address' => $this->mac_address,
            'device_identifier_label' => $this->usesSerialNumber()
                ? 'SN ONT & Perangkat'
                : 'MAC Address & Perangkat ONT',
            'brand_router' => $this->brand_router,
            'jarak_kabel' => $this->jarak_kabel,
            'signal_odp' => $this->signal_odp,
            'signal_ont' => $this->signal_ont,
            'hasil_poe_ip' => $this->hasil_poe_ip ?? 'GAGAL AUTO-CONFIG',
            'nama_teknisi' => $this->nama_teknisi,
            'photos' => $photos,
        ];
    }

    /**
     * Technician or user who submitted this PSB order.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Target ODP for this installation.
     *
     * @return BelongsTo<Odp, $this>
     */
    public function odp(): BelongsTo
    {
        return $this->belongsTo(Odp::class, 'odp_id');
    }

    /**
     * Subscribed bandwidth package.
     *
     * @return BelongsTo<Paket, $this>
     */
    public function paket(): BelongsTo
    {
        return $this->belongsTo(Paket::class, 'paket_id');
    }

    /**
     * Sales channel associated with this customer.
     *
     * @return BelongsTo<Sale, $this>
     */
    public function sales(): BelongsTo
    {
        return $this->belongsTo(Sale::class, 'sales_id');
    }

    /**
     * Claimed Simple Queue IP slot (when connection type is static_ip).
     *
     * @return HasOne<RouterIpSlot, $this>
     */
    public function ipSlot(): HasOne
    {
        return $this->hasOne(RouterIpSlot::class, 'psb_order_id');
    }

    /**
     * ONT swaps recorded after the order was submitted.
     *
     * @return HasMany<OntReplacement, $this>
     */
    public function ontReplacements(): HasMany
    {
        return $this->hasMany(OntReplacement::class);
    }

    /**
     * @return HasOne<OntReplacement, $this>
     */
    public function latestOntReplacement(): HasOne
    {
        return $this->hasOne(OntReplacement::class)->latestOfMany();
    }

    /**
     * Router where this order was actually provisioned.
     *
     * @return BelongsTo<Router, $this>
     */
    public function provisionedRouter(): BelongsTo
    {
        return $this->belongsTo(Router::class, 'provisioned_router_id');
    }

    /**
     * Target CI3 billing tenant for this order.
     *
     * @return BelongsTo<BillingTenant, $this>
     */
    public function billingTenant(): BelongsTo
    {
        return $this->belongsTo(BillingTenant::class, 'billing_tenant_id');
    }
}
