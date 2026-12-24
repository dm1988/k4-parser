import { createFuelScoreDraft } from './offline-fuel-draft.js';
import { bindFuelDraftLifecycle } from './offline-fuel-lifecycle.js';
import { waypointFuelMonitor } from './waypoint-fuel-monitor.js';

export const offlineFuelScoreState = (calculator, scope, storageProvider) => {
    const monitor = waypointFuelMonitor(calculator);
    const draft = createFuelScoreDraft(calculator, scope, storageProvider);
    let unbindLifecycle = () => {};

    return {
        ...monitor,
        draftUnavailable: false,

        init() {
            const restored = draft.load();
            const startingFobPrefill = calculator.startingFobPrefill ?? '';
            this.draftUnavailable = !restored.available;
            this.startingFob = startingFobPrefill;

            if (restored.inputs !== null) {
                this.offTime = restored.inputs.offTime;
                this.waypoints.forEach((waypoint, index) => {
                    waypoint.ata = restored.inputs.waypoints[index].ata;
                    waypoint.actualFob = restored.inputs.waypoints[index].actualFob;
                });

                // A Starting FOB the pilot typed stays; one still equal to an earlier prefill follows the new ramp fuel.
                if (restored.inputs.startingFob !== (restored.inputs.startingFobPrefill ?? '')) {
                    this.startingFob = restored.inputs.startingFob;
                }
            }

            this.$watch('offTime', () => this.saveDraft());
            this.$watch('startingFob', () => this.saveDraft());
            this.$watch('waypoints', () => this.saveDraft());
            unbindLifecycle = bindFuelDraftLifecycle(this);
        },

        destroy() {
            unbindLifecycle();
        },

        saveDraft() {
            this.discardResetUndoAfterEdit();
            this.draftUnavailable = !draft.save(this);
        },

        reset() {
            if (!this.hasInputs()) {
                return;
            }

            monitor.reset.call(this);
            this.draftUnavailable = !draft.clear();
        },

        undoReset() {
            monitor.undoReset.call(this);
            this.saveDraft();
        },
    };
};
