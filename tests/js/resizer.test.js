/*
 * Hinweis bei gestörtem Player. Ohne Pakete: node --test tests/js/*.test.js
 */
'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const ORIGIN = 'https://h5p.example.org';

function element(tag) {
    const listeners = {};
    const attributes = {};
    return {
        tagName: tag, hidden: false, children: [], style: {}, listeners, attributes, textContent: '', parentNode: null,
        setAttribute(k, v) { attributes[k] = String(v); },
        getAttribute(k) { return k in attributes ? attributes[k] : null; },
        addEventListener(name, fn) { (listeners[name] ||= []).push(fn); },
        dispatchEvent(event) { this.dispatched = (this.dispatched || []).concat(event); return true; },
        appendChild(child) { child.parentNode = this; this.children.push(child); return child; },
        insertBefore(child) { child.parentNode = this; this.children.push(child); return child; },
        fire(name) { (listeners[name] || []).forEach((fn) => fn({})); },
    };
}

function page() {
    const timers = [];
    const posted = [];
    const parent = element('div');
    const iframe = element('iframe');
    iframe.setAttribute('data-h5p-origin', ORIGIN);
    iframe.setAttribute('data-h5p-unavailable', 'Gerade gestört.');
    iframe.contentWindow = { postMessage: (data) => posted.push(data.action) };
    let src = ORIGIN + '/_h5p/embed/1';
    let loads = 0;
    Object.defineProperty(iframe, 'src', { get: () => src, set: (v) => { src = v; loads++; } });
    parent.appendChild(iframe);
    const winListeners = {};
    const window = {
        location: { origin: 'https://www.example.org' },
        addEventListener: (name, fn) => { winListeners[name] = fn; },
        setTimeout: (fn, ms) => timers.push({ fn, ms }) ,
        clearTimeout: (id) => { if (timers[id - 1]) timers[id - 1].fn = () => {}; },
    };
    const document = {
        readyState: 'complete',
        querySelectorAll: () => [iframe],
        createElement: element,
    };
    class CustomEvent { constructor(type, init) { this.type = type; this.detail = init.detail; } }
    const reports = [];
    class FormData { constructor() { this.fields = {}; } append(k, v) { this.fields[k] = v; } }
    const fetch = (url, init) => { reports.push({ url, init }); return Promise.resolve(); };
    vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../../public/h5p-resizer.js'), 'utf8'), {
        window, document, navigator: { onLine: true }, URL, CustomEvent, FormData, fetch,
    });

    window.location.pathname = '/biene-2';

    return {
        iframe, parent, timers, posted, reports,
        get loads() { return loads; },
        hello: (origin = ORIGIN) => winListeners.message({ data: { context: 'h5p', action: 'hello' }, source: iframe.contentWindow, origin }),
        runTimers: () => timers.splice(0).forEach((t) => t.fn()),
        notice: () => parent.children.find((c) => c.className === 'h5p-unavailable'),
    };
}

test('Player meldet sich: kein Hinweis', () => {
    const p = page();
    p.iframe.fire('load');
    p.hello();
    p.runTimers();
    assert.equal(p.notice(), undefined);
    assert.equal(p.iframe.hidden, false);
});

test('Player meldet sich nicht: Hinweis statt Player, Ereignis für Meldungen', () => {
    const p = page();
    p.iframe.fire('load');
    assert.equal(p.timers.at(-1).ms, 8000);
    p.runTimers();
    const notice = p.notice();
    assert.ok(notice);
    assert.equal(p.iframe.hidden, true);
    assert.equal(notice.children[0].textContent, 'Gerade gestört.');
    assert.equal(notice.children[1].textContent, 'Erneut versuchen');
    assert.equal(p.iframe.dispatched[0].type, 'contao-h5p:unavailable');
    assert.equal(p.iframe.dispatched[0].detail.origin, ORIGIN);
});

test('Erneut versuchen lädt den Player neu; meldet er sich, verschwindet der Hinweis', () => {
    const p = page();
    p.iframe.fire('load');
    p.runTimers();
    p.notice().children[1].fire('click');
    assert.equal(p.loads, 1);
    assert.equal(p.iframe.hidden, false);
    assert.equal(p.notice().hidden, true);
    p.iframe.fire('load');
    p.hello();
    p.runTimers();
    assert.equal(p.notice().hidden, true);
    assert.equal(p.iframe.hidden, false);
});

test('Nachricht von fremdem Origin zählt nicht als Lebenszeichen', () => {
    const p = page();
    p.iframe.fire('load');
    p.hello('https://evil.example.net');
    p.runTimers();
    assert.ok(p.notice());
    assert.equal(p.iframe.hidden, true);
});

test('Störung wird einmal an die Seite gemeldet, mit Token, ohne fremde Ziele', () => {
    const p = page();
    p.iframe.setAttribute('data-h5p-report', '/_contao-h5p/meldung');
    p.iframe.setAttribute('data-h5p-report-token', 'abc');
    p.iframe.fire('load');
    p.runTimers();
    p.notice().children[1].fire('click');
    p.iframe.fire('load');
    p.runTimers();
    assert.equal(p.reports.length, 1);
    assert.equal(p.reports[0].url, 'https://www.example.org/_contao-h5p/meldung');
    assert.equal(p.reports[0].init.method, 'POST');
    assert.equal(p.reports[0].init.credentials, 'same-origin');
    assert.deepEqual(p.reports[0].init.body.fields, { REQUEST_TOKEN: 'abc', page: '/biene-2', online: '1' });

    const q = page();
    q.iframe.setAttribute('data-h5p-report', 'https://evil.example.net/x');
    q.iframe.setAttribute('data-h5p-report-token', 'abc');
    q.iframe.fire('load');
    q.runTimers();
    assert.equal(q.reports.length, 0);
});
