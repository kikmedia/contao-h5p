/*
 * Ergebnisse an die Seite melden. Ohne Pakete: node --test tests/js/*.test.js
 */
'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

function player(ancestors) {
    let handler = null;
    const posted = [];
    const parent = { postMessage: (data, origin) => posted.push({ data, origin }) };
    const window = {
        parent,
        location: { ancestorOrigins: ancestors },
        H5P: { externalDispatcher: { on: (name, fn) => { if (name === 'xAPI') handler = fn; } } },
    };
    vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../../public/h5p-results.js'), 'utf8'), { window });

    return {
        posted,
        emit: (statement) => handler({ data: { statement } }),
    };
}

const done = (extra = {}) => Object.assign({
    verb: { id: 'http://adlnet.gov/expapi/verbs/completed' },
    object: { definition: { extensions: {} } },
    context: { contextActivities: { category: [] } },
    result: { score: { raw: 4, max: 5 }, completion: true, success: false, duration: 'PT6M4.5S', response: 'Antwort des Kindes' },
}, extra);

test('Hauptübung abgeschlossen: Punkte, erledigt, Dauer an die Seite', () => {
    const p = player(['https://www.example.org']);
    p.emit(done());
    assert.equal(p.posted.length, 1);
    assert.equal(p.posted[0].origin, 'https://www.example.org');
    assert.deepEqual(JSON.parse(JSON.stringify(p.posted[0].data)), {
        type: 'contao-h5p-result', verb: 'completed', score: 4, max: 5, completed: true, success: false, seconds: 365,
    });
});

test('Teilfragen und andere Verben zählen nicht', () => {
    const p = player(['https://www.example.org']);
    p.emit(done({ context: { contextActivities: { parent: [{ id: 'x' }] } } }));
    p.emit(done({ object: { definition: { extensions: { 'http://h5p.org/x-api/h5p-subContentId': 'abc' } } } }));
    p.emit(done({ verb: { id: 'http://adlnet.gov/expapi/verbs/interacted' } }));
    p.emit(done({ result: { score: { raw: 9, max: 5 } } }));
    assert.equal(p.posted.length, 0);
});

test('Ohne bekannten Ursprung: an jede einbettende Seite (CSP regelt das Einbetten)', () => {
    const p = player(undefined);
    p.emit(done({ verb: { id: 'http://adlnet.gov/expapi/verbs/answered' }, result: { score: { raw: 1, max: 1 } } }));
    assert.equal(p.posted[0].origin, '*');
    assert.equal(p.posted[0].data.completed, false);
    assert.equal(p.posted[0].data.seconds, null);
});
