import TomSelect from 'tom-select';

const nativeSelectValueDescriptor = Object.getOwnPropertyDescriptor(
    HTMLSelectElement.prototype,
    'value'
);

/**
 * Enhance a native <select> element with TomSelect live search while keeping
 * two-way reactivity with Alpine.js x-model (including edit modals).
 */
export function enhanceSelectWithLiveSearch(select) {
    if (
        !(select instanceof HTMLSelectElement) ||
        select.tomselect ||
        select.hasAttribute('data-no-live-search') ||
        select.id === 'odp_id'
    ) {
        return;
    }

    const emptyOption = Array.from(select.options).find((opt) => opt.value === '');
    const placeholder =
        select.getAttribute('placeholder') ||
        (emptyOption ? emptyOption.textContent?.trim() : '') ||
        'Ketik untuk mencari...';

    let syncingFromTomSelect = false;

    const ts = new TomSelect(select, {
        create: false,
        allowEmptyOption: true,
        closeAfterSelect: true,
        maxOptions: null,
        dropdownParent: 'body',
        placeholder,
        searchField: ['text'],
        render: {
            no_results: (data, escape) =>
                `<div class="no-results px-3 py-2 text-xs font-semibold text-[#2C5270]">Tidak ditemukan hasil untuk "${escape(data.input)}"</div>`,
        },
        onChange() {
            syncingFromTomSelect = true;
            try {
                select.dispatchEvent(new Event('input', { bubbles: true }));
            } finally {
                syncingFromTomSelect = false;
            }
        },
    });

    // Bridge programmatic select.value updates (e.g. Alpine x-model in Edit modals) into TomSelect.
    if (nativeSelectValueDescriptor?.get && nativeSelectValueDescriptor?.set) {
        Object.defineProperty(select, 'value', {
            configurable: true,
            get() {
                return nativeSelectValueDescriptor.get.call(this);
            },
            set(nextValue) {
                nativeSelectValueDescriptor.set.call(this, nextValue);
                if (!syncingFromTomSelect && this.tomselect) {
                    const normalized = nextValue === null || nextValue === undefined ? '' : String(nextValue);
                    if (String(this.tomselect.getValue()) !== normalized) {
                        this.tomselect.setValue(normalized, true);
                    }
                }
            },
        });
    }

    // Ensure initial selected value is synced after Alpine initializes x-model.
    const initialVal = nativeSelectValueDescriptor?.get
        ? String(nativeSelectValueDescriptor.get.call(select) ?? '')
        : String(select.value ?? '');
    if (String(ts.getValue()) !== initialVal) {
        ts.setValue(initialVal, true);
    }
}

export function initLiveSearchSelects(root = document) {
    root.querySelectorAll('select').forEach((select) => {
        enhanceSelectWithLiveSearch(select);
    });
}
