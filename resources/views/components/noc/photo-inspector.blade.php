{{-- Accessible Split-View Photo & Customer Verification Lightbox for NOC Operators --}}
<div
    x-show="activePhotoModal !== null"
    x-cloak
    x-trap.inert.noscroll="activePhotoModal !== null"
    @keydown.escape.window="activePhotoModal = null"
    @keydown.arrow-right.window="if (activePhotoModal) { activePhotoIndex = (activePhotoIndex + 1) % activePhotoModal.photos.length; photoRotation = 0; }"
    @keydown.arrow-left.window="if (activePhotoModal) { activePhotoIndex = (activePhotoIndex - 1 + activePhotoModal.photos.length) % activePhotoModal.photos.length; photoRotation = 0; }"
    class="fixed inset-0 z-50 flex items-center justify-center bg-[#18181B]/80 p-3 sm:p-5"
    role="dialog"
    aria-modal="true"
    aria-labelledby="noc-photo-inspector-title">
    <template x-if="activePhotoModal">
        <div class="flex max-h-[92vh] w-full max-w-6xl flex-col overflow-hidden rounded-xl border border-[#2F313B] bg-white shadow-2xl">
            {{-- Header --}}
            <div class="noc-dark-surface flex flex-wrap items-center justify-between gap-3 border-b border-[#2F313B] bg-[#202127] px-4 py-3 text-white sm:px-5">
                <div class="min-w-0">
                    <h3 id="noc-photo-inspector-title" class="truncate text-sm font-semibold sm:text-base" x-text="'Verifikasi 5 foto PSB: ' + activePhotoModal.nama_pelanggan"></h3>
                    <p class="truncate font-mono text-xs text-[#A1A1AA]" x-text="'Order #' + activePhotoModal.order_id + ' · ODP ' + activePhotoModal.odp + ' · Teknisi: ' + activePhotoModal.nama_teknisi"></p>
                </div>
                <button
                    type="button"
                    @click="activePhotoModal = null"
                    class="inline-flex min-h-[44px] sm:min-h-[38px] shrink-0 items-center gap-1.5 rounded-md border border-[#3A3D49] bg-[#2A2C35] px-3 text-xs font-medium text-white hover:bg-[#343744]">
                    <span>Tutup (Esc)</span>
                </button>
            </div>

            {{-- Split Content --}}
            <div class="grid flex-1 grid-cols-1 overflow-y-auto lg:grid-cols-12">
                {{-- Left/Main Stage: Full Uncropped Photo + Controls --}}
                <div class="noc-dark-surface flex flex-col justify-between bg-[#18191E] p-3.5 text-white sm:p-5 lg:col-span-8">
                    {{-- Photo Category Selector Pills --}}
                    <div class="flex flex-wrap gap-1.5" role="tablist" aria-label="Pilih foto dokumentasi PSB">
                        <template x-for="(photo, idx) in activePhotoModal.photos" :key="photo.field">
                            <button
                                type="button"
                                role="tab"
                                :aria-selected="activePhotoIndex === idx ? 'true' : 'false'"
                                @click="activePhotoIndex = idx; photoRotation = 0;"
                                class="min-h-[44px] sm:min-h-[36px] rounded-md border px-2.5 py-1 text-xs font-medium transition"
                                :class="activePhotoIndex === idx ? 'border-[#393681] bg-[#393681] text-white' : 'border-[#2F313B] bg-[#202127] text-[#C7C9D1] hover:bg-[#2A2C35] hover:text-white'"
                                x-text="photo.label"></button>
                        </template>
                    </div>

                    {{-- Active Image Canvas --}}
                    <div class="relative my-3 flex min-h-[280px] flex-1 items-center justify-center overflow-hidden rounded-lg border border-[#2F313B] bg-[#111216] p-2 sm:min-h-[380px]">
                        <img
                            :src="activePhotoModal.photos[activePhotoIndex].url"
                            :alt="activePhotoModal.photos[activePhotoIndex].label + ' - ' + activePhotoModal.nama_pelanggan"
                            class="max-h-[52vh] max-w-full object-contain transition-transform duration-200"
                            :style="`transform: rotate(${photoRotation}deg)`">
                    </div>

                    {{-- Navigation & Rotate Toolbar --}}
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <button
                                type="button"
                                @click="activePhotoIndex = (activePhotoIndex - 1 + activePhotoModal.photos.length) % activePhotoModal.photos.length; photoRotation = 0;"
                                class="inline-flex min-h-[44px] sm:min-h-[38px] items-center rounded-md border border-[#3A3D49] bg-[#202127] px-3 text-xs font-medium text-white hover:bg-[#2A2C35]">
                                &larr; Sebelumnya
                            </button>
                            <button
                                type="button"
                                @click="activePhotoIndex = (activePhotoIndex + 1) % activePhotoModal.photos.length; photoRotation = 0;"
                                class="inline-flex min-h-[44px] sm:min-h-[38px] items-center rounded-md border border-[#3A3D49] bg-[#202127] px-3 text-xs font-medium text-white hover:bg-[#2A2C35]">
                                Berikutnya &rarr;
                            </button>
                        </div>

                        <div class="flex items-center gap-2">
                            <button
                                type="button"
                                @click="photoRotation = (photoRotation + 90) % 360"
                                class="inline-flex min-h-[44px] sm:min-h-[38px] items-center gap-1.5 rounded-md border border-[#3A3D49] bg-[#202127] px-3 text-xs font-medium text-white hover:bg-[#2A2C35]">
                                <span>Putar 90&deg;</span>
                            </button>
                            <a
                                :href="activePhotoModal.photos[activePhotoIndex].url"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="inline-flex min-h-[44px] sm:min-h-[38px] items-center rounded-md bg-[#393681] px-3.5 text-xs font-medium text-white hover:bg-[#2D296B]">
                                Buka ukuran penuh
                            </a>
                        </div>
                    </div>
                </div>

                {{-- Right Stage: Side-by-Side Order Metadata Checklist --}}
                <div class="border-t border-[#E4E4E7] bg-[#F7F8FA] p-4 sm:p-5 lg:col-span-4 lg:border-l lg:border-t-0">
                    <div class="text-[13px] font-semibold text-[#18181B]">
                        Data pembanding verifikasi NOC
                    </div>
                    <p class="mt-0.5 text-xs text-ink-muted">
                        Cocokkan foto KTP, stiker MAC/SN ONT, dan port ODP dengan data berikut.
                    </p>

                    <dl class="mt-3.5 space-y-2.5 text-xs">
                        <div class="rounded-lg border border-[#E4E4E7] bg-white p-3">
                            <dt class="text-ink-muted">Pelanggan &amp; kontak</dt>
                            <dd class="mt-0.5 text-sm font-semibold text-[#18181B]" x-text="activePhotoModal.nama_pelanggan"></dd>
                            <dd class="mt-0.5 font-mono text-[#393681]" x-text="activePhotoModal.no_tlp"></dd>
                            <dd class="mt-1 text-[#52525B]" x-text="activePhotoModal.alamat"></dd>
                        </div>

                        <div class="rounded-lg border border-[#E4E4E7] bg-white p-3">
                            <dt class="text-ink-muted" x-text="activePhotoModal.device_identifier_label || 'MAC Address & perangkat ONT'"></dt>
                            <dd class="mt-0.5 font-mono text-sm font-semibold text-[#18181B]" x-text="activePhotoModal.mac_address"></dd>
                            <dd class="mt-0.5 text-[#52525B]" x-text="activePhotoModal.brand_router + ' · Kabel: ' + activePhotoModal.jarak_kabel"></dd>
                        </div>

                        <div class="rounded-lg border border-[#E4E4E7] bg-white p-3">
                            <dt class="text-ink-muted">ODP, paket &amp; redaman optik</dt>
                            <dd class="mt-0.5 font-medium text-[#18181B]" x-text="activePhotoModal.odp + ' · Paket ' + activePhotoModal.paket"></dd>
                            <dd class="mt-1 font-mono text-[#18181B]" x-text="'ODP: ' + activePhotoModal.signal_odp + ' | ONT: ' + activePhotoModal.signal_ont"></dd>
                        </div>

                        <div class="rounded-lg border border-[#E4E4E7] bg-white p-3">
                            <dt class="text-ink-muted">Hasil provisioning POE / IP</dt>
                            <dd class="mt-0.5 break-all font-mono font-semibold text-[#15803D]" x-text="activePhotoModal.hasil_poe_ip"></dd>
                        </div>
                    </dl>
                </div>
            </div>
        </div>
    </template>
</div>
