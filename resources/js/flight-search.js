const DEBOUNCE_MS = 200;
const MIN_LENGTH = 2;

/**
 * The header search field: a short list of matches while typing, keyboard selection, and
 * Enter for the full results page. Responses that arrive after a newer keystroke are dropped.
 */
export function createFlightSearchField({
    url,
    query = '',
    expanded = false,
    fetchImpl = (...args) => window.fetch(...args),
    windowObject = window,
    setTimer = (callback, ms) => setTimeout(callback, ms),
    clearTimer = (id) => clearTimeout(id),
} = {}) {
    let timer = null;
    let sequence = 0;
    let controller = null;

    return {
        query,
        results: [],
        total: 0,
        href: null,
        hint: '',
        open: false,
        loading: false,
        active: -1,
        expanded,

        get optionCount() {
            return this.results.length + (this.total > 0 ? 1 : 0);
        },

        optionId(index) {
            return index < 0 ? null : `flight-search-option-${index}`;
        },

        changed() {
            clearTimer(timer);
            const term = this.query.trim();
            if (term.length < MIN_LENGTH) {
                controller?.abort();
                sequence++;
                this.reset();
                return;
            }
            timer = setTimer(() => this.lookup(term), DEBOUNCE_MS);
        },

        async lookup(term) {
            const current = ++sequence;
            controller?.abort();
            controller = typeof AbortController === 'undefined' ? null : new AbortController();
            this.loading = true;

            try {
                const response = await fetchImpl(`${url}?${new URLSearchParams({ q: term })}`, {
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                    signal: controller?.signal,
                });
                if (current !== sequence) return;
                if (response.status === 422) {
                    this.show([], 0, null, 'Try a flight number, airport, tail number, or date.');
                    return;
                }
                if (!response.ok) {
                    this.show([], 0, null, 'Quick results are unavailable. Press Enter to search.');
                    return;
                }
                const body = await response.json();
                if (current !== sequence) return;
                this.show(body.results, body.total, body.href, body.total === 0 ? 'No saved flights match. Press Enter for advanced search.' : '');
            } catch (error) {
                if (current !== sequence || error?.name === 'AbortError') return;
                this.show([], 0, null, 'Quick results are unavailable. Press Enter to search.');
            } finally {
                if (current === sequence) this.loading = false;
            }
        },

        show(results, total, href, hint) {
            this.results = results;
            this.total = total;
            this.href = href;
            this.hint = hint;
            this.active = -1;
            this.open = true;
        },

        reset() {
            this.results = [];
            this.total = 0;
            this.href = null;
            this.hint = '';
            this.active = -1;
            this.open = false;
            this.loading = false;
        },

        reopen() {
            if (this.results.length > 0 || this.hint !== '') this.open = true;
        },

        close() {
            this.open = false;
            this.active = -1;
        },

        move(step) {
            if (!this.open) {
                this.reopen();
                return;
            }
            const count = this.optionCount;
            if (count === 0) return;
            this.active = this.active < 0 && step < 0 ? count - 1 : (this.active + step + count) % count;
        },

        hrefAt(index) {
            return index < this.results.length ? this.results[index].href : this.href;
        },

        /** Enter opens the highlighted match; otherwise the form submits to the full results. */
        choose(event) {
            if (!this.open || this.active < 0) return;
            event.preventDefault();
            windowObject.location.assign(this.hrefAt(this.active));
        },

        escape(input) {
            if (this.open) {
                this.close();
                return;
            }
            if (this.expanded) {
                this.expanded = false;
                input.blur();
            }
        },
    };
}

export default function initializeFlightSearch() {
    const register = () => window.Alpine.data('flightSearchField', (config) => createFlightSearchField(config));
    if (window.Alpine) {
        register();
    } else {
        document.addEventListener('alpine:init', register, { once: true });
    }
}
