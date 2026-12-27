import assert from 'node:assert/strict';
import test from 'node:test';

import {
    calculatePlannedEta,
    calculateEtaAtaDifference,
    calculateActualBurn,
    calculateBurnVariance,
    calculatePlannedCumulativeBurn,
    calculateEstimatedDestinationFuel,
    calculateFobVariance,
    isValidOffTime,
    parseFuelInput,
    waypointFuelMonitor,
} from '../../resources/js/waypoint-fuel-monitor.js';

test('validates optional off time as an exact 24-hour HHMM value', () => {
    for (const valid of ['0000', '0715', '2359']) {
        assert.equal(isValidOffTime(valid), true);
    }

    for (const invalid of ['', '2400', '1260', '930', '09:30', 'abcd']) {
        assert.equal(isValidOffTime(invalid), false);
    }
});

test('calculates planned UTC ETA with midnight rollover', () => {
    assert.equal(calculatePlannedEta('2350', 20), '0010');
    assert.equal(calculatePlannedEta('0000', 0), '0000');
});

test('does not calculate ETA without a confirmed cumulative duration', () => {
    assert.equal(calculatePlannedEta('1200', null), null);

    const monitor = waypointFuelMonitor({ fuelUnit: 'lb', takeoffFuel: null, waypoints: [{ cumulativeDurationMinutes: null }] });
    monitor.offTime = '1200';

    assert.equal(monitor.plannedEta(monitor.waypoints[0]), 'Unable to calculate');
    assert.match(monitor.etaReason(monitor.waypoints[0]), /Cumulative duration/);
});

test('ETA calculation does not require starting FOB', () => {
    const monitor = waypointFuelMonitor({ fuelUnit: 'lb', takeoffFuel: null, estimatedLandingFuel: null, waypoints: [{ cumulativeDurationMinutes: 20 }] });
    monitor.offTime = '2350';

    assert.equal(monitor.startingFob, '');
    assert.equal(monitor.plannedEta(monitor.waypoints[0]), '0010');
});

test('TOC and TOD use their own cumulative durations for UTC ETA without coordinates', () => {
    const monitor = waypointFuelMonitor({
        fuelUnit: 'lb',
        takeoffFuel: { amount: 186000, unit: 'lb' },
        estimatedLandingFuel: null,
        waypoints: [
            { identifier: 'TOC', displayLabel: 'TOC', kind: 'toc', coordinate: null, cumulativeDurationMinutes: 15 },
            { identifier: 'TOD', displayLabel: 'TOD', kind: 'tod', coordinate: null, cumulativeDurationMinutes: 174 },
        ],
    });

    assert.deepEqual(monitor.waypoints.map((waypoint) => monitor.plannedEta(waypoint)), ['—', '—']);
    monitor.offTime = '2350';
    assert.equal(monitor.startingFob, '');
    assert.deepEqual(monitor.waypoints.map((waypoint) => monitor.plannedEta(waypoint)), ['0005', '0244']);

    monitor.waypoints[1].cumulativeDurationMinutes = null;
    assert.equal(monitor.plannedEta(monitor.waypoints[1]), 'Unable to calculate');
    assert.match(monitor.etaReason(monitor.waypoints[1]), /Cumulative duration/);
});

test('compares ETA and ATA with signed UTC minutes across midnight', () => {
    assert.equal(calculateEtaAtaDifference('1200', '1150'), 10);
    assert.equal(calculateEtaAtaDifference('1200', '1215'), -15);
    assert.equal(calculateEtaAtaDifference('0010', '2350'), 20);
    assert.equal(calculateEtaAtaDifference('2350', '0010'), -20);
    assert.equal(calculateEtaAtaDifference('1200', '1200'), 0);
    assert.equal(calculateEtaAtaDifference('0000', '1200'), null);
    assert.equal(calculateEtaAtaDifference('1200', '2400'), null);
});

test('shows waypoint time difference only after a valid ATA and explains unavailable plans', () => {
    const monitor = waypointFuelMonitor({
        fuelUnit: 'lb',
        takeoffFuel: null,
        estimatedLandingFuel: null,
        waypoints: [{ cumulativeDurationMinutes: 20 }],
    });
    const waypoint = monitor.waypoints[0];

    assert.equal(monitor.hasValidAta(waypoint), false);
    monitor.offTime = '2350';
    waypoint.ata = '2355';
    assert.equal(monitor.hasValidAta(waypoint), true);
    assert.equal(monitor.etaAtaDifference(waypoint), 15);
    assert.equal(monitor.etaAtaLabel(waypoint), '15 min early');
    waypoint.ata = '0025';
    assert.equal(monitor.etaAtaLabel(waypoint), '15 min late');
    waypoint.ata = '0010';
    assert.equal(monitor.etaAtaLabel(waypoint), 'On time');
    monitor.offTime = '';
    assert.equal(monitor.etaAtaDifference(waypoint), null);
    assert.match(monitor.etaAtaReason(waypoint), /Enter Off time/);
});

test('calculates signed FOB and cumulative burn variances with explicit zero values', () => {
    assert.equal(calculateFobVariance('120.5', { amount: 100250, unit: 'lb' }), 20250);
    assert.equal(calculateFobVariance('80000', { amount: 100000, unit: 'lb' }), -20000);
    assert.equal(calculateFobVariance('0', { amount: 0, unit: 'kg' }), 0);
    assert.equal(calculatePlannedCumulativeBurn('0050'), 5000);
    assert.equal(calculatePlannedCumulativeBurn('0000'), 0);
    assert.equal(calculateBurnVariance('20000', '17000', '0050'), 2000);
    assert.equal(calculateBurnVariance('20000', '8000', '0100'), -2000);
    assert.equal(calculateBurnVariance('0', '0', '0000'), 0);
    assert.equal(parseFuelInput('0.5'), 0.5);
    assert.equal(calculateActualBurn('150', '120'), 30);
});

test('interprets short pound entries as thousands and long pound or kilogram entries as exact amounts', () => {
    for (const [input, pounds] of [
        ['0', 0], ['5', 5000], ['85', 85000], ['125', 125000], ['999', 999000],
        ['0.5', 500], ['85.5', 85500], ['125.25', 125250], [' 85.5 ', 85500],
        ['1000', 1000], ['85000', 85000], ['85000.5', 85000.5], ['0085', 85],
    ]) {
        assert.equal(parseFuelInput(input, 'lb'), pounds, input);
        assert.equal(parseFuelInput(input, 'kg'), Number(input), input);
    }

    for (const input of ['', '-85', '85.', '.5', '85,000', '1e3', 'Infinity', '9'.repeat(400)]) {
        assert.equal(parseFuelInput(input, 'lb'), null, input);
    }
});

test('short pound entries convert to exact pounds without floating-point remainders', () => {
    const monitor = waypointFuelMonitor({
        fuelUnit: 'lb',
        takeoffFuel: { amount: 128200, unit: 'lb' },
        estimatedLandingFuel: { amount: 12300, unit: 'lb' },
        waypoints: [{ tbo: '0000', remainingFuel: { amount: 64900, unit: 'lb' } }],
    });
    const waypoint = monitor.waypoints[0];

    for (const [input, pounds] of [['16.1', 16100], ['32.3', 32300], ['64.9', 64900], ['128.2', 128200], ['147.9', 147900]]) {
        assert.equal(parseFuelInput(input, 'lb'), pounds, input);
    }

    monitor.startingFob = '128.2';
    waypoint.actualFob = '128200';
    assert.equal(monitor.actualBurn(waypoint), 0);
    assert.equal(monitor.burnReason(waypoint), '');
    waypoint.actualFob = '64.9';
    assert.equal(monitor.fobVariance(waypoint), 0);
    assert.equal(monitor.varianceLabel(monitor.fobVariance(waypoint)), '0 LB');
});

test('on-plan readings explain nothing while every comparison is calculable', () => {
    const monitor = waypointFuelMonitor({
        fuelUnit: 'lb',
        takeoffFuel: { amount: 176000, unit: 'lb' },
        estimatedLandingFuel: { amount: 12300, unit: 'lb' },
        waypoints: [{ identifier: 'TOC', tbo: '0281', cumulativeDurationMinutes: 22, remainingFuel: { amount: 147900, unit: 'lb' } }],
    });
    const waypoint = monitor.waypoints[0];
    monitor.offTime = '0800';
    monitor.startingFob = '176';
    waypoint.ata = '0822';

    for (const actualFob of ['147.9', '147900']) {
        waypoint.actualFob = actualFob;

        assert.equal(monitor.fobVariance(waypoint), 0);
        assert.equal(monitor.fobReason(waypoint), '');
        assert.equal(monitor.burnVariance(waypoint), 0);
        assert.equal(monitor.burnReason(waypoint), '');
        assert.equal(monitor.estimatedDestinationFuel(waypoint), 12300);
        assert.equal(monitor.destinationReason(waypoint), '');
        assert.equal(monitor.etaAtaDifference(waypoint), 0);
        assert.equal(monitor.etaAtaReason(waypoint), '');
    }
});

test('fuel reasons remain for comparisons that genuinely cannot be calculated', () => {
    const monitor = waypointFuelMonitor({
        fuelUnit: 'lb',
        takeoffFuel: { amount: 176000, unit: 'lb' },
        estimatedLandingFuel: { amount: 150000, unit: 'lb' },
        waypoints: [{ tbo: '0281', remainingFuel: { amount: 67000, unit: 'kg' } }],
    });
    const waypoint = monitor.waypoints[0];
    monitor.startingFob = '176';
    waypoint.actualFob = '147.9';

    assert.equal(monitor.fobReason(waypoint), 'Fuel units do not match.');
    assert.equal(monitor.burnReason(waypoint), '');
    waypoint.remainingFuel = { amount: 147900, unit: 'lb' };
    assert.equal(monitor.fobReason(waypoint), '');
    assert.equal(monitor.destinationReason(waypoint), 'Confirmed fuel values or projected fuel are inconsistent.');
});

test('mixed short and exact pound entries agree across fuel, burn, and destination calculations', () => {
    const monitor = waypointFuelMonitor({
        fuelUnit: 'lb',
        takeoffFuel: { amount: 150000, unit: 'lb' },
        estimatedLandingFuel: { amount: 30000, unit: 'lb' },
        waypoints: [{ tbo: '0300', remainingFuel: { amount: 120000, unit: 'lb' } }],
    });
    const waypoint = monitor.waypoints[0];

    for (const [starting, actual] of [['150', '125.5'], ['150000', '125.5'], ['150', '125500'], ['150000', '125500']]) {
        monitor.startingFob = starting;
        waypoint.actualFob = actual;

        assert.equal(monitor.fuelInputLabel(starting), '150,000 LB');
        assert.equal(monitor.fuelInputLabel(actual), '125,500 LB');
        assert.equal(monitor.fobVariance(waypoint), 5500);
        assert.equal(monitor.actualBurn(waypoint), 24500);
        assert.equal(monitor.burnVariance(waypoint), 5500);
        assert.equal(monitor.destinationLabel(waypoint), '35,500 LB');
    }

    assert.equal(monitor.fuelInputLabel(''), '');
    assert.equal(monitor.fuelInputLabel('invalid'), '');
    monitor.fuelUnit = 'kg';
    assert.equal(monitor.fuelInputLabel('125.5'), '125.5 KG');
    monitor.fuelUnit = null;
    assert.equal(monitor.fuelInputLabel('125.5'), '');
});

test('uses starting FOB for cumulative burn at every waypoint even when earlier AFOB is missing', () => {
    const monitor = waypointFuelMonitor({
        fuelUnit: 'lb',
        takeoffFuel: { amount: 20000, unit: 'lb' },
        estimatedLandingFuel: { amount: 5000, unit: 'lb' },
        waypoints: [
            { tbo: '0050', remainingFuel: { amount: 15000, unit: 'lb' } },
            { tbo: '0100', remainingFuel: { amount: 10000, unit: 'lb' } },
        ],
    });
    monitor.startingFob = '20000';
    monitor.waypoints[0].actualFob = '17000';
    monitor.waypoints[1].actualFob = '11000';
    monitor.waypoints[0].ata = '1200';

    assert.equal(monitor.plannedBurnLabel(monitor.waypoints[0]), '0050 · 5,000 LB');
    assert.equal(monitor.burnVariance(monitor.waypoints[0]), 2000);
    assert.equal(monitor.actualBurn(monitor.waypoints[0]), 3000);
    assert.equal(monitor.actualBurn(monitor.waypoints[1]), 9000);
    assert.equal(monitor.burnVariance(monitor.waypoints[1]), 1000);
    assert.equal(monitor.estimatedDestinationFuel(monitor.waypoints[1]), 6000);
    assert.equal(monitor.varianceLabel(10), '+10 LB');
    assert.equal(monitor.varianceLabel(-10), '−10 LB');
    assert.equal(monitor.varianceClasses(10), 'text-emerald-700 dark:text-emerald-400');
    assert.equal(monitor.varianceClasses(-10), 'text-red-700 dark:text-red-400');

    monitor.waypoints[0].actualFob = '';
    assert.equal(monitor.actualBurn(monitor.waypoints[1]), 9000);
    assert.equal(monitor.burnVariance(monitor.waypoints[1]), 1000);

    monitor.reset();
    assert.equal(monitor.startingFob, '');
    assert.equal(monitor.waypoints[0].ata, '');
    assert.equal(monitor.waypoints[0].actualFob, '');
    assert.equal(monitor.waypoints[1].actualFob, '');
});

test('withholds fuel comparisons when source data or actual readings are unusable', () => {
    const remaining = { amount: 50000, unit: 'lb' };

    for (const invalid of ['', '-1', 'abc', '1e3', 'Infinity']) {
        assert.equal(calculateFobVariance(invalid, remaining), null);
        assert.equal(calculateEstimatedDestinationFuel(invalid, remaining, { amount: 20, unit: 'lb' }), null);
    }

    assert.equal(calculateFobVariance('80', null), null);
    assert.equal(calculatePlannedCumulativeBurn(null), null);
    assert.equal(calculatePlannedCumulativeBurn('----'), null);
    assert.equal(calculateBurnVariance('100', '80', null), null);
    assert.equal(calculateBurnVariance('50', '60', '0001'), null);
    assert.equal(calculateActualBurn('50', '60'), null);
    assert.equal(calculateEstimatedDestinationFuel('80', remaining, null), null);
    assert.equal(calculateEstimatedDestinationFuel('80', remaining, { amount: 20, unit: 'kg' }), null);
    assert.equal(calculateEstimatedDestinationFuel('80', remaining, { amount: 60000, unit: 'lb' }), null);
    assert.equal(calculateEstimatedDestinationFuel('10', remaining, { amount: 20000, unit: 'lb' }), null);
});

test('explains why cumulative burn cannot be compared without starting FOB or TBO', () => {
    const monitor = waypointFuelMonitor({
        fuelUnit: 'lb',
        takeoffFuel: { amount: 10000, unit: 'lb' },
        estimatedLandingFuel: null,
        waypoints: [{ tbo: null, remainingFuel: { amount: 9000, unit: 'lb' } }],
    });
    const waypoint = monitor.waypoints[0];
    waypoint.actualFob = '9000';

    assert.equal(monitor.actualBurn(waypoint), null);
    assert.equal(monitor.burnReason(waypoint), 'Enter starting FOB.');
    monitor.startingFob = '8000';
    assert.equal(monitor.burnReason(waypoint), 'AFOB exceeds starting FOB.');
    monitor.startingFob = '10000';
    assert.equal(monitor.actualBurn(waypoint), 1000);
    assert.equal(monitor.burnVariance(waypoint), null);
    assert.equal(monitor.burnReason(waypoint), 'TBO is not present in this release.');
    waypoint.tbo = '0010';
    assert.equal(monitor.burnVariance(waypoint), 0);

    monitor.fuelUnit = null;
    assert.equal(monitor.plannedBurnLabel(waypoint), '0010 · release fuel unit unavailable');
    assert.equal(monitor.actualBurn(waypoint), null);
    assert.equal(monitor.burnReason(waypoint), 'Release fuel unit is not present.');
});

test('calculator reset clears ephemeral inputs', () => {
    const monitor = waypointFuelMonitor({ fuelUnit: 'lb', takeoffFuel: { amount: 100, unit: 'lb' }, estimatedLandingFuel: null, waypoints: [] });
    monitor.offTime = '2359';
    monitor.startingFob = '100';
    monitor.reset();

    assert.equal(monitor.offTime, '');
    assert.equal(monitor.startingFob, '');
});

test('separates summary values from muted units without inventing missing values', () => {
    const monitor = waypointFuelMonitor({
        fuelUnit: 'lb',
        takeoffFuel: null,
        estimatedLandingFuel: { amount: 20000, unit: 'lb' },
        waypoints: [{ cumulativeDurationMinutes: 0, remainingFuel: { amount: 100250, unit: 'lb' } }],
    });
    const waypoint = monitor.waypoints[0];

    assert.equal(monitor.durationValue(0), '0');
    assert.equal(monitor.durationUnit(0), 'min');
    assert.equal(monitor.durationValue(null), '—');
    assert.equal(monitor.durationUnit(null), '');
    assert.equal(monitor.sourceFuelValue(waypoint.remainingFuel), '100,250');
    assert.equal(monitor.sourceFuelUnit(waypoint.remainingFuel), 'LB');
    assert.equal(monitor.sourceFuelValue(null), '—');
    assert.equal(monitor.sourceFuelUnit(null), '');
    assert.equal(monitor.destinationValue(waypoint), '—');
    assert.equal(monitor.destinationUnit(waypoint), '');

    waypoint.actualFob = '110.5';
    assert.equal(monitor.destinationValue(waypoint), '30,250');
    assert.equal(monitor.destinationUnit(waypoint), 'LB');
    waypoint.actualFob = 'invalid';
    assert.equal(monitor.destinationValue(waypoint), 'Unable to calculate');
    assert.equal(monitor.destinationUnit(waypoint), '');
});

test('empty inputs keep each waypoint compact without calculation prompts', () => {
    const monitor = waypointFuelMonitor({
        fuelUnit: 'lb',
        takeoffFuel: { amount: 150000, unit: 'lb' },
        estimatedLandingFuel: { amount: 30000, unit: 'lb' },
        waypoints: [
            { identifier: 'FIX01', cumulativeDurationMinutes: 10, remainingFuel: { amount: 120000, unit: 'lb' } },
            { identifier: 'FIX02', cumulativeDurationMinutes: 20, remainingFuel: { amount: 100000, unit: 'lb' } },
        ],
    });
    const waypoint = monitor.waypoints[0];

    assert.equal(monitor.waypoints.every((item) => item.expanded === false), true);
    assert.equal(monitor.plannedEta(waypoint), '—');
    assert.equal(monitor.etaReason(waypoint), '');
    assert.equal(monitor.hasActualFob(waypoint), false);
    assert.equal(monitor.fobReason(waypoint), '');
    assert.equal(monitor.burnReason(waypoint), '');
    assert.equal(monitor.destinationLabel(waypoint), '—');
    assert.equal(monitor.destinationReason(waypoint), '');

    monitor.toggleWaypoint(waypoint);
    assert.equal(waypoint.expanded, true);
    assert.equal(monitor.waypoints[1].expanded, false);
    waypoint.actualFob = '130';
    assert.equal(monitor.hasActualFob(waypoint), true);
    assert.equal(monitor.destinationLabel(waypoint), '40,000 LB');
    monitor.toggleWaypoint(waypoint);
    assert.equal(waypoint.expanded, false);
    assert.equal(waypoint.actualFob, '130');

    monitor.reset();
    assert.equal(waypoint.expanded, false);
    assert.equal(waypoint.actualFob, '');
});

test('explains an invalid Off time at the field and accepts valid or empty entries', () => {
    const monitor = waypointFuelMonitor({ fuelUnit: 'lb', takeoffFuel: null, estimatedLandingFuel: null, waypoints: [] });

    for (const [offTime, reason] of [
        ['', ''],
        ['0820', ''],
        ['2359', ''],
        ['2575', 'Enter Off time as four-digit UTC (0000–2359).'],
        ['2400', 'Enter Off time as four-digit UTC (0000–2359).'],
        ['82', 'Enter Off time as four-digit UTC (0000–2359).'],
    ]) {
        monitor.offTime = offTime;

        assert.equal(monitor.offTimeReason(), reason, offTime);
    }
});

test('warns when a fuel entry is far from the release value it is compared with', () => {
    const monitor = waypointFuelMonitor({
        fuelUnit: 'lb',
        takeoffFuel: { amount: 176000, unit: 'lb' },
        estimatedLandingFuel: { amount: 12300, unit: 'lb' },
        waypoints: [{ displayLabel: 'TOC', tbo: '0281', remainingFuel: { amount: 147900, unit: 'lb' } }],
    });
    const waypoint = monitor.waypoints[0];

    for (const startingFob of ['', '176', '176000', '88', '352', 'invalid']) {
        monitor.startingFob = startingFob;
        assert.equal(monitor.startingFobWarning(), '', startingFob);
    }

    monitor.startingFob = '850';
    assert.equal(
        monitor.startingFobWarning(),
        '850,000 LB is far from the release takeoff fuel (176,000 LB). Check the entry. Entries with 1–3 digits before the decimal are read as thousands.',
    );
    monitor.startingFob = '1760';
    assert.equal(monitor.startingFobWarning(), '1,760 LB is far from the release takeoff fuel (176,000 LB). Check the entry.');

    waypoint.actualFob = '147.9';
    assert.equal(monitor.actualFobWarning(waypoint), '');
    waypoint.actualFob = '14.79';
    assert.equal(
        monitor.actualFobWarning(waypoint),
        '14,790 LB is far from the planned FOB at TOC (147,900 LB). Check the entry. Entries with 1–3 digits before the decimal are read as thousands.',
    );

    waypoint.remainingFuel = { amount: 67000, unit: 'kg' };
    assert.equal(monitor.actualFobWarning(waypoint), '');
});

test('reset can be undone until an input is edited and does nothing without inputs', () => {
    const monitor = waypointFuelMonitor({
        fuelUnit: 'lb',
        takeoffFuel: null,
        estimatedLandingFuel: null,
        waypoints: [{ tbo: '0100' }, { tbo: '0200' }],
    });

    monitor.reset();
    assert.equal(monitor.canUndoReset(), false);

    monitor.offTime = '0800';
    monitor.startingFob = '176';
    monitor.waypoints[1].ata = '0830';
    monitor.waypoints[1].actualFob = '140';
    monitor.waypoints[1].expanded = true;
    monitor.reset();

    assert.equal(monitor.hasInputs(), false);
    assert.equal(monitor.canUndoReset(), true);
    monitor.discardResetUndoAfterEdit();
    assert.equal(monitor.canUndoReset(), true);

    monitor.undoReset();

    assert.equal(monitor.offTime, '0800');
    assert.equal(monitor.startingFob, '176');
    assert.deepEqual(
        monitor.waypoints.map(({ ata, actualFob, expanded }) => ({ ata, actualFob, expanded })),
        [{ ata: '', actualFob: '', expanded: false }, { ata: '0830', actualFob: '140', expanded: true }],
    );
    assert.equal(monitor.canUndoReset(), false);

    monitor.reset();
    monitor.startingFob = '1';
    monitor.discardResetUndoAfterEdit();
    assert.equal(monitor.canUndoReset(), false);
});

test('each waypoint measures its own delay from Off time regardless of earlier ATAs', () => {
    const monitor = waypointFuelMonitor({
        fuelUnit: 'lb',
        takeoffFuel: null,
        estimatedLandingFuel: null,
        waypoints: [
            { identifier: 'KATAT', displayLabel: 'KATAT', cumulativeDurationMinutes: 26 },
            { identifier: 'DEEJA', displayLabel: 'DEEJA', cumulativeDurationMinutes: 63 },
            { identifier: 'MITOM', displayLabel: 'MITOM', cumulativeDurationMinutes: 76 },
            { identifier: 'YXS', displayLabel: 'YXS', cumulativeDurationMinutes: 120 },
        ],
    });
    const [katat, deeja, mitom, yxs] = monitor.waypoints;
    monitor.offTime = '1035';

    assert.deepEqual(monitor.waypoints.map((waypoint) => monitor.plannedEta(waypoint)), ['1101', '1138', '1151', '1235']);
    assert.equal(monitor.etaBasisLabel(mitom), 'From Off time');

    deeja.ata = '1145';
    assert.equal(monitor.etaAtaLabel(deeja), '7 min late');
    assert.deepEqual(monitor.waypoints.map((waypoint) => monitor.plannedEta(waypoint)), ['1101', '1138', '1151', '1235']);
    assert.equal(monitor.etaBasisLabel(mitom), 'From Off time');
    assert.equal(monitor.etaBasisLabel(deeja), 'From Off time');

    mitom.ata = '1200';
    assert.equal(monitor.etaAtaLabel(mitom), '9 min late');
    assert.equal(monitor.plannedEta(yxs), '1235');
    assert.equal(monitor.etaBasisLabel(yxs), 'From Off time');

    mitom.ata = '12';
    assert.equal(monitor.plannedEta(yxs), '1235');
    katat.ata = '1100';
    monitor.offTime = '1040';
    assert.equal(monitor.plannedEta(yxs), '1240');
    assert.equal(monitor.etaAtaLabel(deeja), '2 min late');
    assert.equal(monitor.etaBasisLabel(yxs), 'From Off time');
});

test('an entered ATA cannot replace missing or invalid Off time', () => {
    const monitor = waypointFuelMonitor({
        fuelUnit: 'lb',
        takeoffFuel: null,
        estimatedLandingFuel: null,
        waypoints: [
            { identifier: 'TOC', displayLabel: 'TOC', cumulativeDurationMinutes: 17 },
            { identifier: 'JOH', displayLabel: 'JOH', cumulativeDurationMinutes: 19 },
            { identifier: 'CZEG', displayLabel: 'CZEG (FIR)', kind: 'fir', cumulativeDurationMinutes: null },
            { identifier: 'YAK', displayLabel: 'YAK', cumulativeDurationMinutes: 46 },
        ],
    });
    const [toc, joh, fir, yak] = monitor.waypoints;
    joh.ata = '2350';

    assert.equal(monitor.plannedEta(toc), '—');
    assert.equal(monitor.etaReason(toc), '');
    assert.equal(monitor.plannedEta(yak), '—');
    assert.equal(monitor.plannedEta(fir), '—');
    assert.equal(monitor.etaReason(fir), '');
    assert.match(monitor.etaAtaReason(joh), /Enter Off time/);

    monitor.offTime = '2460';
    assert.equal(monitor.plannedEta(yak), 'Unable to calculate');
    assert.match(monitor.etaReason(yak), /valid UTC Off time/);

    monitor.offTime = '2330';
    assert.equal(monitor.plannedEta(yak), '0016');
    assert.equal(monitor.plannedEta(toc), '2347');
    assert.equal(monitor.plannedEta(fir), 'Unable to calculate');
    assert.match(monitor.etaReason(fir), /Cumulative duration/);
    assert.equal(monitor.etaAtaLabel(joh), '1 min late');
});

test('FIR crossings are visible by default and can be hidden or restored', () => {
    const monitor = waypointFuelMonitor({
        fuelUnit: 'lb',
        takeoffFuel: { amount: 160552, unit: 'lb' },
        estimatedLandingFuel: { amount: 24700, unit: 'lb' },
        waypoints: [
            { identifier: 'TOC', kind: 'toc', remainingFuel: { amount: 147900, unit: 'lb' }, calculatedRemainingFuel: null, tbo: '0127' },
            { identifier: 'JOH', kind: 'fix', remainingFuel: null, calculatedRemainingFuel: { amount: 147200, unit: 'lb' }, tbo: '0134' },
            { identifier: '-CZEG', kind: 'fir', remainingFuel: null, calculatedRemainingFuel: null, tbo: null },
        ],
    });
    const [toc, joh, fir] = monitor.waypoints;

    assert.equal(monitor.firCrossingCount(), 1);
    assert.deepEqual(monitor.waypoints.map((waypoint) => monitor.isWaypointHidden(waypoint)), [false, false, false]);
    monitor.showFirCrossings = false;
    assert.deepEqual(monitor.waypoints.map((waypoint) => monitor.isWaypointHidden(waypoint)), [false, false, true]);
    monitor.showFirCrossings = true;
    assert.equal(monitor.isWaypointHidden(fir), false);

    assert.equal(monitor.isPlannedFuelCalculated(toc), false);
    assert.equal(monitor.isPlannedFuelCalculated(joh), true);
    assert.equal(monitor.sourceFuelValue(monitor.plannedFuel(joh)), '147,200');
    assert.equal(monitor.sourceFuelValue(monitor.plannedFuel(fir)), '—');

    joh.actualFob = '146.2';
    assert.equal(monitor.fobVariance(joh), -1000);
    assert.equal(monitor.estimatedDestinationFuel(joh), 23700);
    assert.equal(monitor.fobReason(joh), '');
});

test('values calculated from a flagged fuel entry show a dash until the entry is corrected', () => {
    const monitor = waypointFuelMonitor({
        fuelUnit: 'lb',
        takeoffFuel: { amount: 160552, unit: 'lb' },
        estimatedLandingFuel: { amount: 24655, unit: 'lb' },
        waypoints: [{ displayLabel: 'DEEJA', tbo: '0281', remainingFuel: { amount: 132500, unit: 'lb' } }],
    });
    const [deeja] = monitor.waypoints;
    monitor.startingFob = '160.5';

    deeja.actualFob = '850';
    assert.match(monitor.actualFobWarning(deeja), /^850,000 LB is far from the planned FOB at DEEJA/);
    assert.equal(monitor.destinationValue(deeja), '—');
    assert.equal(monitor.destinationLabel(deeja), '—');
    assert.equal(monitor.destinationUnit(deeja), '');
    assert.equal(monitor.isDestinationPending(deeja), true);
    assert.equal(monitor.fobVarianceLabel(deeja), '—');
    assert.equal(monitor.actualBurnLabel(deeja), '—');
    assert.equal(monitor.burnVarianceLabel(deeja), '—');
    assert.deepEqual([monitor.fobReason(deeja), monitor.burnReason(deeja), monitor.destinationReason(deeja)], ['', '', '']);

    deeja.actualFob = '130.2';
    assert.equal(monitor.actualFobWarning(deeja), '');
    assert.equal(monitor.destinationValue(deeja), '22,355');
    assert.equal(monitor.fobVarianceLabel(deeja), '−2,300 LB');
    assert.equal(monitor.actualBurnLabel(deeja), '30,300 LB');
    assert.equal(monitor.burnVarianceLabel(deeja), '−2,200 LB');

    monitor.startingFob = '1605';
    assert.notEqual(monitor.startingFobWarning(), '');
    assert.equal(monitor.actualBurnLabel(deeja), '—');
    assert.equal(monitor.burnVarianceLabel(deeja), '—');
    assert.equal(monitor.burnReason(deeja), '');
    assert.equal(monitor.destinationValue(deeja), '22,355');
    assert.equal(monitor.fobVarianceLabel(deeja), '−2,300 LB');
});
