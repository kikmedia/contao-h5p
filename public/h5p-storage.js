(function () {
    'use strict';

    if (typeof window.H5P !== 'object' || window.H5P === null || typeof window.H5PIntegration !== 'object') {
        return;
    }

    if (typeof window.H5P.XAPIEvent === 'function' && typeof window.H5P.createUUID === 'function') {
        var visitor = 'not-trackable-' + window.H5P.createUUID();

        window.H5P.XAPIEvent.prototype.setActor = function () {
            this.data.statement.actor = {
                account: { name: visitor, homePage: window.H5PIntegration.siteUrl },
                objectType: 'Agent'
            };
        };
    }

    try {
        window.localStorage.removeItem('H5PUserUUID');
    } catch (e) {
    }

    var config = window.H5PIntegration.contaoH5p && typeof window.H5PIntegration.contaoH5p === 'object'
        ? window.H5PIntegration.contaoH5p
        : {};
    var prefix = typeof config.storageKey === 'string' ? config.storageKey : 'contao-h5p';
    var store = null;

    try {
        if (config.storage === 'local') {
            store = window.localStorage;
        } else if (config.storage === 'session') {
            store = window.sessionStorage;
        }

        if (store) {
            store.setItem(prefix + ':test', '1');
            store.removeItem(prefix + ':test');
        }
    } catch (e) {
        store = null;
    }

    function key(dataId, subContentId) {
        return prefix + ':' + String(dataId) + ':' + String(subContentId || 0);
    }

    window.H5P.getUserData = function (contentId, dataId, done, subContentId) {
        if (typeof done !== 'function') {
            return;
        }

        if (!store) {
            done(undefined, undefined);

            return;
        }

        var raw = null;

        try {
            raw = store.getItem(key(dataId, subContentId));
        } catch (e) {
            raw = null;
        }

        if (raw === null) {
            done(undefined, undefined);

            return;
        }

        try {
            done(undefined, JSON.parse(raw));
        } catch (e) {
            done(e, undefined);
        }
    };

    window.H5P.setUserData = function (contentId, dataId, data, extras) {
        if (!store) {
            return;
        }

        var options = extras && typeof extras === 'object' ? extras : {};

        try {
            store.setItem(key(dataId, options.subContentId), JSON.stringify(data));
        } catch (e) {
        }
    };

    window.H5P.deleteUserData = function (contentId, dataId, subContentId) {
        if (!store) {
            return;
        }

        try {
            store.removeItem(key(dataId, subContentId));
        } catch (e) {
        }
    };
})();
