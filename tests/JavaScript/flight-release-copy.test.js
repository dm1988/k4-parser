import assert from 'node:assert/strict';
import test from 'node:test';

import initializeFlightReleaseCopyButtons from '../../resources/js/flight-release-copy.js';

class FakeClassList {
    constructor(classes = []) {
        this.classes = new Set(classes);
    }

    add(...classes) {
        classes.forEach((className) => this.classes.add(className));
    }

    contains(className) {
        return this.classes.has(className);
    }

    remove(...classes) {
        classes.forEach((className) => this.classes.delete(className));
    }
}

const makeButton = (target, label, status) => ({
    dataset: {
        copyLabel: label,
        copyStatus: status,
        copyTarget: target,
    },
    closest: () => null,
});

const installBrowserGlobals = (context, elements, writeText) => {
    const originalDocument = Object.getOwnPropertyDescriptor(globalThis, 'document');
    const originalNavigator = Object.getOwnPropertyDescriptor(globalThis, 'navigator');
    const originalWindow = Object.getOwnPropertyDescriptor(globalThis, 'window');
    const listeners = [];
    const fakeDocument = {
        addEventListener(event, listener) {
            if (event === 'click') {
                listeners.push(listener);
            }
        },
        getElementById: (id) => elements.get(id) ?? null,
    };

    context.after(() => {
        for (const [property, descriptor] of Object.entries({
            document: originalDocument,
            navigator: originalNavigator,
            window: originalWindow,
        })) {
            if (descriptor) {
                Object.defineProperty(globalThis, property, descriptor);
            } else {
                delete globalThis[property];
            }
        }
    });

    Object.defineProperties(globalThis, {
        document: {
            configurable: true,
            value: fakeDocument,
        },
        navigator: {
            configurable: true,
            value: {
                clipboard: { writeText },
            },
        },
        window: {
            configurable: true,
            value: globalThis,
        },
    });

    return {
        async click(button) {
            const target = {
                closest: (selector) => selector === '[data-copy-target]' ? button : null,
            };

            await Promise.all(listeners.map((listener) => listener({ target })));
        },
        listeners,
    };
};

test('a copy button inserted after initialization works and repeated copies remain visible', async (context) => {
    const elements = new Map();
    const writes = [];
    const browser = installBrowserGlobals(context, elements, async (value) => writes.push(value));

    initializeFlightReleaseCopyButtons();

    const button = makeButton('departure-output', 'Departure', 'departure-status');
    const status = { classList: new FakeClassList(['opacity-0']), textContent: '' };

    elements.set('departure-output', { textContent: 'PANC' });
    elements.set('departure-status', status);

    await browser.click(button);
    await browser.click(button);

    assert.deepEqual(writes, ['PANC', 'PANC']);
    assert.equal(status.textContent, 'Departure copied.');
    assert.equal(status.classList.contains('opacity-100'), true);
    assert.equal(status.classList.contains('opacity-0'), false);
});

test('initializing twice does not register duplicate delegated listeners', async (context) => {
    const button = makeButton('route-output', 'Route', 'route-status');
    const elements = new Map([
        ['route-output', { value: 'DCT Q139 TEST' }],
        ['route-status', { classList: new FakeClassList(['opacity-0']), textContent: '' }],
    ]);
    let writeCount = 0;
    const browser = installBrowserGlobals(context, elements, async () => {
        writeCount++;
    });

    initializeFlightReleaseCopyButtons();
    initializeFlightReleaseCopyButtons();
    await browser.click(button);

    assert.equal(browser.listeners.length, 1);
    assert.equal(writeCount, 1);
});

const makeField = (value, hidden = false) => ({
    value,
    hidden,
    focus() {
        if (! this.hidden) {
            document.activeElement = this;
        }
    },
    select() {
        this.selectionStart = 0;
        this.selectionEnd = this.value.length;
    },
});

test('a rejected clipboard write copies the complete route from the selected field', async (context) => {
    const route = makeField('DCT Q139 TEST DCT', true);
    const status = { classList: new FakeClassList() };
    const browser = installBrowserGlobals(context, new Map([
        ['flight-route-output', route],
        ['route-status', status],
    ]), async () => { throw new Error('Clipboard unavailable'); });
    const writes = [];
    document.execCommand = (command) => {
        const field = document.activeElement;
        writes.push([command, field.value.slice(field.selectionStart, field.selectionEnd)]);

        return true;
    };

    initializeFlightReleaseCopyButtons();
    await browser.click(makeButton('flight-route-output', 'Route', 'route-status'));

    assert.deepEqual(writes, [['copy', 'DCT Q139 TEST DCT']]);
    assert.equal(status.textContent, 'Route copied.');
    assert.equal(route.hidden, true);
});

test('when automatic copy is unavailable the ETOPS coordinates stay selected for manual copy', async (context) => {
    const field = makeField('N40 31.1 W131 22.6');
    const status = { classList: new FakeClassList() };
    const browser = installBrowserGlobals(context, new Map([
        ['etp-0-coordinates', field],
        ['etp-0-coordinates-status', status],
    ]), undefined);
    document.execCommand = () => false;

    initializeFlightReleaseCopyButtons();
    await browser.click(makeButton('etp-0-coordinates', 'Coordinates', 'etp-0-coordinates-status'));

    assert.equal(document.activeElement, field);
    assert.equal(field.selectionStart, 0);
    assert.equal(field.selectionEnd, field.value.length);
    assert.match(status.textContent, /manually/);
});

test('a blocked selection copy exposes the plain route without reporting success', async (context) => {
    const route = makeField('DCT Q139 TEST', true);
    const status = { classList: new FakeClassList() };
    const browser = installBrowserGlobals(context, new Map([
        ['flight-route-output', route],
        ['route-status', status],
    ]), undefined);
    document.execCommand = () => { throw new Error('Copy blocked'); };

    initializeFlightReleaseCopyButtons();
    await browser.click(makeButton('flight-route-output', 'Route', 'route-status'));

    assert.equal(route.hidden, false);
    assert.equal(route.value, 'DCT Q139 TEST');
    assert.match(status.textContent, /manually/);
});
