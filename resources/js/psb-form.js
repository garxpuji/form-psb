/**
 * Mobile-first PSB Form & Telemetry Preview Alpine component.
 * Loaded cleanly via Vite to eliminate inline <script> blocks under strict CSP.
 */
function loadFormConfig(explicitConfig) {
    if (explicitConfig && typeof explicitConfig === 'object') {
        return explicitConfig;
    }

    const configEl = document.getElementById('psb-form-config');
    if (!configEl || !configEl.textContent) {
        return {};
    }

    try {
        return JSON.parse(configEl.textContent);
    } catch {
        return {};
    }
}

function resolveStaticRoutingPreview(routingCfg, odp, paketName, salesObj) {
    const defaultSpeed = Number(routingCfg.defaultSpeedMbps || 10);
    const defaultPrefix = String(routingCfg.defaultQueuePrefix || 'CLIENT').toUpperCase();
    const defaultRouter = String(routingCfg.defaultStaticRouter || 'RO_POS1');
    const overrides = routingCfg.salesOverrides || {};

    let selectedRule = null;
    if (!salesObj) {
        for (const rule of Object.values(overrides)) {
            if (rule && rule.fallback_for_null_sales) {
                selectedRule = rule;
                break;
            }
        }
    } else if (salesObj.kode_pppoe && overrides[salesObj.kode_pppoe]) {
        selectedRule = overrides[salesObj.kode_pppoe];
    }

    if (selectedRule) {
        if (selectedRule.strategy === 'speed_split') {
            const speedMatch = String(paketName || '').match(/(\d+)/);
            const speed = speedMatch ? parseInt(speedMatch[1], 10) : defaultSpeed;
            const threshold = Number(selectedRule.speed_threshold_mbps || 20);
            const branch = speed <= threshold ? selectedRule.low_speed : selectedRule.high_speed;

            return {
                prefix: String(branch?.queue_prefix || defaultPrefix).toUpperCase(),
                router: String(branch?.router_name || defaultRouter),
            };
        }

        if (selectedRule.strategy === 'odp_prefix_split') {
            const odpUpper = String(odp?.nama_odp || '').toUpperCase();
            const odpPrefix = String(selectedRule.odp_prefix || '').toUpperCase();
            const matched = odpPrefix !== '' && odpUpper.startsWith(odpPrefix);
            const branch = matched ? selectedRule.matched : selectedRule.fallback;

            return {
                prefix: String(branch?.queue_prefix || defaultPrefix).toUpperCase(),
                router: String(selectedRule.router_name || defaultRouter),
            };
        }
    }

    return {
        prefix: String(salesObj?.kode_ip || defaultPrefix).toUpperCase(),
        router: String(salesObj?.router || defaultRouter),
    };
}

window.psbFormApp = function psbFormApp(explicitConfig = null) {
    const config = loadFormConfig(explicitConfig);

    return {
        userName: config.userName || '',
        isNonTeam: Boolean(config.isNonTeam),
        odpMap: config.odpMap || {},
        paketMap: config.paketMap || {},
        salesMap: config.salesMap || {},
        routingConfig: config.routing || {},
        namaPelanggan: config.initialNama || '',
        alamat: config.initialAlamat || '',
        shareloc: config.initialShareloc || '',
        noTlp: config.initialNoTlp || '',
        selectedOdpId: config.initialOdpId || '',
        port: config.initialPort || '',
        selectedPaketId: config.initialPaketId || '',
        selectedSalesId: config.initialSalesId || '',
        macInput: config.initialMac || '',
        brandRouter: config.initialBrand || '',
        jarakKabel: config.initialJarak || '',
        signalOdp: config.initialSignalOdp || '',
        signalOnt: config.initialSignalOnt || '',
        macError: '',
        rekanTeknisi: config.initialRekan || '',
        fieldErrors: config.serverErrors || {},
        fetchingGps: false,
        gpsStatus: '',
        gpsError: false,
        compressingCount: 0,
        uploadProgress: 0,
        showMobilePreview: false,
        photoPreviews: {
            foto_mac_ont: null,
            foto_odp: null,
            foto_kertas_registrasi: null,
            foto_ktp_pelanggan: null,
            foto_rumah_pelanggan: null,
        },
        photoMeta: {
            foto_mac_ont: '',
            foto_odp: '',
            foto_kertas_registrasi: '',
            foto_ktp_pelanggan: '',
            foto_rumah_pelanggan: '',
        },
        submitting: false,
        showResultModal: Boolean(config.hasResultModal),
        resultCopyValue: config.resultCopyValue || '',
        copied: false,
        ktpOcrEnabled: Boolean(config.ktpOcrEnabled),
        ktpScanUrl: config.ktpScanUrl || '',
        csrfToken: config.csrfToken || '',
        scanningKtp: false,
        ktpNameLocked: false,
        ktpScanStatus: '',
        ktpScanTone: 'info',

        init() {
            if (this.$refs.odpSelect && window.TomSelect) {
                new window.TomSelect(this.$refs.odpSelect, {
                    create: false,
                    sortField: {
                        field: 'text',
                        direction: 'asc',
                    },
                    render: {
                        option: (data, escape) => {
                            const isUpgrade = data.status === 'upgrade';
                            const badgeClass = isUpgrade
                                ? 'bg-[#E0F2FE] text-[#075985] border-[#0284C7]'
                                : 'bg-[#FEF3C7] text-[#78350F] border-[#D97706]';
                            const badgeText = isUpgrade ? '[PPPoE]' : '[IP]';
                            const cleanLabel = data.text.replace(/\s*\[(PPPoE|IP)\]\s*$/, '');

                            return `<div class="flex items-center justify-between py-1">
                                <span class="font-bold text-[#06233B]">${escape(cleanLabel)}</span>
                                <span class="inline-flex items-center rounded border px-2 py-0.5 font-mono text-xs font-bold ${badgeClass}">${badgeText}</span>
                            </div>`;
                        },
                        item: (data, escape) => {
                            const isUpgrade = data.status === 'upgrade';
                            const badgeClass = isUpgrade
                                ? 'bg-[#E0F2FE] text-[#075985] border-[#0284C7]'
                                : 'bg-[#FEF3C7] text-[#78350F] border-[#D97706]';
                            const badgeText = isUpgrade ? '[PPPoE]' : '[IP]';
                            const cleanLabel = data.text.replace(/\s*\[(PPPoE|IP)\]\s*$/, '');

                            return `<div class="flex items-center gap-2">
                                <span class="font-bold text-[#06233B]">${escape(cleanLabel)}</span>
                                <span class="inline-flex items-center rounded border px-1.5 py-0.5 font-mono text-xs font-bold ${badgeClass}">${badgeText}</span>
                            </div>`;
                        },
                    },
                    onChange: (val) => {
                        this.handleOdpChange(val);
                    },
                });
            }

            if (this.macInput) {
                this.formatDeviceIdentifierInput();
            }
        },

        handleOdpChange(val) {
            this.selectedOdpId = val;
            delete this.fieldErrors.odp_id;
            this.macError = '';
            delete this.fieldErrors.mac_address;
            if (this.macInput && this.currentOdp()) {
                this.formatDeviceIdentifierInput();
            }
        },

        step1Complete() {
            return Boolean(
                this.namaPelanggan.trim() &&
                this.noTlp.trim() &&
                this.alamat.trim() &&
                this.shareloc.trim()
            );
        },

        step2Complete() {
            return Boolean(
                this.selectedOdpId &&
                this.port &&
                this.selectedPaketId &&
                this.isValidDeviceIdentifier() &&
                this.brandRouter.trim() &&
                this.jarakKabel.trim() &&
                this.signalOdp.trim() &&
                this.signalOnt.trim()
            );
        },

        hasFieldError(field) {
            return Array.isArray(this.fieldErrors[field]) && this.fieldErrors[field].length > 0;
        },

        firstFieldError(field) {
            return this.hasFieldError(field) ? this.fieldErrors[field][0] : '';
        },

        errorList() {
            return Object.values(this.fieldErrors || {}).flat();
        },

        currentOdp() {
            if (!this.selectedOdpId || !this.odpMap[this.selectedOdpId]) {
                return null;
            }
            return this.odpMap[this.selectedOdpId];
        },

        isUpgradeOdp() {
            return this.currentOdp()?.status_upgrade === 'upgrade';
        },

        step2Subtitle() {
            if (!this.currentOdp()) {
                return 'MAC / SN & Redaman dBm';
            }
            return this.isUpgradeOdp() ? 'SN & Redaman dBm' : 'MAC & Redaman dBm';
        },

        deviceIdentifierLabel() {
            if (!this.currentOdp()) {
                return 'MAC Address / SN ONT';
            }
            return this.isUpgradeOdp() ? 'Serial Number (SN) ONT' : 'MAC Address ONT / Router';
        },

        deviceIdentifierPlaceholder() {
            if (!this.currentOdp()) {
                return 'Pilih ODP dulu (MAC untuk non-upgrade, SN untuk upgrade)';
            }
            return this.isUpgradeOdp()
                ? 'Contoh: ZTEGC1234567 atau HWTC1A2B3C4D'
                : 'F8:14:FE:87:6D:0A atau f814fe876d0a';
        },

        deviceIdentifierBadgeText() {
            if (!this.currentOdp()) {
                return 'PILIH ODP';
            }
            if (this.isUpgradeOdp()) {
                const len = this.cleanedSn().length;
                return len > 0 ? `${len} KARAKTER` : 'SN ONT';
            }
            return `${this.macHexCount()}/12 HEX`;
        },

        deviceIdentifierBadgeClass() {
            if (!this.currentOdp()) {
                return 'border-[#7FA6C9] bg-[#EDF5FC] text-[#06233B]';
            }
            if (this.isValidDeviceIdentifier()) {
                return 'border-[#059669] bg-[#D1FAE5] text-[#065F46]';
            }
            return this.isUpgradeOdp()
                ? 'border-[#0284C7] bg-[#E0F2FE] text-[#075985]'
                : 'border-[#7FA6C9] bg-[#EDF5FC] text-[#06233B]';
        },

        photo1Title() {
            if (!this.currentOdp()) {
                return '1. Foto MAC / SN ONT';
            }
            return this.isUpgradeOdp() ? '1. Foto SN ONT' : '1. Foto MAC ONT';
        },

        photo1Hint() {
            if (!this.currentOdp()) {
                return 'Label serial & MAC di belakang ONT';
            }
            return this.isUpgradeOdp()
                ? 'Label Serial Number (SN) di belakang ONT'
                : 'Label MAC Address di belakang ONT';
        },

        macHexCount() {
            return this.macInput.replace(/[^0-9A-Fa-f]/g, '').length;
        },

        cleanedSn() {
            return (this.macInput || '').trim().replace(/\s+/g, '').toUpperCase();
        },

        isValidDeviceIdentifier() {
            if (!this.currentOdp()) {
                return false;
            }
            if (this.isUpgradeOdp()) {
                const sn = this.cleanedSn();
                return !sn.includes(':') && /^[A-Z0-9][A-Z0-9\-_]{3,63}$/.test(sn);
            }
            return this.macHexCount() === 12;
        },

        formatDeviceIdentifierInput() {
            if (!this.currentOdp()) {
                this.macInput = this.macInput.replace(/\s+/g, '').toUpperCase().slice(0, 64);
                this.macError = '';
                delete this.fieldErrors.mac_address;
                return;
            }

            if (this.isUpgradeOdp()) {
                const compact = this.macInput.replace(/\s+/g, '').toUpperCase();
                // Reject colon-delimited MAC pasted into an upgraded ODP form so technicians enter the ONT SN.
                if (compact.includes(':')) {
                    this.macInput = compact.slice(0, 64);
                    this.macError = 'ODP upgrade menggunakan Serial Number (SN) ONT, bukan MAC Address.';
                    return;
                }

                const cleaned = compact.replace(/[^A-Z0-9\-_]/g, '').slice(0, 64);
                this.macInput = cleaned;
                if (cleaned.length > 0 && !/^[A-Z0-9][A-Z0-9\-_]{3,63}$/.test(cleaned)) {
                    this.macError = 'Serial Number (SN) ONT harus 4-64 karakter (huruf, angka, - atau _).';
                } else {
                    this.macError = '';
                    delete this.fieldErrors.mac_address;
                }
                return;
            }

            const rawHex = this.macInput.replace(/[^0-9A-Fa-f]/g, '').toUpperCase().slice(0, 12);
            const pairs = rawHex.match(/.{1,2}/g) || [];
            this.macInput = pairs.join(':');
            if (rawHex.length > 0 && rawHex.length !== 12) {
                this.macError = 'MAC Address harus tepat 12 digit heksadesimal (0-9, A-F).';
            } else {
                this.macError = '';
                delete this.fieldErrors.mac_address;
            }
        },

        normalizeDistanceUnit() {
            const val = (this.jarakKabel || '').trim();
            if (/^\d+$/.test(val)) {
                this.jarakKabel = `${val}m`;
            }
        },

        normalizeOpticalValue(rawVal) {
            const trimmed = (rawVal || '').trim().replace(',', '.');
            if (trimmed === '') return '';
            const match = trimmed.match(/^(-?\d+(?:\.\d+)?)/);
            if (!match) return trimmed;
            let num = parseFloat(match[1]);
            if (Number.isNaN(num)) return trimmed;
            if (num > 0 && num <= 45) {
                num = -num;
            }
            return `${num} dBm`;
        },

        opticalBadge(rawVal) {
            const trimmed = (rawVal || '').trim().replace(',', '.');
            const match = trimmed.match(/^(-?\d+(?:\.\d+)?)/);
            if (!match) return null;
            let num = parseFloat(match[1]);
            if (Number.isNaN(num)) return null;
            if (num > 0 && num <= 45) num = -num;

            if (num >= -22.9 && num <= -8) {
                return {
                    label: 'Sinyal Bagus',
                    classes: 'border-[#059669] bg-[#D1FAE5] text-[#065F46]',
                };
            }
            if (num >= -24.9 && num < -22.9) {
                return {
                    label: 'Batas Wajar',
                    classes: 'border-[#D97706] bg-[#FEF3C7] text-[#78350F]',
                };
            }
            return {
                label: 'Redaman Tinggi!',
                classes: 'border-[#DC2626] bg-[#FEE2E2] text-[#991B1B]',
            };
        },

        fetchCurrentGpsLocation() {
            if (!navigator.geolocation) {
                this.gpsError = true;
                this.gpsStatus = 'Browser perangkat tidak mendukung GPS otomatis. Tempel link Google Maps secara manual.';
                return;
            }

            this.fetchingGps = true;
            this.gpsError = false;
            this.gpsStatus = 'Mengambil titik koordinat GPS...';

            navigator.geolocation.getCurrentPosition(
                (position) => {
                    const lat = position.coords.latitude.toFixed(6);
                    const lng = position.coords.longitude.toFixed(6);
                    this.shareloc = `https://www.google.com/maps?q=${lat},${lng}`;
                    this.fetchingGps = false;
                    this.gpsError = false;
                    this.gpsStatus = `Koordinat GPS terisi (${lat}, ${lng}).`;
                    delete this.fieldErrors.shareloc;
                },
                () => {
                    this.fetchingGps = false;
                    this.gpsError = true;
                    this.gpsStatus = 'Gagal membaca lokasi GPS. Aktifkan izin lokasi atau tempel link Google Maps.';
                },
                {
                    enableHighAccuracy: true,
                    timeout: 10000,
                    maximumAge: 0,
                }
            );
        },

        triggerKtpScan() {
            const ktpInput = document.getElementById('foto_ktp_pelanggan');
            if (ktpInput) {
                ktpInput.click();
            }
        },

        unlockKtpName() {
            this.ktpNameLocked = false;
            this.ktpScanTone = 'warning';
            this.ktpScanStatus = 'Mode koreksi manual aktif. Pastikan ejaan nama sesuai KTP.';
            this.$nextTick(() => {
                document.getElementById('nama_pelanggan')?.focus();
            });
        },

        async scanKtpPhoto(file) {
            if (!this.ktpOcrEnabled || !this.ktpScanUrl || !file) {
                return;
            }

            this.scanningKtp = true;
            this.ktpScanTone = 'info';
            this.ktpScanStatus = 'Membaca nama pelanggan dari foto KTP...';

            try {
                const formData = new FormData();
                formData.append('foto_ktp_pelanggan', file, file.name || 'ktp.jpg');

                const response = await fetch(this.ktpScanUrl, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': this.csrfToken,
                    },
                    body: formData,
                });

                const payload = await response.json().catch(() => ({}));

                if (response.ok && payload && payload.ok === true && payload.nama) {
                    this.namaPelanggan = String(payload.nama);
                    this.ktpNameLocked = true;
                    delete this.fieldErrors.nama_pelanggan;
                    this.ktpScanTone = 'success';
                    this.ktpScanStatus = 'Nama terbaca otomatis dari KTP (foto KTP sudah ikut terlampir).';
                } else {
                    this.ktpNameLocked = false;
                    this.ktpScanTone = 'warning';
                    this.ktpScanStatus = (payload && payload.message)
                        ? String(payload.message)
                        : 'Nama tidak terbaca otomatis dari foto KTP. Silakan ketik manual atau foto ulang lebih jelas.';
                }
            } catch {
                this.ktpNameLocked = false;
                this.ktpScanTone = 'warning';
                this.ktpScanStatus = 'Gagal menghubungi layanan scan KTP. Silakan ketik nama pelanggan secara manual.';
            } finally {
                this.scanningKtp = false;
            }
        },

        async handlePhotoSelect(event, fieldName) {
            const input = event.target;
            const file = input.files && input.files[0] ? input.files[0] : null;

            if (this.photoPreviews[fieldName]) {
                URL.revokeObjectURL(this.photoPreviews[fieldName]);
            }

            if (!file) {
                this.photoPreviews[fieldName] = null;
                this.photoMeta[fieldName] = '';
                if (fieldName === 'foto_ktp_pelanggan') {
                    this.ktpNameLocked = false;
                    this.ktpScanStatus = '';
                }
                return;
            }

            delete this.fieldErrors[fieldName];
            this.compressingCount++;
            let readyFile = file;

            try {
                const finalFile = await this.compressImageFile(file);
                readyFile = finalFile;
                if (finalFile !== file && window.DataTransfer) {
                    const dt = new DataTransfer();
                    dt.items.add(finalFile);
                    input.files = dt.files;
                }
                this.photoPreviews[fieldName] = URL.createObjectURL(finalFile);
                const kb = Math.max(1, Math.round(finalFile.size / 1024));
                this.photoMeta[fieldName] = kb >= 1024 ? `${(kb / 1024).toFixed(1)} MB` : `${kb} KB`;
            } catch {
                readyFile = file;
                this.photoPreviews[fieldName] = URL.createObjectURL(file);
                const kb = Math.max(1, Math.round(file.size / 1024));
                this.photoMeta[fieldName] = `${kb} KB`;
            } finally {
                this.compressingCount = Math.max(0, this.compressingCount - 1);
            }

            if (fieldName === 'foto_ktp_pelanggan' && this.ktpOcrEnabled) {
                await this.scanKtpPhoto(readyFile);
            }
        },

        compressImageFile(file) {
            return new Promise((resolve) => {
                if (!file.type.startsWith('image/') || file.size <= 450 * 1024) {
                    resolve(file);
                    return;
                }

                const img = new Image();
                const objectUrl = URL.createObjectURL(file);

                img.onload = () => {
                    URL.revokeObjectURL(objectUrl);
                    const maxDim = 1600;
                    let { width, height } = img;

                    if (width > maxDim || height > maxDim) {
                        if (width >= height) {
                            height = Math.round((height * maxDim) / width);
                            width = maxDim;
                        } else {
                            width = Math.round((width * maxDim) / height);
                            height = maxDim;
                        }
                    }

                    const canvas = document.createElement('canvas');
                    canvas.width = width;
                    canvas.height = height;
                    const ctx = canvas.getContext('2d');
                    if (!ctx) {
                        resolve(file);
                        return;
                    }
                    ctx.drawImage(img, 0, 0, width, height);

                    canvas.toBlob(
                        (blob) => {
                            if (!blob || blob.size >= file.size) {
                                resolve(file);
                                return;
                            }
                            const baseName = file.name.replace(/\.[^.]+$/, '') || 'psb-photo';
                            const compressed = new File([blob], `${baseName}.jpg`, {
                                type: 'image/jpeg',
                                lastModified: Date.now(),
                            });
                            resolve(compressed);
                        },
                        'image/jpeg',
                        0.82
                    );
                };

                img.onerror = () => {
                    URL.revokeObjectURL(objectUrl);
                    resolve(file);
                };

                img.src = objectUrl;
            });
        },

        uploadedPhotosCount() {
            return Object.values(this.photoPreviews).filter(Boolean).length;
        },

        formattedTechnicianPreview() {
            const partner = (this.rekanTeknisi || '').trim();
            return partner ? `${this.userName}&${partner}` : this.userName;
        },

        liveTelegramPreview() {
            const odp = this.currentOdp();
            const paketName = this.paketMap[this.selectedPaketId] || '-';
            const salesObj = this.salesMap[this.selectedSalesId] || null;
            const defaultPppoeSalesCode = String(this.routingConfig.defaultPppoeSalesCode || '01');

            let poePreview = '[Menunggu Pilihan ODP]';
            if (odp) {
                const custCleanPppoe = (this.namaPelanggan || 'PELANGGAN').toUpperCase().replace(/[^A-Z0-9 ]/g, '').trim().replace(/\s+/g, '_') || 'PELANGGAN';
                const custCleanQueue = (this.namaPelanggan || 'PELANGGAN').toUpperCase().replace(/[^A-Z0-9 ]/g, '').trim().replace(/\s+/g, ' ') || 'PELANGGAN';

                if (odp.status_upgrade === 'upgrade') {
                    const salesPppoe = salesObj ? salesObj.kode_pppoe : defaultPppoeSalesCode;
                    poePreview = `${odp.kode_odp}_01_${salesPppoe}_XXXXX_${custCleanPppoe}`;
                } else {
                    const resolved = resolveStaticRoutingPreview(this.routingConfig, odp, paketName, salesObj);
                    poePreview = `[Auto-Claim IP: ${resolved.prefix}-XXXX-${custCleanQueue} @ ${resolved.router}]`;
                }
            }

            const lines = [];
            if (this.isNonTeam) {
                lines.push('[NON-TIM PSB]');
            }
            lines.push(`NAMA         : ${this.namaPelanggan || '-'}`);
            lines.push(`Alamat.      : ${this.alamat || '-'}`);
            lines.push(`SHARELOC     : ${this.shareloc || '-'}`);
            lines.push(`NO.TLP       : ${this.noTlp || '-'}`);
            lines.push(`ODP          : ${odp ? odp.nama_odp : '-'}`);
            lines.push(`PORT         : ${this.port || '-'}`);
            lines.push(`PAKET        : ${paketName}`);
            const deviceLabel = this.isUpgradeOdp() ? 'SN           ' : 'MAC          ';
            lines.push(`${deviceLabel}: ${this.macInput || '-'}`);
            lines.push(`POE/IP       : ${poePreview}`);
            lines.push(`BRAND ROUTER : ${this.brandRouter || '-'}`);
            lines.push(`JARAK KABEL  : ${this.jarakKabel || '-'}`);
            lines.push(`SIGNAL ODP   : ${this.signalOdp || '-'}`);
            lines.push(`SIGNAL ONT   : ${this.signalOnt || '-'}`);
            lines.push(`SALES        : ${salesObj ? salesObj.kode_ip : 'TANPA SALES'}`);
            lines.push(`NAMA TEKNISI : ${this.formattedTechnicianPreview()}`);
            lines.push('[AUTO-NOC]');
            return lines.join('\n');
        },

        handleFormSubmit(event) {
            if (this.submitting || this.compressingCount > 0 || this.scanningKtp) {
                event.preventDefault();
                return;
            }

            if (this.currentOdp() && !this.isValidDeviceIdentifier()) {
                event.preventDefault();
                if (this.isUpgradeOdp()) {
                    this.macError = this.cleanedSn().includes(':')
                        ? 'ODP upgrade menggunakan Serial Number (SN) ONT, bukan MAC Address.'
                        : 'Serial Number (SN) ONT wajib diisi (4-64 karakter) sebelum dikirim.';
                } else {
                    this.macError = 'MAC Address wajib berisi tepat 12 digit heksadesimal sebelum dikirim.';
                }
                document.getElementById('mac_address')?.focus();
                return;
            }

            // Progressive XHR upload preserves selected photos if server validation returns 422
            if (!window.XMLHttpRequest || !window.FormData) {
                this.submitting = true;
                return;
            }

            event.preventDefault();
            this.submitting = true;
            this.uploadProgress = 5;
            this.fieldErrors = {};

            const formEl = this.$refs.psbForm;
            const formData = new FormData(formEl);
            const xhr = new XMLHttpRequest();

            xhr.open('POST', formEl.action, true);
            xhr.setRequestHeader('Accept', 'application/json');
            xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');

            xhr.upload.onprogress = (e) => {
                if (e.lengthComputable && e.total > 0) {
                    this.uploadProgress = Math.min(98, Math.max(5, Math.round((e.loaded / e.total) * 100)));
                }
            };

            xhr.onload = () => {
                if (xhr.status >= 200 && xhr.status < 300) {
                    this.uploadProgress = 100;
                    try {
                        const data = JSON.parse(xhr.responseText);
                        window.location.assign(data.redirect || formEl.action);
                        return;
                    } catch {
                        window.location.reload();
                        return;
                    }
                }

                this.submitting = false;
                this.uploadProgress = 0;

                if (xhr.status === 422) {
                    try {
                        const payload = JSON.parse(xhr.responseText);
                        this.fieldErrors = payload.errors || {};
                        this.$nextTick(() => {
                            document.getElementById('psb-error-summary')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        });
                        return;
                    } catch {
                        // Fall through
                    }
                }

                this.fieldErrors = {
                    general: [`Gagal mengirim data PSB (Status ${xhr.status}). Periksa koneksi internet Anda lalu coba lagi.`],
                };
            };

            xhr.onerror = () => {
                this.submitting = false;
                this.uploadProgress = 0;
                this.fieldErrors = {
                    general: ['Koneksi jaringan terputus saat mengunggah. Foto Anda masih tersimpan di halaman ini, silakan tekan Kirim kembali.'],
                };
            };

            xhr.send(formData);
        },

        async copyResultToClipboard() {
            if (!this.resultCopyValue) return;
            try {
                if (navigator.clipboard && window.isSecureContext) {
                    await navigator.clipboard.writeText(this.resultCopyValue);
                } else {
                    const textArea = document.createElement('textarea');
                    textArea.value = this.resultCopyValue;
                    textArea.style.position = 'fixed';
                    textArea.style.left = '-9999px';
                    document.body.appendChild(textArea);
                    textArea.focus();
                    textArea.select();
                    document.execCommand('copy');
                    document.body.removeChild(textArea);
                }
                this.copied = true;
                setTimeout(() => {
                    this.copied = false;
                }, 2500);
            } catch {
                // Clipboard unavailable in restricted browser contexts
            }
        },
    };
};
