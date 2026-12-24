(function () {
    'use strict';

    if (window.contaoH5pResizer === true) {
        return;
    }

    window.contaoH5pResizer = true;

    var ready = [];

    // Meldet sich der Player nach dem Laden nicht, ist die H5P-Subdomain gestört (Fehlerseite, kein Netz, Zertifikat).
    var HELLO_TIMEOUT = 8000;
    var LOAD_TIMEOUT = 30000;
    var watch = [];

    function players() {
        return Array.prototype.slice.call(document.querySelectorAll('iframe.h5p-player'));
    }

    function expectedOrigin(iframe) {
        try {
            var url = new URL(iframe.getAttribute('data-h5p-origin') || '');

            return url.protocol === 'https:' && url.origin !== window.location.origin ? url.origin : '';
        } catch (e) {
            return '';
        }
    }

    function send(iframe, action) {
        var origin = expectedOrigin(iframe);

        if (iframe.contentWindow && origin !== '') {
            iframe.contentWindow.postMessage({ context: 'h5p', action: action }, origin);
        }
    }

    function toHeight(value) {
        return typeof value === 'number' && isFinite(value) && value >= 0 && value < 100000 ? Math.round(value) : null;
    }

    window.addEventListener('message', function (event) {
        var data = event.data;

        if (!data || typeof data !== 'object' || data.context !== 'h5p' || typeof data.action !== 'string') {
            return;
        }

        var iframe = null;

        players().forEach(function (candidate) {
            if (candidate.contentWindow === event.source) {
                iframe = candidate;
            }
        });

        if (!iframe || event.origin !== expectedOrigin(iframe) || event.origin === '') {
            return;
        }

        if (data.action === 'hello') {
            iframe.style.width = '100%';
            recovered(iframe);

            if (iframe.getAttribute('data-h5p-state') !== 'ready') {
                iframe.setAttribute('data-h5p-state', 'ready');
                emit(iframe, 'contao-h5p:ready', { origin: event.origin }, false);
            }

            if (ready.indexOf(iframe) === -1) {
                ready.push(iframe);
            }

            send(iframe, 'hello');
        } else if (data.action === 'prepareResize') {
            var scrollHeight = toHeight(data.scrollHeight);
            var clientHeight = toHeight(data.clientHeight);

            if (scrollHeight === null || clientHeight === null) {
                return;
            }

            if (iframe.clientHeight !== scrollHeight || scrollHeight !== clientHeight) {
                iframe.style.height = clientHeight + 'px';
                send(iframe, 'resizePrepared');
            }
        } else if (data.action === 'resize') {
            var height = toHeight(data.scrollHeight);

            if (height !== null) {
                iframe.style.height = height + 'px';
            }
        }
    });

    window.addEventListener('resize', function () {
        ready.forEach(function (iframe) {
            send(iframe, 'resize');
        });
    });

    function emit(iframe, name, detail, cancelable) {
        var event;

        try {
            event = new CustomEvent(name, { bubbles: true, cancelable: cancelable, detail: detail });
        } catch (e) {
            event = document.createEvent('CustomEvent');
            event.initCustomEvent(name, true, cancelable, detail);
        }

        return iframe.dispatchEvent(event);
    }

    // Die Signatur der Player-Adresse ist abgelaufen (etwa bei einer gespeicherten Seite); dann hilft nur eine neue Seite.
    function expired(iframe) {
        try {
            var expiration = Number(new URL(iframe.src).searchParams.get('_expiration'));

            return expiration > 0 && expiration * 1000 <= Date.now();
        } catch (e) {
            return false;
        }
    }

    function state(iframe) {
        for (var i = 0; i < watch.length; i++) {
            if (watch[i].iframe === iframe) {
                return watch[i];
            }
        }

        var entry = { iframe: iframe, timer: 0, notice: null, greeted: false, loaded: false };
        watch.push(entry);

        return entry;
    }

    function arm(iframe, delay) {
        var entry = state(iframe);

        window.clearTimeout(entry.timer);
        entry.greeted = false;
        entry.timer = window.setTimeout(function () {
            if (!entry.greeted) {
                unavailable(entry);
            }
        }, delay);
    }

    function recovered(iframe) {
        var entry = state(iframe);

        entry.greeted = true;
        window.clearTimeout(entry.timer);

        if (entry.notice) {
            entry.notice.hidden = true;
        }

        iframe.hidden = false;
    }

    function unavailable(entry) {
        var iframe = entry.iframe;

        if (!entry.notice) {
            var notice = document.createElement('div');
            var text = document.createElement('p');
            var button = document.createElement('button');

            notice.className = 'h5p-unavailable';
            notice.setAttribute('role', 'status');
            text.className = 'h5p-unavailable__text';
            text.textContent = iframe.getAttribute('data-h5p-unavailable') || 'Die Übung ist gerade nicht erreichbar. Bitte später noch einmal versuchen.';
            button.type = 'button';
            button.className = 'h5p-unavailable__retry';
            button.textContent = iframe.getAttribute('data-h5p-retry') || 'Erneut versuchen';
            button.addEventListener('click', function () {
                var stale = expired(iframe);

                // Die einbettende Seite kann das Neuladen selbst übernehmen (preventDefault).
                if (!emit(iframe, 'contao-h5p:retry', { expired: stale }, true)) {
                    return;
                }

                if (stale) {
                    window.location.reload();

                    return;
                }

                notice.hidden = true;
                iframe.hidden = false;
                iframe.setAttribute('data-h5p-state', 'loading');
                arm(iframe, LOAD_TIMEOUT);
                iframe.src = iframe.src;
            });

            notice.appendChild(text);
            notice.appendChild(button);
            iframe.parentNode.insertBefore(notice, iframe.nextSibling);
            entry.notice = notice;
        }

        iframe.hidden = true;
        iframe.setAttribute('data-h5p-state', 'unavailable');
        entry.notice.hidden = false;

        var detail = { origin: expectedOrigin(iframe), online: navigator.onLine !== false };

        emit(iframe, 'contao-h5p:unavailable', detail, false);
        report(iframe, detail);
    }

    var reported = false;

    function report(iframe, detail) {
        var url = iframe.getAttribute('data-h5p-report');
        var token = iframe.getAttribute('data-h5p-report-token');

        // Ohne Netz kommt die Meldung ohnehin nicht an; eine Meldung je Seitenaufruf genügt.
        if (reported || !url || !token || !detail.online || typeof fetch !== 'function' || typeof FormData !== 'function') {
            return;
        }

        var target;

        try {
            target = new URL(url, window.location.origin);
        } catch (e) {
            return;
        }

        if (target.origin !== window.location.origin) {
            return;
        }

        reported = true;

        var body = new FormData();
        body.append('REQUEST_TOKEN', token);
        body.append('page', window.location.pathname);
        body.append('online', detail.online ? '1' : '0');

        fetch(target.href, { method: 'POST', body: body, credentials: 'same-origin', keepalive: true }).catch(function () {});
    }

    function observe(iframe) {
        // Mit loading="lazy" lädt der Player erst sichtbar; erst dann läuft die Frist.
        if (!('IntersectionObserver' in window)) {
            arm(iframe, LOAD_TIMEOUT);

            return;
        }

        var observer = new IntersectionObserver(function (entries) {
            if (entries.some(function (entry) { return entry.isIntersecting; })) {
                observer.disconnect();

                // Hat der Rahmen schon geladen (etwa eine Fehlerseite), läuft bereits die kurze Frist.
                if (!state(iframe).greeted && !state(iframe).loaded) {
                    arm(iframe, LOAD_TIMEOUT);
                }
            }
        }, { rootMargin: '200px' });

        observer.observe(iframe);
    }

    function init() {
        players().forEach(function (iframe) {
            iframe.style.width = '100%';
            iframe.style.border = '0';
            iframe.setAttribute('data-h5p-state', 'loading');
            iframe.addEventListener('load', function () {
                // Ein laufender Player beantwortet „ready“ mit „hello“, auch nach einem Neuladen.
                state(iframe).loaded = true;
                arm(iframe, HELLO_TIMEOUT);
                send(iframe, 'ready');
            });

            // Nur an einen schon geladenen Player senden; solange about:blank drin ist, warnt der Browser sonst.
            if (iframe.contentDocument === null) {
                send(iframe, 'ready');
            }

            observe(iframe);
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
