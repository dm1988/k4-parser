const desktopMediaQuery = '(min-width: 1024px)';

export function createFlightPlanTaskMenu({ windowObject = window } = {}) {
    return {
        open: false,
        desktopViewport: null,
        viewportChangeListener: null,

        init() {
            this.desktopViewport = windowObject.matchMedia(desktopMediaQuery);
            this.viewportChangeListener = (event) => {
                if (event.matches) {
                    this.closeMenu({ restoreFocus: false });
                }
            };

            if (typeof this.desktopViewport.addEventListener === 'function') {
                this.desktopViewport.addEventListener('change', this.viewportChangeListener);
            } else {
                this.desktopViewport.addListener(this.viewportChangeListener);
            }
        },

        openMenu() {
            if (this.desktopViewport?.matches) {
                return;
            }

            this.open = true;
            this.afterNextRender(() => this.focusActiveTask());
        },

        selectTask() {
            this.closeMenu({ restoreFocus: false });
        },

        dismissMenu() {
            if (! this.open) {
                return;
            }

            this.closeMenu();
        },

        closeMenu({ restoreFocus = true } = {}) {
            const wasOpen = this.open;

            this.open = false;

            if (wasOpen && restoreFocus) {
                this.afterNextRender(() => this.$refs?.trigger?.focus());
            }
        },

        focusActiveTask() {
            const task = this.$refs?.taskList?.querySelector('[data-flight-plan-active-task]')
                ?? this.$refs?.taskList?.querySelector('[data-flight-plan-task-option]');

            task?.focus();
        },

        afterNextRender(callback) {
            if (typeof this.$nextTick === 'function') {
                this.$nextTick(callback);

                return;
            }

            callback();
        },

        destroy() {
            if (this.desktopViewport && this.viewportChangeListener) {
                if (typeof this.desktopViewport.removeEventListener === 'function') {
                    this.desktopViewport.removeEventListener('change', this.viewportChangeListener);
                } else {
                    this.desktopViewport.removeListener(this.viewportChangeListener);
                }
            }

            this.open = false;
        },
    };
}

export default function initializeFlightPlanTaskMenu() {
    let registered = false;
    const register = () => {
        if (registered) {
            return;
        }

        window.Alpine.data('flightPlanTaskMenu', createFlightPlanTaskMenu);
        registered = true;
    };

    if (window.Alpine) {
        register();

        return;
    }

    document.addEventListener('alpine:init', register, { once: true });
}
