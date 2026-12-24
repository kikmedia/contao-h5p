(function () {
    'use strict';

    var element = document.getElementById('contao-h5p-config');

    if (!(element instanceof HTMLDivElement)) {
        return;
    }

    var integration;

    try {
        integration = JSON.parse(element.getAttribute('data-integration') || '');
    } catch (e) {
        return;
    }

    if (!integration || typeof integration !== 'object' || Array.isArray(integration)) {
        return;
    }

    window.H5PIntegration = integration;

    var config = integration.contaoH5p && typeof integration.contaoH5p === 'object' ? integration.contaoH5p : {};

    function sameOriginUrl(value) {
        if (typeof value !== 'string' || value === '') {
            return null;
        }

        try {
            var url = new URL(value, window.location.origin);

            return url.origin === window.location.origin && url.protocol === 'https:' ? url : null;
        } catch (e) {
            return null;
        }
    }

    // Sagt der einbettenden Seite, ob die Übung offline bereit ist. Enthält nur Zähler, keine Inhalte.
    // Wer den Player einbetten darf, regelt die CSP (frame-ancestors).
    function report(message) {
        if (window.parent !== window) {
            // Nur ein Status ohne Inhalte; die einbettende Seite kann jede erlaubte Domain sein.
            // nosemgrep: javascript.browser.security.wildcard-postmessage-configuration.wildcard-postmessage-configuration
            window.parent.postMessage({
                type: 'contao-h5p-offline',
                state: message.state,
                done: message.done || 0,
                failed: message.failed || 0,
                total: message.total || 0
            }, '*');
        }
    }

    // Nach einem Update erst den neuen Service Worker abwarten.
    function current(registration) {
        return registration.update().catch(function () {
        }).then(function () {
            var worker = registration.installing || registration.waiting;

            if (!worker) {
                return registration;
            }

            return new Promise(function (resolve) {
                worker.addEventListener('statechange', function () {
                    if (worker.state === 'activated' || worker.state === 'redundant') {
                        resolve(registration);
                    }
                });

                if (worker.state === 'activated') {
                    resolve(registration);
                }
            });
        });
    }

    function precache(registration) {
        var manifest = sameOriginUrl(config.manifest);

        if (!manifest) {
            report({ state: 'unavailable' });

            return;
        }

        fetch(manifest.href, { credentials: 'same-origin' })
            .then(function (response) {
                return response.ok ? response.json() : null;
            })
            .then(function (data) {
                if (!data || !Array.isArray(data.urls) || !registration.active) {
                    report({ state: 'failed' });

                    return;
                }

                var urls = data.urls.filter(function (url) {
                    return sameOriginUrl(url) !== null;
                });

                var channel = new MessageChannel();

                channel.port1.onmessage = function (event) {
                    report(event.data);
                };
                registration.active.postMessage({
                    type: 'contao-h5p-precache',
                    urls: urls,
                    contentId: config.contentId,
                    contentVersion: Number.isInteger(data.contentVersion) && data.contentId === config.contentId ? data.contentVersion : null
                }, [channel.port2]);
            })
            .catch(function () {
                report({ state: 'failed' });
            });
    }

    if (config.offline === false && Number.isInteger(config.contentId) && config.contentId > 0 && 'serviceWorker' in navigator) {
        navigator.serviceWorker.getRegistration()
            .then(function (registration) {
                if (registration && registration.active) {
                    registration.active.postMessage({ type: 'contao-h5p-remove', contentId: config.contentId });
                }
            })
            .catch(function () {
            });
    }

    if (config.offline === true && 'serviceWorker' in navigator) {
        var worker = sameOriginUrl(config.serviceWorker);

        if (worker) {
            navigator.serviceWorker
                .register(worker.href, { scope: new URL('./', worker.href).pathname })
                .then(function () {
                    return navigator.serviceWorker.ready;
                })
                .then(current)
                .then(precache)
                .catch(function () {
                    report({ state: 'failed' });
                });
        }
    } else {
        report({ state: 'unavailable' });
    }
})();
