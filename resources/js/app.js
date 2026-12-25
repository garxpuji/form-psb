import './bootstrap';
import './psb-form';
import './noc-shell';
import { applyAdminFormErrors } from './admin-form-errors';
import { initLiveSearchSelects } from './live-search-select';
import Alpine from 'alpinejs';
import focus from '@alpinejs/focus';
import TomSelect from 'tom-select';

Alpine.plugin(focus);

window.TomSelect = TomSelect;
window.Alpine = Alpine;

// CSP-safe confirmation handler replacing inline onsubmit="return confirm(...)" attributes.
document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement)) {
        return;
    }

    const confirmMessage = form.getAttribute('data-confirm');
    if (confirmMessage && !window.confirm(confirmMessage)) {
        event.preventDefault();
    }
});

const bootApp = () => {
    Alpine.start();
    initLiveSearchSelects();
    applyAdminFormErrors(Alpine);
};

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', bootApp);
} else {
    bootApp();
}
