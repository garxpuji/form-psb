import './bootstrap';
import './psb-form';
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

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => {
        Alpine.start();
    });
} else {
    Alpine.start();
}
