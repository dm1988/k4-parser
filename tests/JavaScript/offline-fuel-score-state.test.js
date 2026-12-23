import assert from 'node:assert/strict';
import test from 'node:test';

import { offlineFuelScoreState } from '../../resources/js/offline-fuel-score-state.js';

const memoryStorage = () => {
    const items = new Map();

    return {
        getItem: (key) => (items.has(key) ? items.get(key) : null),
        setItem: (key, value) => items.set(key, String(value)),
        removeItem: (key) => items.delete(key),
        size: () => items.size,
        values: () => [...items.values()],
    };
};

test('reset clears the saved draft and undo saves the restored inputs again', () => {
    const storage = memoryStorage();
    const state = offlineFuelScoreState(
        { fuelUnit: 'lb', takeoffFuel: null, estimatedLandingFuel: null, waypoints: [{ identifier: 'TOC', coordinate: null }] },
        { ownerId: '1', flightPlanKey: 'key' },
        () => storage,
    );
    state.offTime = '0800';
    state.waypoints[0].actualFob = '140';
    state.saveDraft();

    state.reset();

    assert.equal(storage.size(), 0);
    assert.equal(state.canUndoReset(), true);

    state.undoReset();

    assert.equal(state.canUndoReset(), false);
    assert.equal(storage.size(), 1);
    assert.equal(JSON.parse(storage.values()[0]).offTime, '0800');
    assert.equal(JSON.parse(storage.values()[0]).waypoints[0].actualFob, '140');
});

test('saving an edit after reset discards the pending undo', () => {
    const storage = memoryStorage();
    const state = offlineFuelScoreState(
        { fuelUnit: 'lb', takeoffFuel: null, estimatedLandingFuel: null, waypoints: [] },
        { ownerId: '1', flightPlanKey: 'key' },
        () => storage,
    );
    state.offTime = '0800';
    state.reset();

    state.saveDraft();
    assert.equal(state.canUndoReset(), true);
    state.offTime = '09';
    state.saveDraft();

    assert.equal(state.canUndoReset(), false);
});
