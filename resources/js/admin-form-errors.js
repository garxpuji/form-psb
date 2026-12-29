/**
 * Links server validation errors on NOC admin forms to the fields that caused them.
 *
 * Every admin form posts a hidden `_form` key ("create", "import", or "edit-<id>"). After a
 * failed submit the layout exposes that key with the errors and old input, and this module
 * reopens the right modal or panel, restores what was typed, and marks each invalid field.
 */

/** Rules that validate a value derived from a differently named control. */
const FIELD_ALIASES = {
    sales_id: 'sales_selector',
};

function findControl(form, field) {
    const controls = Array.from(form.elements).filter((control) => control.type !== 'hidden');
    return controls.find((control) => control.name === field)
        || controls.find((control) => control.name === FIELD_ALIASES[field])
        || null;
}

/** Restore old input through the events Alpine x-model listens for. */
function restoreOldInput(form, old) {
    Array.from(form.elements).forEach((control) => {
        if (!control.name || ['hidden', 'password', 'file', 'submit', 'button'].includes(control.type)) {
            return;
        }

        if (control.type === 'checkbox') {
            // Browsers omit unchecked boxes, so a missing key means "off".
            control.checked = ['1', 'on', 'true'].includes(String(old[control.name] ?? ''));
            control.dispatchEvent(new Event('change', { bubbles: true }));
            return;
        }

        if (control.name in old) {
            control.value = old[control.name] ?? '';
            control.dispatchEvent(new Event(control instanceof HTMLSelectElement ? 'change' : 'input', { bubbles: true }));
        }
    });
}

function placeError(form, control, message) {
    const field = control.closest('[data-field]');
    if (field) {
        field.append(message);
    } else if (control.type === 'file') {
        // The upload row is a flex container, so the message goes below the whole row.
        form.append(message);
        form.classList.add('flex-wrap');
        message.classList.add('w-full');
    } else if (control.type === 'checkbox') {
        control.closest('label').after(message);
    } else {
        (control.tomselect?.wrapper ?? control).after(message);
    }
}

function markInvalid(form, control, messages) {
    const error = document.createElement('p');
    error.id = `err-${control.id || control.name}`;
    error.className = 'mt-1 whitespace-normal text-xs font-medium text-[#B91C1C]';
    error.textContent = messages.join(' ');
    placeError(form, control, error);

    const describedBy = control.getAttribute('aria-describedby');
    control.setAttribute('aria-describedby', [error.id, describedBy].filter(Boolean).join(' '));
    control.setAttribute('aria-invalid', 'true');

    const clear = () => {
        control.removeAttribute('aria-invalid');
        if (describedBy) {
            control.setAttribute('aria-describedby', describedBy);
        } else {
            control.removeAttribute('aria-describedby');
        }
        error.remove();
        control.removeEventListener('input', clear);
        control.removeEventListener('change', clear);
    };
    control.addEventListener('input', clear);
    control.addEventListener('change', clear);
}

function focusControl(control) {
    const select = control.tomselect;
    if (!select) {
        control.focus();
        return;
    }

    // Focus without opening the dropdown, which would cover the error message.
    const { openOnFocus } = select.settings;
    select.settings.openOnFocus = false;
    select.control_input.focus();
    select.settings.openOnFocus = openOnFocus;
}

/**
 * A reopened panel becomes visible, and x-trap focuses a reopened modal's first button, a moment
 * after the click. Wait for both before taking over. Polling also works in a background tab,
 * where focus events never fire.
 */
function focusWhenReady(form, control, attempts = 50) {
    const dialog = form.closest('[role="dialog"]');
    const isVisible = form.getClientRects().length > 0;
    if (isVisible && (!dialog || dialog.contains(document.activeElement))) {
        focusControl(control);
    } else if (attempts > 0) {
        setTimeout(() => focusWhenReady(form, control, attempts - 1), 20);
    }
}

export function applyAdminFormErrors(Alpine) {
    const summary = document.getElementById('admin-error-summary');
    if (!summary?.dataset.formErrors) {
        return;
    }

    const { form: formKey, errors, old } = JSON.parse(summary.dataset.formErrors);
    const opener = document.querySelector(`[data-opens-form="${CSS.escape(formKey)}"]`);
    if (opener) {
        // Focus first so that closing the modal returns focus to the button that opens it.
        opener.focus();
        opener.click();
    }

    Alpine.nextTick(() => {
        const form = Array.from(document.querySelectorAll('input[name="_form"]'))
            .find((input) => input.value === formKey)?.form;
        if (!form) {
            return;
        }

        restoreOldInput(form, old);

        const invalid = new Set();
        Object.entries(errors).forEach(([field, messages]) => {
            const control = findControl(form, field);
            if (control && !invalid.has(control)) {
                markInvalid(form, control, messages);
                invalid.add(control);
            }
        });

        // Focus in visual order, not in the order the rules are declared.
        const first = Array.from(form.elements).find((control) => invalid.has(control));
        if (first) {
            focusWhenReady(form, first);
        }
    });
}
