import { isValidOffTime } from './waypoint-fuel-monitor.js';

const incompleteMessage = 'Complete the UTC time as HHMM, or clear it.';
const isValidUtcDate = (value) => /^\d{4}-\d{2}-\d{2}$/.test(value)
    && new Date(`${value}T00:00:00Z`).toISOString().slice(0, 10) === value;
const isIncomplete = (field) => field.validity?.badInput === true || field.dataset?.incomplete === 'true';

/**
 * One UTC timestamp entered as a date plus a 24-hour HHMM time, stored as Y-m-d\TH:i.
 */
export function createDelayTimestamp(field, defaultDate) {
    return {
        date: defaultDate,
        time: '',

        init() {
            const announceChange = () => this.$nextTick(() => this.$dispatch('delay-timestamp-input'));

            this.sync(this.$wire.inputs[field] ?? '');
            this.$watch('date', announceChange);
            this.$watch('time', announceChange);
            this.$wire.$watch(`inputs.${field}`, (value) => {
                if (value !== this.value()) {
                    this.sync(value ?? '');
                }
            });
        },

        sync(value) {
            const match = /^(\d{4}-\d{2}-\d{2})T(\d{2}):(\d{2})$/.exec(value);
            this.date = match ? match[1] : defaultDate;
            this.time = match ? `${match[2]}${match[3]}` : '';
        },

        error() {
            if (this.time.trim() === '') {
                return '';
            }

            if (!isValidOffTime(this.time.trim())) {
                return 'Enter the time as four-digit UTC (0000–2359).';
            }

            return isValidUtcDate(this.date) ? '' : 'Enter the UTC date.';
        },

        value() {
            const time = this.time.trim();

            if (time === '') {
                return '';
            }

            return this.error() === '' ? `${this.date}T${time.slice(0, 2)}:${time.slice(2)}` : null;
        },

        push() {
            const value = this.value();

            if (value !== null && value !== (this.$wire.inputs[field] ?? '')) {
                this.$wire.set(`inputs.${field}`, value);
            }
        },
    };
}

export function createFlightDelayForm({ documentObject = document, windowObject = window } = {}) {
    return {
        busy: false,
        clientError: '',
        editVersion: 0,
        allowedClick: null,
        allowNavigation: false,

        get fields() {
            return [...this.$root.querySelectorAll('[data-delay-input]')];
        },

        get dirty() {
            void this.editVersion;
            const saved = this.$wire.savedInputs;
            return this.fields.some((field) => isIncomplete(field)
                || field.value !== (saved[field.dataset.delayInput] ?? ''));
        },

        init() {
            this.clickListener = (event) => this.guardClick(event);
            this.navigateListener = (event) => this.guardNavigation(event);
            this.unloadListener = (event) => {
                if (this.dirty) {
                    event.preventDefault();
                    event.returnValue = '';
                }
            };
            documentObject.addEventListener('click', this.clickListener, true);
            documentObject.addEventListener('livewire:navigate', this.navigateListener);
            windowObject.addEventListener('beforeunload', this.unloadListener);
        },

        destroy() {
            documentObject.removeEventListener('click', this.clickListener, true);
            documentObject.removeEventListener('livewire:navigate', this.navigateListener);
            windowObject.removeEventListener('beforeunload', this.unloadListener);
        },

        inspectInput(event) {
            this.editVersion++;
            this.clientError = '';
            if (event.target.validity?.badInput) {
                event.stopImmediatePropagation();
                this.clientError = incompleteMessage;
            }
        },

        validateClient(event) {
            if (this.fields.some(isIncomplete)) {
                event?.preventDefault();
                event?.stopImmediatePropagation();
                this.clientError = incompleteMessage;
                return false;
            }
            return true;
        },

        async flush() {
            if (this.busy || !this.validateClient()) {
                return false;
            }
            this.busy = true;
            this.clientError = '';
            try {
                for (const field of this.fields) {
                    this.$wire.$set('inputs.' + field.dataset.delayInput, field.value, false);
                }
                return await this.$wire.savePending();
            } catch {
                this.clientError = 'Could not save. Your input is still here; retry before leaving.';
                return false;
            } finally {
                this.busy = false;
            }
        },

        async generateReport() {
            if (await this.flush()) {
                this.busy = true;
                try {
                    await this.$wire.generateReport();
                } catch {
                    this.clientError = 'Could not generate the report. Retry when the connection is restored.';
                } finally {
                    this.busy = false;
                }
            }
        },

        async guardClick(event) {
            const target = event.target?.closest?.('a[href], button');
            if (!target || this.$root.contains(target) || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
                return;
            }
            if (this.allowedClick === target) {
                this.allowedClick = null;
                return;
            }
            const action = target.getAttribute('wire:click') ?? '';
            const leavesForm = target.matches('a[href]') && target.target !== '_blank'
                || /^(selectTask\(|clearResults\b|extractAnotherFlightPlan\b)/.test(action);
            if (!leavesForm || !this.dirty) {
                return;
            }
            event.preventDefault();
            event.stopImmediatePropagation();
            if (await this.flush()) {
                this.allowedClick = target;
                target.click();
            }
        },

        async guardNavigation(event) {
            if (this.allowNavigation || !this.dirty) {
                return;
            }
            event.preventDefault();
            if (await this.flush()) {
                this.allowNavigation = true;
                if (event.detail.history) {
                    windowObject.location.replace(event.detail.url.toString());
                } else {
                    windowObject.Livewire.navigate(event.detail.url.toString());
                }
            }
        },
    };
}

export default function initializeFlightDelayForm() {
    document.addEventListener('alpine:init', () => {
        window.Alpine.data('flightDelayForm', () => createFlightDelayForm());
        window.Alpine.data('delayTimestamp', createDelayTimestamp);
    });
}
