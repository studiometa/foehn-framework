/**
 * Tests for the browser error collector, printed inline in `wp_head`.
 *
 * It is plain ES5 reading browser globals, so a `vm` context with the few globals it
 * reads is enough: no jsdom.
 *
 * Run with `npm run test:editor`.
 */
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';

const SOURCE = readFileSync(new URL('../../resources/js/browser-errors.js', import.meta.url), 'utf8');

/**
 * Run the collector in a fake page and return a way to fire events and read the beacons.
 */
function page(resources = []) {
    const listeners = {};
    const beacons = [];
    const window = {
        addEventListener(type, listener) {
            (listeners[type] ||= []).push(listener);
        },
        document: {
            visibilityState: 'visible',
            currentScript: { dataset: { endpoint: 'https://site.test/wp-json/foehn/v1/browser-errors', build: 'abc12345' } },
        },
        navigator: {
            sendBeacon(url, body) {
                beacons.push({ url, body: JSON.parse(body) });
                return true;
            },
        },
        location: { href: 'https://site.test/about/?q=1', origin: 'https://site.test' },
        performance: { getEntriesByType: () => resources },
        JSON,
        String,
    };
    window.window = window;

    vm.runInNewContext(SOURCE, window);

    return {
        beacons,
        fire(type, event = {}) {
            for (const listener of listeners[type] || []) {
                listener({ target: window, ...event });
            }
        },
        hide() {
            window.document.visibilityState = 'hidden';
            this.fire('visibilitychange');
        },
    };
}

test('a page without errors sends nothing', () => {
    const p = page();

    p.hide();
    p.fire('pagehide');

    assert.equal(p.beacons.length, 0);
});

test('sends each fingerprint once, with a count, when the page is hidden', () => {
    const p = page();
    const error = { name: 'TypeError', message: 'x is undefined', stack: 'TypeError: x\n    at f (https://site.test/dist/app.js:1:2)' };

    p.fire('error', { error, message: 'Uncaught TypeError: x is undefined' });
    p.fire('error', { error, message: 'Uncaught TypeError: x is undefined' });
    p.fire('unhandledrejection', { reason: new Error('nope') });
    p.hide();

    assert.equal(p.beacons.length, 1);
    assert.equal(p.beacons[0].url, 'https://site.test/wp-json/foehn/v1/browser-errors');
    assert.equal(p.beacons[0].body.url, 'https://site.test/about/?q=1');
    assert.equal(p.beacons[0].body.build, 'abc12345');
    assert.deepEqual(
        p.beacons[0].body.entries.map((entry) => [entry.type, entry.name, entry.message, entry.count]),
        [
            ['error', 'TypeError', 'x is undefined', 2],
            ['rejection', 'Error', 'nope', 1],
        ],
    );

    p.fire('pagehide');

    assert.equal(p.beacons.length, 1, 'nothing new, nothing sent');
});

test('records failed resources, failed fetch calls of the origin and CSP violations', () => {
    const p = page([
        { initiatorType: 'fetch', responseStatus: 404, name: 'https://site.test/wp-json/x' },
        { initiatorType: 'xmlhttprequest', responseStatus: 0, name: 'https://site.test/ajax' },
        { initiatorType: 'fetch', responseStatus: 500, name: 'https://other.test/api' },
        { initiatorType: 'fetch', responseStatus: 200, name: 'https://site.test/ok' },
        { initiatorType: 'img', responseStatus: 404, name: 'https://site.test/a.jpg' },
    ]);

    p.fire('error', { target: { tagName: 'IMG', src: 'https://site.test/missing.jpg' } });
    p.fire('securitypolicyviolation', { effectiveDirective: 'script-src-elem', blockedURI: 'https://cdn.test/x.js' });
    p.hide();

    assert.deepEqual(
        p.beacons[0].body.entries.map((entry) => [entry.type, entry.name, entry.message, entry.source]),
        [
            ['resource', 'img', 'Failed', 'https://site.test/missing.jpg'],
            ['csp', 'script-src-elem', 'https://cdn.test/x.js', ''],
            ['resource', 'fetch', 'HTTP 404', 'https://site.test/wp-json/x'],
            ['resource', 'xmlhttprequest', 'Failed', 'https://site.test/ajax'],
        ],
    );
});

test('sends at most 20 entries for a page view', () => {
    const p = page();

    for (let index = 0; index < 30; index++) {
        p.fire('unhandledrejection', { reason: new Error('error ' + index) });
    }

    p.hide();

    assert.equal(p.beacons[0].body.entries.length, 20);
});
