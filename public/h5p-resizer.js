(function () {
    'use strict';

    if (window.contaoH5pResizer === true) {
        return;
    }

    window.contaoH5pResizer = true;

    var ready = [];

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

    function init() {
        players().forEach(function (iframe) {
            iframe.style.width = '100%';
            iframe.style.border = '0';
            iframe.addEventListener('load', function () {
                send(iframe, 'ready');
            });
            send(iframe, 'ready');
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
