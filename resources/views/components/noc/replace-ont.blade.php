{{-- Replace the ONT of an existing order. The parent sets `replacingOnt`. --}}
<div
    x-show="replacingOnt !== null"
    x-cloak
    x-trap.inert.noscroll="replacingOnt !== null"
    @keydown.escape.window="replacingOnt = null"
    class="gn-dialog-backdrop"
    role="dialog"
    aria-modal="true"
    aria-labelledby="replace-ont-title">
    <template x-if="replacingOnt">
        <div class="gn-dialog-panel max-w-md" x-data="{ submitting: false }">
            <div class="flex items-center justify-between gap-3 border-b border-[#E4E4E7] px-5 py-3.5">
                <div class="min-w-0">
                    <h3 id="replace-ont-title" class="text-sm font-semibold text-[#18181B]" x-text="'Ganti ONT: PSB #' + replacingOnt.id"></h3>
                    <p class="truncate text-xs text-ink-muted" x-text="replacingOnt.nama"></p>
                </div>
                <button
                    type="button"
                    @click="replacingOnt = null"
                    aria-label="Tutup dialog"
                    class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-md text-ink-muted transition hover:bg-[#F4F4F5] hover:text-[#18181B] sm:h-8 sm:w-8">
                    <x-gn-icon name="x" class="h-4 w-4" />
                </button>
            </div>

            <form
                method="POST"
                :action="replacingOnt.url"
                enctype="multipart/form-data"
                @submit="submitting = true"
                class="flex min-h-0 flex-1 flex-col">
                @csrf
                <input type="hidden" name="_form" :value="'replace-ont-' + replacingOnt.id">

                <div class="space-y-3.5 overflow-y-auto px-5 py-4">
                    <p class="rounded-md border border-[#FDE68A] bg-[#FEFCE8] px-3 py-2 text-xs text-[#A16207]">
                        <span x-show="replacingOnt.failed">Order ini belum masuk MikroTik. Data ONT diganti dulu, lalu jalankan Retry.</span>
                        <span x-show="!replacingOnt.failed && replacingOnt.pppoe">MikroTik tidak berubah. Daftarkan SN baru di OLT, lalu isi username dan password PPPoE yang sama di ONT baru.</span>
                        <span x-show="!replacingOnt.failed && !replacingOnt.pppoe" x-text="'MAC di ARP ' + replacingOnt.poe_ip + ' langsung diganti. ONT lama tidak bisa dipakai lagi di IP ini.'"></span>
                    </p>

                    <div>
                        <div class="gn-label" x-text="replacingOnt.label + ' di data sekarang'"></div>
                        <div class="mt-1 break-all font-mono text-[13px] text-[#18181B]" x-text="replacingOnt.current"></div>
                    </div>

                    <div data-field>
                        <label for="replace_ont_identifier" class="gn-label" x-text="replacingOnt.label + ' ONT baru'"></label>
                        <input
                            id="replace_ont_identifier"
                            type="text"
                            name="mac_address"
                            required
                            maxlength="100"
                            autocomplete="off"
                            autocapitalize="characters"
                            spellcheck="false"
                            :placeholder="replacingOnt.pppoe ? 'ZTEGC1234567' : 'F8:14:FE:87:6D:0A'"
                            :aria-describedby="replacingOnt.pppoe ? null : 'replace_ont_identifier_hint'"
                            class="gn-input mt-1 font-mono">
                        <p id="replace_ont_identifier_hint" x-show="!replacingOnt.pppoe" class="mt-1 text-xs text-ink-muted">
                            Isi MAC WAN yang terbaca di jaringan. MAC di stiker kadang beda di angka terakhir.
                        </p>
                    </div>

                    <div data-field>
                        <label for="replace_ont_brand" class="gn-label">Brand ONT</label>
                        <input
                            id="replace_ont_brand"
                            type="text"
                            name="brand_router"
                            required
                            maxlength="100"
                            x-model="replacingOnt.brand"
                            class="gn-input mt-1">
                    </div>

                    <div data-field>
                        <label for="replace_ont_signal" class="gn-label">Signal ONT baru</label>
                        <input
                            id="replace_ont_signal"
                            type="text"
                            name="signal_ont"
                            required
                            maxlength="50"
                            placeholder="-18.4"
                            class="gn-input mt-1 font-mono">
                    </div>

                    <div data-field>
                        <label for="replace_ont_photo" class="gn-label">Foto stiker ONT baru</label>
                        <input
                            id="replace_ont_photo"
                            type="file"
                            name="foto_mac_ont"
                            required
                            accept="image/jpeg,image/png,image/webp"
                            class="mt-1 block w-full text-[13px] text-[#52525B] file:mr-3 file:min-h-[44px] file:cursor-pointer file:rounded-md file:border file:border-solid file:border-[#D4D4D8] file:bg-white file:px-3 file:text-[13px] file:font-medium file:text-[#18181B] hover:file:bg-[#F4F4F5] sm:file:min-h-[34px]">
                    </div>

                    <div data-field>
                        <label for="replace_ont_reason" class="gn-label">Alasan (opsional)</label>
                        <input
                            id="replace_ont_reason"
                            type="text"
                            name="alasan"
                            maxlength="255"
                            placeholder="ONT rusak"
                            class="gn-input mt-1">
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-end gap-2 border-t border-[#E4E4E7] bg-[#FAFAFB] px-5 py-3">
                    <button type="button" @click="replacingOnt = null" class="gn-btn gn-btn-secondary">Batal</button>
                    <button type="submit" :disabled="submitting" class="gn-btn gn-btn-primary">
                        <span x-text="submitting ? 'Memproses...' : 'Ganti ONT'"></span>
                    </button>
                </div>
            </form>
        </div>
    </template>
</div>
