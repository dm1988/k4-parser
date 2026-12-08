import test from 'node:test';
import assert from 'node:assert/strict';
import { createFlightSearchField } from '../../resources/js/flight-search.js';

const deferred = () => {
    let resolve;
    const promise = new Promise((done) => { resolve = done; });
    return { promise, resolve };
};

const json = (status, body) => ({ status, ok: status >= 200 && status < 300, json: async () => body });

function setup() {
    const requests = [];
    const assigned = [];
    const timers = [];
    const field = createFlightSearchField({
        url: '/flights/search/suggestions',
        fetchImpl: (url) => {
            const response = deferred();
            requests.push({ url, respond: response.resolve });
            return response.promise;
        },
        windowObject: { location: { assign: (url) => assigned.push(url) } },
        setTimer: (callback) => timers.push(callback),
        clearTimer: () => {},
    });

    return {
        field,
        requests,
        assigned,
        type: async (value) => {
            field.query = value;
            field.changed();
            const lookup = timers.pop();
            return lookup && lookup();
        },
    };
}

const results = [
    { id: 'a', href: '/schedule#a', designator: 'K4 255', route: 'ANC → YHM' },
    { id: 'b', href: '/schedule#b', designator: 'K4 256', route: 'YHM → ANC' },
];

test('a slower response for an earlier term never replaces newer results', async () => {
    const { field, requests, type } = setup();

    const first = type('AN');
    const second = type('ANC');
    requests[1].respond(json(200, { total: 2, href: '/flights/search?q=ANC', results }));
    await second;
    requests[0].respond(json(200, { total: 9, href: '/flights/search?q=AN', results: [] }));
    await first;

    assert.equal(requests[1].url, '/flights/search/suggestions?q=ANC');
    assert.equal(field.total, 2);
    assert.equal(field.href, '/flights/search?q=ANC');
    assert.equal(field.open, true);
});

test('arrow keys cycle through matches and the see-all link, and Enter opens the highlighted one', async () => {
    const { field, requests, assigned, type } = setup();
    const lookup = type('ANC');
    requests[0].respond(json(200, { total: 7, href: '/flights/search?q=ANC', results }));
    await lookup;
    const event = { defaultPrevented: false, preventDefault() { this.defaultPrevented = true; } };

    field.move(-1);
    assert.equal(field.active, 2);
    field.choose(event);

    assert.equal(event.defaultPrevented, true);
    assert.deepEqual(assigned, ['/flights/search?q=ANC']);

    field.move(1);
    field.move(1);
    field.choose({ preventDefault() {} });
    assert.deepEqual(assigned, ['/flights/search?q=ANC', '/schedule#b']);
});

test('Enter without a highlighted match submits the form to the full results', async () => {
    const { field, requests, assigned, type } = setup();
    const lookup = type('ANC');
    requests[0].respond(json(200, { total: 2, href: '/flights/search?q=ANC', results }));
    await lookup;
    const event = { defaultPrevented: false, preventDefault() { this.defaultPrevented = true; } };

    field.choose(event);

    assert.equal(event.defaultPrevented, false);
    assert.deepEqual(assigned, []);
});

test('an unrecognized term explains what can be searched, and clearing the field closes the list', async () => {
    const { field, requests, type } = setup();
    const lookup = type('HELLO WORLD');
    requests[0].respond(json(422, { errors: {} }));
    await lookup;

    assert.equal(field.hint, 'Try a flight number, airport, tail number, or date.');
    assert.equal(field.open, true);

    await type('A');
    assert.equal(field.open, false);
    assert.equal(field.hint, '');
    assert.equal(requests.length, 1);
});
