/**
 * CSP-safe Alpine components for the Industrial NOC shared shell
 * (collapsible desktop sidebar + floating rail tooltips) and NOC Dashboard detail drawer.
 */
const SIDEBAR_STORAGE_KEY = 'gn_noc_sidebar_collapsed';

function readStoredCollapse() {
    try {
        return window.localStorage.getItem(SIDEBAR_STORAGE_KEY) === '1';
    } catch {
        return false;
    }
}

function writeStoredCollapse(collapsed) {
    try {
        window.localStorage.setItem(SIDEBAR_STORAGE_KEY, collapsed ? '1' : '0');
    } catch {
        // Ignore storage errors in private browsing or restricted contexts.
    }
}

window.nocShellApp = function nocShellApp() {
    return {
        mobileMenuOpen: false,
        sidebarCollapsed: readStoredCollapse(),
        railTipVisible: false,
        railTipText: '',
        railTipTop: 0,
        railTipLeft: 0,

        init() {
            const hide = () => {
                this.railTipVisible = false;
            };
            window.addEventListener('scroll', hide, { passive: true });
            window.addEventListener('resize', hide);
        },

        toggleSidebar() {
            this.sidebarCollapsed = !this.sidebarCollapsed;
            writeStoredCollapse(this.sidebarCollapsed);
            this.railTipVisible = false;
        },

        showRailTip(event, label) {
            if (!this.sidebarCollapsed || !label) {
                return;
            }
            const target = event?.currentTarget;
            if (!target || typeof target.getBoundingClientRect !== 'function') {
                return;
            }
            const rect = target.getBoundingClientRect();
            this.railTipText = String(label);
            this.railTipLeft = Math.round(rect.right + 10);
            this.railTipTop = Math.round(rect.top + rect.height / 2);
            this.railTipVisible = true;
        },

        hideRailTip() {
            this.railTipVisible = false;
        },
    };
};

window.nocDashboardApp = function nocDashboardApp() {
    return {
        activePhotoModal: null,
        activePhotoIndex: 0,
        photoRotation: 0,
        activeOrderDetail: null,
        copiedField: '',

        openOrderDetail(payload) {
            this.activeOrderDetail = payload;
            this.copiedField = '';
        },

        closeOrderDetail() {
            this.activeOrderDetail = null;
            this.copiedField = '';
        },

        openPhotos(photoPayload, initialIndex = 0) {
            if (!photoPayload) return;
            this.activePhotoIndex = initialIndex;
            this.photoRotation = 0;
            this.activePhotoModal = photoPayload;
        },

        handleEscape() {
            if (this.activePhotoModal !== null) {
                this.activePhotoModal = null;
                return;
            }
            if (this.activeOrderDetail !== null) {
                this.closeOrderDetail();
            }
        },

        statusDotClass(status) {
            if (status === 'success') return 'bg-[#15803D]';
            if (status === 'failed') return 'bg-[#B91C1C]';
            if (status === 'pending') return 'bg-[#CA8A04]';
            if (status === 'unmatched') return 'bg-[#71717A]';
            return 'bg-[#A1A1AA]';
        },

        statusTextClass(status) {
            if (status === 'success') return 'text-[#15803D]';
            if (status === 'failed') return 'text-[#B91C1C]';
            if (status === 'pending') return 'text-[#A16207]';
            if (status === 'unmatched') return 'text-[#52525B]';
            return 'text-ink-muted';
        },

        statusLabel(status, kind = 'default') {
            if (status === 'success') return kind === 'sheet' ? 'OK' : 'Sukses';
            if (status === 'failed') return 'Gagal';
            if (status === 'pending') return 'Antre';
            if (status === 'unmatched') return 'Unmatched';
            if (status === 'skipped') return 'Skipped';
            return status || '-';
        },

        async copyValue(value, key) {
            if (!value) return;
            try {
                if (navigator.clipboard && window.isSecureContext) {
                    await navigator.clipboard.writeText(String(value));
                } else {
                    const textArea = document.createElement('textarea');
                    textArea.value = String(value);
                    textArea.style.position = 'fixed';
                    textArea.style.left = '-9999px';
                    document.body.appendChild(textArea);
                    textArea.focus();
                    textArea.select();
                    document.execCommand('copy');
                    document.body.removeChild(textArea);
                }
                this.copiedField = key;
                setTimeout(() => {
                    if (this.copiedField === key) {
                        this.copiedField = '';
                    }
                }, 1400);
            } catch {
                // Ignore clipboard errors in restricted contexts.
            }
        },
    };
};
