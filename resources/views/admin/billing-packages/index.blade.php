@extends('layouts.admin', ['title' => 'Paket Billing'])

@section('content')
<div class="gn-page">
    {{-- Branded Masthead --}}
    <div class="gn-page-head">
        <div class="gn-page-head-hero">
            <div class="gn-page-head-row">
                <x-noc.page-heading group="Integrasi" icon="tag" title="Paket billing">
                    Samakan paket di aplikasi ini dengan nama paket di setiap billing. PSB dengan paket yang belum dipetakan tidak dikirim ke billing.
                </x-noc.page-heading>

                <div class="gn-page-head-actions">
                    <a href="{{ route('admin.pakets.index') }}" class="gn-btn gn-btn-hero-secondary">
                        <span>Kelola paket ({{ $pakets->count() }})</span>
                    </a>
                </div>
            </div>
        </div>
    </div>

    @if ($tenant === null || $pakets->isEmpty())
        <section class="gn-panel px-6 py-12 text-center">
            <div class="text-sm font-medium text-[#18181B]">
                {{ $tenant === null ? 'Belum ada tenant billing terdaftar' : 'Belum ada paket internet terdaftar' }}
            </div>
            <p class="mt-1 text-[13px] text-ink-muted">Pemetaan bisa diisi setelah datanya ditambahkan.</p>
            <a
                href="{{ $tenant === null ? route('admin.billing-tenants.index') : route('admin.pakets.index') }}"
                class="gn-btn gn-btn-primary mt-4">
                {{ $tenant === null ? 'Tambah tenant billing' : 'Tambah paket' }}
            </a>
        </section>
    @else
        <div class="grid grid-cols-1 gap-4 xl:grid-cols-[minmax(0,1fr)_380px] xl:items-start">
            <section class="gn-panel overflow-hidden">
                <div class="gn-panel-head">
                    <h2 class="text-[13px] font-semibold text-[#18181B]">Pilih tenant dan sales</h2>
                </div>

                <form method="GET" action="{{ route('admin.billing-packages.index') }}" class="grid grid-cols-1 gap-3 border-b border-[#E4E4E7] p-4 sm:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto] sm:items-end">
                    <div>
                        <label for="map_tenant_id" class="gn-label">Tenant billing</label>
                        <div class="mt-1">
                            <select id="map_tenant_id" name="billing_tenant_id" class="gn-select">
                                @foreach ($tenants as $option)
                                    <option value="{{ $option->id }}" @selected($option->is($tenant))>
                                        {{ $option->code }} ({{ $option->name }}){{ $option->is_active ? '' : ' - nonaktif' }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div>
                        <label for="map_sales_id" class="gn-label">Berlaku untuk</label>
                        <div class="mt-1">
                            <select id="map_sales_id" name="sales_id" class="gn-select">
                                <option value="">Semua sales (default)</option>
                                @foreach ($salesList as $option)
                                    <option value="{{ $option->id }}" @selected($option->is($sale))>
                                        {{ $option->kode_sales_ip }} - {{ $option->nama_sales }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <button type="submit" class="gn-btn gn-btn-secondary">Tampilkan</button>
                </form>

                <form method="POST" action="{{ route('admin.billing-packages.update') }}">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="billing_tenant_id" value="{{ $tenant->id }}">
                    <input type="hidden" name="sales_id" value="{{ $sale?->id }}">

                    <div class="px-4 pt-4">
                        <h3 class="break-words text-[13px] font-semibold text-[#18181B]">
                            {{ $tenant->name }} &middot; {{ $sale ? 'khusus sales '.$sale->kode_sales_ip : 'semua sales' }}
                        </h3>
                        <p id="map-help" class="mt-1 text-xs leading-relaxed text-ink-muted">
                            Salin nama paket aktif persis seperti di menu Layanan &rarr; Paket pada billing.
                            @if ($sale)
                                Kosongkan untuk mengikuti nama default tenant.
                            @else
                                Kosongkan jika paket tidak dijual di tenant ini.
                            @endif
                        </p>
                    </div>

                    <div class="mt-3 overflow-x-auto">
                        <table class="gn-table gn-table-responsive">
                            <thead>
                                <tr>
                                    <th scope="col">Paket di aplikasi</th>
                                    <th scope="col">Nama paket di billing</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($pakets as $paket)
                                    @php($defaultName = $sale ? $defaultNames->get($paket->id) : null)
                                    <tr>
                                        <td data-label="Paket di aplikasi" class="font-medium text-[#18181B]">
                                            <label for="map_name_{{ $paket->id }}">{{ $paket->nama_paket }}</label>
                                        </td>
                                        <td data-label="Nama di billing">
                                            <input
                                                id="map_name_{{ $paket->id }}"
                                                type="text"
                                                name="names[{{ $paket->id }}]"
                                                value="{{ old('names.'.$paket->id, $names->get($paket->id)) }}"
                                                maxlength="150"
                                                autocomplete="off"
                                                aria-describedby="map-help"
                                                placeholder="{{ $defaultName !== null ? 'Default: '.$defaultName : 'Belum dipetakan' }}"
                                                class="gn-input w-full min-w-[220px]">
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <div class="flex justify-end border-t border-[#E4E4E7] bg-[#FAFAFB] px-4 py-3">
                        <button type="submit" class="gn-btn gn-btn-primary">Simpan pemetaan</button>
                    </div>
                </form>
            </section>

            <section class="gn-panel overflow-hidden">
                <div class="gn-panel-head">
                    <h2 class="text-[13px] font-semibold text-[#18181B]">Kelengkapan per tenant</h2>
                </div>
                <ul class="max-h-[560px] divide-y divide-[#E4E4E7] overflow-y-auto">
                    @foreach ($tenants as $option)
                        <li>
                            <a
                                href="{{ route('admin.billing-packages.index', ['billing_tenant_id' => $option->id]) }}"
                                @if ($option->is($tenant)) aria-current="true" @endif
                                class="flex min-h-[44px] items-center justify-between gap-3 px-4 py-2 transition hover:bg-[#F4F4F5] {{ $option->is($tenant) ? 'bg-[#F4F4F5]' : '' }}">
                                <span class="min-w-0">
                                    <span class="block truncate text-[13px] font-medium text-[#18181B]">{{ $option->name }}</span>
                                    <span class="block truncate font-mono text-xs text-ink-muted">{{ $option->code }}</span>
                                </span>
                                <span class="flex shrink-0 flex-col items-end gap-0.5">
                                    <span class="gn-chip tabular-nums {{ $option->default_maps_count >= $pakets->count() ? 'gn-chip-success' : ($option->default_maps_count > 0 ? 'gn-chip-warning' : 'gn-chip-danger') }}">
                                        {{ $option->default_maps_count }}/{{ $pakets->count() }} paket
                                    </span>
                                    @if ($option->sales_maps_count > 0)
                                        <span class="text-xs tabular-nums text-ink-muted">+{{ $option->sales_maps_count }} khusus sales</span>
                                    @endif
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </section>
        </div>
    @endif
</div>
@endsection
