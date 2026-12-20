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

    function precache(registration) {
        var manifest = sameOriginUrl(config.manifest);

        if (!manifest) {
            return;
        }

        fetch(manifest.href, { credentials: 'same-origin' })
            .then(function (response) {
                return response.ok ? response.json() : null;
            })
            .then(function (data) {
                if (!data || !Array.isArray(data.urls) || !registration.active) {
                    return;
                }

                var urls = data.urls.filter(function (url) {
                    return sameOriginUrl(url) !== null;
                });

                registration.active.postMessage({ type: 'contao-h5p-precache', urls: urls });
            })
            .catch(function () {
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
                .then(precache)
                .catch(function () {
                });
        }
    }
})();
