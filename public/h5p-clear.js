(function () {
    'use strict';

    function report(ok) {
        if (window.parent !== window) {
            // Nur ein Status ohne Inhalte; die einbettende Seite kann jede erlaubte Domain sein.
            // nosemgrep: javascript.browser.security.wildcard-postmessage-configuration.wildcard-postmessage-configuration
            window.parent.postMessage({ type: 'contao-h5p-cleared', ok: ok }, '*');
        }
    }

    [function () { return window.localStorage; }, function () { return window.sessionStorage; }].forEach(function (get) {
        try {
            var store = get();

            Object.keys(store).forEach(function (key) {
                if (key.indexOf('contao-h5p:') === 0) {
                    store.removeItem(key);
                }
            });
        } catch (e) {
            // Ohne Zugriff auf den Speicher liegt dort auch nichts.
        }
    });

    if (!('caches' in window)) {
        report(true);

        return;
    }

    window.caches.keys().then(function (keys) {
        return Promise.all(keys.filter(function (key) {
            return key.indexOf('contao-h5p-') === 0;
        }).map(function (key) {
            return window.caches.delete(key);
        }));
    }).then(function () {
        report(true);
    }, function () {
        report(false);
    });
})();
