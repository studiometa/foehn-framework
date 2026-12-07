/**
 * Føhn — the browser error collector, for `wp foehn errors --browser`.
 *
 * `BrowserErrorScript` prints this file inline, early in `wp_head`, without this
 * comment, so it catches the errors of the first scripts of the page. Its own
 * `<script>` tag gives the endpoint and the build id of the theme in `data-endpoint`
 * and `data-build`.
 *
 * It records:
 *
 * - `error` and `unhandledrejection`;
 * - `error` in the capture phase: the images, scripts and stylesheets that fail to load;
 * - `securitypolicyviolation`;
 * - the `fetch` and XHR calls of the page's origin that fail or return 4xx and 5xx,
 *   read from `PerformanceResourceTiming.responseStatus`. It does not replace `fetch`
 *   or `XMLHttpRequest`.
 *
 * It does not record `console.*` calls, and it does not measure performance.
 *
 * Each fingerprint (type, message and source) is sent once per page view, with a
 * count, and a page view sends at most 20 entries. It sends one `sendBeacon` when the
 * page becomes hidden, and only when an error happened: a page without errors sends
 * nothing.
 *
 * Plain ES5 with no build step, like the editor scripts: it runs in the page before
 * any bundle.
 */
(function (script) {
    'use strict';

    if (!script || !script.dataset || !navigator.sendBeacon || !window.JSON) {
        return;
    }

    var endpoint = script.dataset.endpoint;
    var build = script.dataset.build || null;
    var MAX = 20;
    var seen = {};
    var pending = [];
    var total = 0;
    var scanned = 0;

    function text(value, length) {
        return String(value == null ? '' : value).slice(0, length);
    }

    function add(type, name, message, source, stack) {
        var key = type + '|' + name + '|' + message + '|' + source;

        if (seen[key]) {
            seen[key].count++;
            return;
        }

        if (total >= MAX) {
            return;
        }

        total++;
        seen[key] = {
            type: type,
            name: text(name, 200),
            message: text(message, 1000),
            source: text(source, 2000),
            stack: text(stack, 4000),
            count: 1,
        };
        pending.push(seen[key]);
    }

    function failure(reason) {
        return reason && typeof reason === 'object' ? reason : { message: reason };
    }

    function scan() {
        var entries = window.performance && performance.getEntriesByType ? performance.getEntriesByType('resource') : [];

        for (; scanned < entries.length; scanned++) {
            var entry = entries[scanned];
            var status = entry.responseStatus;

            if (
                (entry.initiatorType === 'fetch' || entry.initiatorType === 'xmlhttprequest') &&
                typeof status === 'number' &&
                (status === 0 || status >= 400) &&
                entry.name.indexOf(location.origin + '/') === 0
            ) {
                add('resource', entry.initiatorType, status === 0 ? 'Failed' : 'HTTP ' + status, entry.name, '');
            }
        }
    }

    function send() {
        scan();

        if (pending.length === 0) {
            return;
        }

        navigator.sendBeacon(endpoint, JSON.stringify({ url: location.href, build: build, entries: pending }));
        pending = [];
    }

    addEventListener(
        'error',
        function (event) {
            var target = event.target;

            if (target && target !== window && target.tagName) {
                add('resource', target.tagName.toLowerCase(), 'Failed', target.currentSrc || target.src || target.href, '');
                return;
            }

            var error = failure(event.error);
            add('error', error.name || 'Error', error.message || event.message, '', error.stack);
        },
        true
    );

    addEventListener('unhandledrejection', function (event) {
        var reason = failure(event.reason);
        add('rejection', reason.name || 'Error', reason.message, '', reason.stack);
    });

    addEventListener('securitypolicyviolation', function (event) {
        add('csp', event.effectiveDirective || event.violatedDirective, event.blockedURI, event.sourceFile, '');
    });

    addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'hidden') {
            send();
        }
    });

    addEventListener('pagehide', send);
})(document.currentScript);
