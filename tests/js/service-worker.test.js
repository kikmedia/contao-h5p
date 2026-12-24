/*
 * Teilabrufe (Range) im Service Worker. Ohne Pakete: node --test tests/js/*.test.js
 */
'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const ORIGIN = 'https://h5p.example.org';
const AUDIO = ORIGIN + '/_h5p/files/content/7/audios/a.mp3';
const EMBED = ORIGIN + '/_h5p/embed/3';

function worker(network) {
    const store = new Map();
    const cache = {
        match: async (k) => store.get(typeof k === 'string' ? k : k.url)?.clone(),
        put: async (k, r) => void store.set(typeof k === 'string' ? k : k.url, r),
        delete: async (k) => store.delete(typeof k === 'string' ? k : k.url),
        keys: async () => [...store.keys()].map((url) => ({ url })),
    };
    const listeners = {};
    const self = {
        location: new URL(ORIGIN + '/_h5p/sw.js'),
        addEventListener: (name, fn) => { listeners[name] = fn; },
    };
    vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../../public/h5p-sw.js'), 'utf8'), {
        self, caches: { open: async () => cache }, fetch: network, URL, Response, Headers, Promise, Number, String, Math,
    });

    return {
        store,
        async precache(urls, extra = {}) {
            const pending = [];
            const reports = [];
            listeners.message({
                origin: ORIGIN,
                data: Object.assign({ type: 'contao-h5p-precache', urls }, extra),
                ports: [{ postMessage: (message) => reports.push(message) }],
                waitUntil: (p) => pending.push(p),
            });
            await Promise.all(pending);

            return reports;
        },
        async request(url, range) {
            const pending = [];
            let answer;
            listeners.fetch({
                request: { method: 'GET', url, headers: new Headers(range ? { range } : {}) },
                respondWith: (p) => { answer = p; },
                waitUntil: (p) => pending.push(p),
            });
            const response = await answer;
            await Promise.all(pending);

            return response;
        },
    };
}

const offline = async () => { throw new TypeError('offline'); };
const copy = () => new Response('0123456789', { headers: { 'Content-Type': 'audio/mpeg' } });

for (const [range, body, contentRange] of [
    ['bytes=0-', '0123456789', 'bytes 0-9/10'],
    ['bytes=2-4', '234', 'bytes 2-4/10'],
    ['bytes=8-99', '89', 'bytes 8-9/10'],
    ['bytes=-3', '789', 'bytes 7-9/10'],
]) {
    test('offline ' + range, async () => {
        const w = worker(offline);
        w.store.set(AUDIO, copy());
        const r = await w.request(AUDIO, range);

        assert.equal(r.status, 206);
        assert.equal(r.headers.get('Content-Range'), contentRange);
        assert.equal(r.headers.get('Content-Length'), String(body.length));
        assert.equal(r.headers.get('Content-Type'), 'audio/mpeg');
        assert.equal(await r.text(), body);
    });
}

test('offline außerhalb der Datei: 416', async () => {
    const w = worker(offline);
    w.store.set(AUDIO, copy());
    const r = await w.request(AUDIO, 'bytes=10-');

    assert.equal(r.status, 416);
    assert.equal(r.headers.get('Content-Range'), 'bytes */10');
});

test('offline ohne Kopie: Netzwerkfehler', async () => {
    await assert.rejects(worker(offline).request(AUDIO, 'bytes=0-'), TypeError);
});

test('online: Antwort des Servers, Teilantwort wird nicht gespeichert', async () => {
    const w = worker(async () => new Response('01', { status: 206 }));
    const r = await w.request(AUDIO, 'bytes=0-1');

    assert.equal(r.status, 206);
    assert.equal(w.store.size, 0);
});

test('entzogener Zugriff löscht auch beim Teilabruf alle Kopien des Inhalts', async () => {
    const w = worker(async () => new Response('', { status: 403 }));
    w.store.set(AUDIO, copy());
    w.store.set(EMBED, new Response('x', { headers: { 'X-H5P-Content': '7' } }));
    w.store.set(ORIGIN + '/_h5p/files/content/77/b.mp3', copy());
    const r = await w.request(AUDIO, 'bytes=0-');

    assert.equal(r.status, 403);
    assert.deepEqual([...w.store.keys()], [ORIGIN + '/_h5p/files/content/77/b.mp3']);
});

test('Vorausladen meldet Fortschritt und „bereit“', async () => {
    const w = worker(async () => copy());
    const reports = await w.precache([EMBED + '?_hash=a', AUDIO]);

    assert.deepEqual(reports.map((r) => [r.state, r.done]), [['progress', 1], ['progress', 2], ['ready', undefined]]);
    assert.deepEqual([...w.store.keys()], [EMBED, AUDIO]);
});

for (const [name, network] of [
    ['Netz bricht ab', offline],
    ['Serverfehler', async () => new Response('', { status: 503 })],
    ['Antwort mit no-store', async () => new Response('', { headers: { 'Cache-Control': 'no-store' } })],
]) {
    test('Vorausladen meldet fehlende Dateien: ' + name, async () => {
        const reports = await worker(async (url) => (url === AUDIO ? network() : copy())).precache([EMBED, AUDIO]);
        const last = reports.at(-1);

        assert.deepEqual([last.state, last.failed, last.total], ['failed', 1, 2]);
    });
}

const denied = (headers = {}) => async () => new Response('', { status: 403, headers: { 'Cache-Control': 'no-store', ...headers } });
const page = () => new Response('Player', { headers: { 'X-H5P-Content': '7' } });

test('abgelaufen: Kopie bleibt und wird gezeigt', async () => {
    const w = worker(denied({ 'X-H5P-Expired': '1' }));
    w.store.set(AUDIO, copy());
    w.store.set(EMBED, page());

    assert.equal(await (await w.request(EMBED + '?r=1')).text(), 'Player');
    assert.equal(await (await w.request(AUDIO)).text(), '0123456789');
    assert.equal((await w.request(AUDIO, 'bytes=2-4')).status, 206);
    await w.precache([AUDIO]);
    assert.equal(w.store.size, 2);
});

test('entzogen: Kopie wird gelöscht', async () => {
    const w = worker(denied());
    w.store.set(AUDIO, copy());
    w.store.set(EMBED, page());

    assert.equal((await w.request(EMBED + '?r=1')).status, 403);
    assert.equal(w.store.size, 0);
});

test('neue Inhaltsversion verwirft alte Kopien des Inhalts', async () => {
    const w = worker(async () => new Response('neu'));
    await w.precache([AUDIO], { contentId: 7, contentVersion: 1 });
    w.store.set(ORIGIN + '/_h5p/files/content/7/images/alt.png', new Response('alt'));
    w.store.set(ORIGIN + '/_h5p/files/content/77/b.mp3', copy());

    await w.precache([AUDIO], { contentId: 7, contentVersion: 1 });
    assert.ok(w.store.has(ORIGIN + '/_h5p/files/content/7/images/alt.png'));

    await w.precache([AUDIO], { contentId: 7, contentVersion: 2 });
    assert.ok(!w.store.has(ORIGIN + '/_h5p/files/content/7/images/alt.png'));
    assert.ok(w.store.has(ORIGIN + '/_h5p/files/content/77/b.mp3'));
    assert.equal(await (await w.store.get(AUDIO)).text(), 'neu');
});

test('Version ohne gültige Inhalts-ID wird ignoriert', async () => {
    const w = worker(async () => new Response('x'));
    await w.precache([AUDIO], { contentId: '7/../8', contentVersion: 2 });

    assert.deepEqual([...w.store.keys()], [AUDIO]);
});
