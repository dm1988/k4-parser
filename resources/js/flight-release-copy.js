const copyStatusTimeouts = new WeakMap();
const initializedDocuments = new WeakSet();
const copyStatusVisibleMilliseconds = 2000;
const copyStatusFadeMilliseconds = 300;

const showCopyStatus = (status, message) => {
    const existingTimeouts = copyStatusTimeouts.get(status);

    if (existingTimeouts) {
        window.clearTimeout(existingTimeouts.fadeTimeout);
        window.clearTimeout(existingTimeouts.clearTimeout);
    }

    status.textContent = message;
    status.classList.remove('opacity-0');
    status.classList.add('opacity-100');

    const fadeTimeout = window.setTimeout(() => {
        status.classList.remove('opacity-100');
        status.classList.add('opacity-0');
    }, copyStatusVisibleMilliseconds);

    const clearTimeout = window.setTimeout(() => {
        status.textContent = '';
    }, copyStatusVisibleMilliseconds + copyStatusFadeMilliseconds);

    copyStatusTimeouts.set(status, { fadeTimeout, clearTimeout });
};

const copySelectedField = (field) => {
    field.hidden = false;
    field.focus({ preventScroll: true });
    field.select();

    // Only request a legacy copy when the entire intended value is selected.
    return document.activeElement === field
        && field.selectionStart === 0
        && field.selectionEnd === field.value.length
        && document.execCommand?.('copy');
};

export default function initializeFlightReleaseCopyButtons() {
    if (initializedDocuments.has(document)) {
        return;
    }

    initializedDocuments.add(document);

    document.addEventListener('click', async (event) => {
        const target = event.target;

        if (! target || typeof target.closest !== 'function') {
            return;
        }

        const button = target.closest('[data-copy-target]');

        if (! button) {
            return;
        }

        const status = document.getElementById(button.dataset.copyStatus);

        if (! status) {
            return;
        }

        const output = document.getElementById(button.dataset.copyTarget);
        const text = output?.value ?? output?.textContent?.trim();
        const label = button.dataset.copyLabel ?? 'Value';

        if (! text) {
            showCopyStatus(status, `Unable to copy ${label.toLowerCase()}.`);

            return;
        }

        try {
            await navigator.clipboard.writeText(text);
        } catch {
            if (typeof output.select !== 'function') {
                showCopyStatus(status, `Unable to copy ${label.toLowerCase()}.`);

                return;
            }

            const wasHidden = output.hidden;
            let copied = false;

            try {
                copied = copySelectedField(output);
            } catch {
                // Some browsers disable both clipboard APIs.
            }

            if (! copied) {
                showCopyStatus(status, 'Copy manually from the text field.');

                return;
            }

            output.hidden = wasHidden;
            button.focus?.({ preventScroll: true });
        }

        showCopyStatus(status, `${label} copied.`);
    }, { capture: true });
}
