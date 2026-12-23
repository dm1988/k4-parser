export const isValidOffTime = (offTime) => /^(?:[01]\d|2[0-3])[0-5]\d$/.test(offTime);

export const calculatePlannedEta = (offTime, cumulativeDurationMinutes) => {
    if (!isValidOffTime(offTime) || !Number.isInteger(cumulativeDurationMinutes) || cumulativeDurationMinutes < 0) {
        return null;
    }

    const offMinutes = (Number(offTime.slice(0, 2)) * 60) + Number(offTime.slice(2));
    const plannedMinutes = (offMinutes + cumulativeDurationMinutes) % (24 * 60);
    const hours = String(Math.floor(plannedMinutes / 60)).padStart(2, '0');
    const minutes = String(plannedMinutes % 60).padStart(2, '0');

    return `${hours}${minutes}`;
};

export const calculateEtaAtaDifference = (plannedEta, ata) => {
    if (!isValidOffTime(plannedEta) || !isValidOffTime(ata)) {
        return null;
    }

    const plannedMinutes = (Number(plannedEta.slice(0, 2)) * 60) + Number(plannedEta.slice(2));
    const actualMinutes = (Number(ata.slice(0, 2)) * 60) + Number(ata.slice(2));
    let difference = plannedMinutes - actualMinutes;

    if (difference > 720) {
        difference -= 1440;
    } else if (difference < -720) {
        difference += 1440;
    }

    return Math.abs(difference) === 720 ? null : difference;
};

export const parseFuelInput = (value, unit = null) => {
    if (typeof value !== 'string' || !/^\d+(?:\.\d+)?$/.test(value.trim())) {
        return null;
    }

    const input = value.trim();
    const amount = Number(unit === 'lb' && input.split('.')[0].length <= 3 ? `${input}e3` : input);

    return Number.isFinite(amount) ? amount : null;
};

const isValidQuantity = (quantity) => quantity !== null
    && typeof quantity === 'object'
    && Number.isFinite(quantity.amount)
    && quantity.amount >= 0
    && ['lb', 'kg'].includes(quantity.unit);

const fuelNumberFormatter = new Intl.NumberFormat('en-US', { maximumFractionDigits: 2 });
const implausibleFuelRatio = 2;
const isValidDuration = (minutes) => Number.isInteger(minutes) && minutes >= 0;

export const calculateFobVariance = (actualFob, plannedRemainingFuel) => {
    const actualAmount = parseFuelInput(actualFob, plannedRemainingFuel?.unit);

    if (actualAmount === null || !isValidQuantity(plannedRemainingFuel)) {
        return null;
    }

    return actualAmount - plannedRemainingFuel.amount;
};

export const calculatePlannedCumulativeBurn = (tbo) => typeof tbo === 'string' && /^\d{4}$/.test(tbo)
    ? Number(tbo) * 100
    : null;

export const calculateActualBurn = (startingFob, actualFob, unit = null) => {
    const startingAmount = parseFuelInput(startingFob, unit);
    const actualAmount = parseFuelInput(actualFob, unit);

    return startingAmount !== null && actualAmount !== null && startingAmount >= actualAmount
        ? startingAmount - actualAmount
        : null;
};

export const calculateBurnVariance = (startingFob, actualFob, tbo, unit = null) => {
    const actualBurn = calculateActualBurn(startingFob, actualFob, unit);
    const plannedBurn = calculatePlannedCumulativeBurn(tbo);

    return actualBurn !== null && plannedBurn !== null ? plannedBurn - actualBurn : null;
};

export const calculateEstimatedDestinationFuel = (actualFob, plannedRemainingFuel, estimatedLandingFuel) => {
    const actualAmount = parseFuelInput(actualFob, plannedRemainingFuel?.unit);

    if (actualAmount === null || !isValidQuantity(plannedRemainingFuel) || !isValidQuantity(estimatedLandingFuel)
        || plannedRemainingFuel.unit !== estimatedLandingFuel.unit
        || plannedRemainingFuel.amount < estimatedLandingFuel.amount) {
        return null;
    }

    const result = actualAmount - (plannedRemainingFuel.amount - estimatedLandingFuel.amount);

    return Number.isFinite(result) && result >= 0 ? result : null;
};

export const waypointFuelMonitor = (calculator) => ({
    offTime: '',
    startingFob: '',
    fuelUnit: calculator.fuelUnit,
    takeoffFuel: calculator.takeoffFuel,
    estimatedLandingFuel: calculator.estimatedLandingFuel,
    waypoints: calculator.waypoints.map((waypoint) => ({ ...waypoint, ata: '', actualFob: '', expanded: false })),
    resetSnapshot: null,
    showFirCrossings: false,

    isFirCrossing(waypoint) {
        return waypoint.kind === 'fir';
    },

    firCrossingCount() {
        return this.waypoints.filter((waypoint) => this.isFirCrossing(waypoint)).length;
    },

    isWaypointHidden(waypoint) {
        return this.isFirCrossing(waypoint) && !this.showFirCrossings;
    },

    plannedFuel(waypoint) {
        return isValidQuantity(waypoint.remainingFuel) ? waypoint.remainingFuel : (waypoint.calculatedRemainingFuel ?? null);
    },

    isPlannedFuelCalculated(waypoint) {
        return !isValidQuantity(waypoint.remainingFuel) && isValidQuantity(waypoint.calculatedRemainingFuel);
    },

    hasInputs() {
        return this.offTime !== '' || this.startingFob !== ''
            || this.waypoints.some((waypoint) => waypoint.ata !== '' || waypoint.actualFob !== '');
    },

    reset() {
        if (!this.hasInputs()) {
            return;
        }

        this.resetSnapshot = {
            offTime: this.offTime,
            startingFob: this.startingFob,
            waypoints: this.waypoints.map(({ ata, actualFob, expanded }) => ({ ata, actualFob, expanded })),
        };
        this.offTime = '';
        this.startingFob = '';
        this.waypoints.forEach((waypoint) => {
            waypoint.ata = '';
            waypoint.actualFob = '';
            waypoint.expanded = false;
        });
    },

    canUndoReset() {
        return this.resetSnapshot !== null;
    },

    undoReset() {
        if (this.resetSnapshot === null) {
            return;
        }

        this.offTime = this.resetSnapshot.offTime;
        this.startingFob = this.resetSnapshot.startingFob;
        this.waypoints.forEach((waypoint, index) => Object.assign(waypoint, this.resetSnapshot.waypoints[index]));
        this.resetSnapshot = null;
    },

    discardResetUndoAfterEdit() {
        if (this.hasInputs()) {
            this.resetSnapshot = null;
        }
    },

    offTimeReason() {
        return this.offTime.trim() !== '' && !isValidOffTime(this.offTime.trim())
            ? 'Enter Off time as four-digit UTC (0000–2359).'
            : '';
    },

    fuelEntryWarning(value, reference, referenceLabel) {
        const amount = parseFuelInput(value, this.fuelUnit);

        if (amount === null || !isValidQuantity(reference) || reference.amount <= 0 || reference.unit !== this.fuelUnit
            || (amount <= reference.amount * implausibleFuelRatio && amount >= reference.amount / implausibleFuelRatio)) {
            return '';
        }

        const shorthand = this.fuelUnit === 'lb' && value.trim().split('.')[0].length <= 3
            ? ' Entries with 1–3 digits before the decimal are read as thousands.'
            : '';

        return `${this.fuelLabel(amount)} is far from the ${referenceLabel} (${this.fuelLabel(reference.amount)}). Check the entry.${shorthand}`;
    },

    startingFobWarning() {
        return this.fuelEntryWarning(this.startingFob, this.takeoffFuel, 'release takeoff fuel');
    },

    actualFobWarning(waypoint) {
        return this.fuelEntryWarning(waypoint.actualFob, this.plannedFuel(waypoint), `planned FOB at ${waypoint.displayLabel}`);
    },

    hasFlaggedActualFob(waypoint) {
        return this.actualFobWarning(waypoint) !== '';
    },

    hasFlaggedBurnInput(waypoint) {
        return this.startingFobWarning() !== '' || this.hasFlaggedActualFob(waypoint);
    },

    toggleWaypoint(waypoint) {
        waypoint.expanded = !waypoint.expanded;
    },

    hasActualFob(waypoint) {
        return waypoint.actualFob.trim() !== '';
    },

    durationLabel(minutes) {
        return isValidDuration(minutes) ? `${minutes} min` : '—';
    },

    durationValue(minutes) {
        return isValidDuration(minutes) ? String(minutes) : '—';
    },

    durationUnit(minutes) {
        return isValidDuration(minutes) ? 'min' : '';
    },

    etaBasis(waypoint) {
        const index = this.waypoints.indexOf(waypoint);

        for (let earlier = index - 1; earlier >= 0; earlier--) {
            const candidate = this.waypoints[earlier];

            if (isValidOffTime(candidate.ata) && isValidDuration(candidate.cumulativeDurationMinutes)
                && isValidDuration(waypoint.cumulativeDurationMinutes)
                && candidate.cumulativeDurationMinutes <= waypoint.cumulativeDurationMinutes) {
                return candidate;
            }
        }

        return null;
    },

    eta(waypoint) {
        const basis = this.etaBasis(waypoint);

        return basis === null
            ? calculatePlannedEta(this.offTime, waypoint.cumulativeDurationMinutes)
            : calculatePlannedEta(basis.ata, waypoint.cumulativeDurationMinutes - basis.cumulativeDurationMinutes);
    },

    hasEtaStart(waypoint) {
        return this.offTime.trim() !== '' || this.etaBasis(waypoint) !== null;
    },

    plannedEta(waypoint) {
        if (!this.hasEtaStart(waypoint)) {
            return '—';
        }

        return this.eta(waypoint) ?? 'Unable to calculate';
    },

    etaBasisLabel(waypoint) {
        const basis = this.etaBasis(waypoint);

        if (basis !== null) {
            return `From ATA ${basis.ata} at ${basis.displayLabel}`;
        }

        return this.eta(waypoint) === null ? '' : 'From Off time';
    },

    etaReason(waypoint) {
        if (!this.hasEtaStart(waypoint) || this.eta(waypoint) !== null) {
            return '';
        }

        if (!isValidDuration(waypoint.cumulativeDurationMinutes)) {
            return 'Cumulative duration is not present in this release.';
        }

        return 'Enter a valid UTC Off time (0000–2359).';
    },

    sourceFuelLabel(quantity) {
        return isValidQuantity(quantity)
            ? `${this.sourceFuelValue(quantity)} ${this.sourceFuelUnit(quantity)}`
            : 'Not present in this release';
    },

    sourceFuelValue(quantity) {
        return isValidQuantity(quantity) ? fuelNumberFormatter.format(quantity.amount) : '—';
    },

    sourceFuelUnit(quantity) {
        return isValidQuantity(quantity) ? quantity.unit.toUpperCase() : '';
    },

    ataReason(waypoint) {
        return waypoint.ata !== '' && !isValidOffTime(waypoint.ata)
            ? 'Enter ATA as four-digit UTC (0000–2359).'
            : '';
    },

    hasValidAta(waypoint) {
        return isValidOffTime(waypoint.ata);
    },

    etaAtaDifference(waypoint) {
        return calculateEtaAtaDifference(this.eta(waypoint), waypoint.ata);
    },

    etaAtaLabel(waypoint) {
        const difference = this.etaAtaDifference(waypoint);

        if (difference === null) {
            return 'Unable to calculate';
        }

        return difference > 0 ? `${difference} min early`
            : difference < 0 ? `${Math.abs(difference)} min late`
                : 'On time';
    },

    etaAtaReason(waypoint) {
        if (!this.hasValidAta(waypoint) || this.etaAtaDifference(waypoint) !== null) {
            return '';
        }

        if (this.eta(waypoint) === null) {
            return this.hasEtaStart(waypoint)
                ? this.etaReason(waypoint)
                : 'Enter Off time to compare ETA and ATA.';
        }

        return 'ETA and ATA are 12 hours apart; a waypoint date is needed to determine ahead or behind.';
    },

    fobVariance(waypoint) {
        const plannedFuel = this.plannedFuel(waypoint);

        if (this.fuelUnit !== plannedFuel?.unit || this.hasFlaggedActualFob(waypoint)) {
            return null;
        }

        return calculateFobVariance(waypoint.actualFob, plannedFuel);
    },

    plannedBurnLabel(waypoint) {
        const plannedBurn = calculatePlannedCumulativeBurn(waypoint.tbo);

        if (plannedBurn === null) {
            return 'Not present in this release';
        }

        return this.fuelUnit === null
            ? `${waypoint.tbo} · release fuel unit unavailable`
            : `${waypoint.tbo} · ${this.fuelLabel(plannedBurn)}`;
    },

    actualBurn(waypoint) {
        return this.fuelUnit !== null && !this.hasFlaggedBurnInput(waypoint) ? calculateActualBurn(this.startingFob, waypoint.actualFob, this.fuelUnit) : null;
    },

    burnVariance(waypoint) {
        return this.fuelUnit !== null && !this.hasFlaggedBurnInput(waypoint)
            ? calculateBurnVariance(this.startingFob, waypoint.actualFob, waypoint.tbo, this.fuelUnit)
            : null;
    },

    estimatedDestinationFuel(waypoint) {
        const plannedFuel = this.plannedFuel(waypoint);

        if (this.fuelUnit !== plannedFuel?.unit || this.fuelUnit !== this.estimatedLandingFuel?.unit
            || this.hasFlaggedActualFob(waypoint)) {
            return null;
        }

        return calculateEstimatedDestinationFuel(waypoint.actualFob, plannedFuel, this.estimatedLandingFuel);
    },

    fuelLabel(amount) {
        return amount === null
            ? 'Unable to calculate'
            : `${fuelNumberFormatter.format(amount)} ${this.fuelUnit.toUpperCase()}`;
    },

    fuelInputLabel(value) {
        const amount = parseFuelInput(value, this.fuelUnit);

        return amount !== null && this.fuelUnit !== null ? this.fuelLabel(amount) : '';
    },

    varianceLabel(amount) {
        return amount === null
            ? 'Unable to calculate'
            : `${amount > 0 ? '+' : amount < 0 ? '−' : ''}${fuelNumberFormatter.format(Math.abs(amount))} ${this.fuelUnit.toUpperCase()}`;
    },

    fobVarianceLabel(waypoint) {
        return this.hasFlaggedActualFob(waypoint) ? '—' : this.varianceLabel(this.fobVariance(waypoint));
    },

    actualBurnLabel(waypoint) {
        return this.hasFlaggedBurnInput(waypoint) ? '—' : this.fuelLabel(this.actualBurn(waypoint));
    },

    burnVarianceLabel(waypoint) {
        return this.hasFlaggedBurnInput(waypoint) ? '—' : this.varianceLabel(this.burnVariance(waypoint));
    },

    varianceClasses(amount) {
        return amount > 0 ? 'text-emerald-700 dark:text-emerald-400'
            : amount < 0 ? 'text-red-700 dark:text-red-400'
                : 'text-[#4A5568] dark:text-slate-400';
    },

    fobReason(waypoint) {
        if (!this.hasActualFob(waypoint) || this.hasFlaggedActualFob(waypoint) || this.fobVariance(waypoint) !== null) {
            return '';
        }

        if (parseFuelInput(waypoint.actualFob) === null) {
            return 'Enter a non-negative AFOB.';
        }

        if (!isValidQuantity(this.plannedFuel(waypoint))) {
            return 'Planned remaining fuel is not present in this release.';
        }

        return 'Fuel units do not match.';
    },

    burnReason(waypoint) {
        if (!this.hasActualFob(waypoint) || this.hasFlaggedBurnInput(waypoint) || this.burnVariance(waypoint) !== null) {
            return '';
        }

        if (this.fuelUnit === null) {
            return 'Release fuel unit is not present.';
        }

        if (parseFuelInput(waypoint.actualFob) === null) {
            return 'Enter AFOB.';
        }

        if (parseFuelInput(this.startingFob) === null) {
            return 'Enter starting FOB.';
        }

        if (this.actualBurn(waypoint) === null) {
            return 'AFOB exceeds starting FOB.';
        }

        return 'TBO is not present in this release.';
    },

    destinationReason(waypoint) {
        if (this.isDestinationPending(waypoint) || this.estimatedDestinationFuel(waypoint) !== null) {
            return '';
        }

        if (parseFuelInput(waypoint.actualFob) === null) {
            return 'Enter AFOB.';
        }

        if (!isValidQuantity(this.estimatedLandingFuel)) {
            return 'Estimated landing fuel is not present in this release.';
        }

        return 'Confirmed fuel values or projected fuel are inconsistent.';
    },

    isDestinationPending(waypoint) {
        return !this.hasActualFob(waypoint) || this.hasFlaggedActualFob(waypoint);
    },

    destinationLabel(waypoint) {
        return this.isDestinationPending(waypoint)
            ? '—'
            : this.fuelLabel(this.estimatedDestinationFuel(waypoint));
    },

    destinationValue(waypoint) {
        if (this.isDestinationPending(waypoint)) {
            return '—';
        }

        const amount = this.estimatedDestinationFuel(waypoint);

        return amount === null ? 'Unable to calculate' : fuelNumberFormatter.format(amount);
    },

    destinationUnit(waypoint) {
        return !this.isDestinationPending(waypoint) && this.estimatedDestinationFuel(waypoint) !== null
            ? this.fuelUnit.toUpperCase()
            : '';
    },
});
