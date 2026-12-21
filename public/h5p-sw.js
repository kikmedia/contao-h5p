'use strict';

var CACHE = 'contao-h5p-v3';
var SCOPE = new URL('./', self.location.href).pathname;
var MAX_PRECACHE = 5000;
var CONTENT_HEADER = 'X-H5P-Content';

function isOurs(url) {
    if (url.origin !== self.location.origin || url.protocol !== 'https:') {
        return false;
    }

    return url.pathname.indexOf(SCOPE) === 0
        && url.pathname.indexOf(SCOPE + 'manifest/') !== 0
        && url.pathname !== SCOPE + 'clear'
        && url.pathname !== SCOPE + 'sw.js'
        && url.pathname.indexOf(SCOPE + '__') !== 0;
}

// Merkt sich je Inhalt die Offline-Version; ändert sie sich, werden alle Kopien des Inhalts verworfen.
function checkVersion(cache, id, version) {
    if (!Number.isInteger(id) || id <= 0 || !Number.isInteger(version) || version < 0) {
        return Promise.resolve();
    }

    var key = self.location.origin + SCOPE + '__version/' + id;

    return cache.match(key).then(function (hit) {
        return hit ? hit.text() : null;
    }).then(function (stored) {
        var purge = stored !== null && stored !== String(version) ? purgeContent(cache, String(id)) : Promise.resolve();

        return purge.then(function () {
            return cache.put(key, new Response(String(version)));
        });
    });
}

function isContent(url) {
    return url.pathname.indexOf(SCOPE + 'files/content/') === 0;
}

function isEmbed(url) {
    return url.pathname.indexOf(SCOPE + 'embed/') === 0;
}

function cacheKey(url) {
    return isEmbed(url) ? url.origin + url.pathname : url.href;
}

function contentIdOf(url) {
    var match = isContent(url) ? url.pathname.slice((SCOPE + 'files/content/').length).match(/^([0-9]+)\//) : null;

    return match ? match[1] : null;
}

// Adresse oder Cookie nur abgelaufen, z. B. weil die Seite bei schwachem Netz aus dem Speicher kam: Kopie behalten.
function expired(response) {
    return response.status === 403 && response.headers.get('X-H5P-Expired') === '1';
}

function revoked(response) {
    if (expired(response)) {
        return false;
    }

    return response.status === 401 || response.status === 403 || response.status === 410
        || (response.headers.get('Cache-Control') || '').indexOf('no-store') !== -1;
}

function purgeContent(cache, id) {
    return cache.keys().then(function (requests) {
        return Promise.all(requests.map(function (request) {
            var url = new URL(request.url);

            if (contentIdOf(url) === id) {
                return cache.delete(request);
            }

            if (!isEmbed(url)) {
                return null;
            }

            return cache.match(request).then(function (page) {
                return page && page.headers.get(CONTENT_HEADER) === id ? cache.delete(request) : null;
            });
        }));
    });
}

function discard(cache, url, key, response) {
    if (isEmbed(url)) {
        if (!revoked(response) && response.status !== 404) {
            return Promise.resolve();
        }

        return cache.match(key).then(function (page) {
            var id = (page && page.headers.get(CONTENT_HEADER)) || response.headers.get(CONTENT_HEADER);

            return cache.delete(key).then(function () {
                return id ? purgeContent(cache, id) : null;
            });
        });
    }

    var contentId = contentIdOf(url);

    if (contentId !== null && revoked(response)) {
        return purgeContent(cache, contentId);
    }

    return response.status === 404 ? cache.delete(key) : Promise.resolve();
}

function storable(response) {
    return response && response.status === 200
        && (response.headers.get('Cache-Control') || '').indexOf('no-store') === -1;
}

self.addEventListener('install', function () {
    self.skipWaiting();
});

self.addEventListener('activate', function (event) {
    event.waitUntil(
        caches.keys()
            .then(function (keys) {
                return Promise.all(keys.filter(function (key) {
                    return key.indexOf('contao-h5p-') === 0 && key !== CACHE;
                }).map(function (key) {
                    return caches.delete(key);
                }));
            })
            .then(function () {
                return self.clients.claim();
            })
    );
});

// Meldet nach jeder Datei den Stand und am Ende, wie viele Dateien fehlen.
function precache(urls, report) {
    return caches.open(CACHE).then(function (cache) {
        var list = urls.slice(0, MAX_PRECACHE);
        var failed = urls.length - list.length;
        var done = 0;

        function next(stored) {
            done++;
            failed += stored === false ? 1 : 0;
            report({ state: 'progress', done: done, total: urls.length });
        }

        return list.reduce(function (chain, raw) {
            return chain.then(function () {
                var url;

                try {
                    url = new URL(raw, self.location.origin);
                } catch (e) {
                    return null;
                }

                if (!isOurs(url)) {
                    return null;
                }

                var key = cacheKey(url);

                return cache.match(key).then(function (hit) {
                    if (hit) {
                        return null;
                    }

                    return fetch(url.href, { credentials: 'same-origin' }).then(function (response) {
                        return storable(response) ? cache.put(key, response) : discard(cache, url, key, response).then(function () {
                            return false;
                        });
                    }).catch(function () {
                        return false;
                    });
                });
            }).then(next);
        }, Promise.resolve()).then(function () {
            report({ state: failed === 0 ? 'ready' : 'failed', failed: failed, total: urls.length });
        });
    });
}

self.addEventListener('message', function (event) {
    var data = event.data;

    if (event.origin !== self.location.origin || !data || typeof data !== 'object') {
        return;
    }

    if (data.type === 'contao-h5p-remove') {
        if (Number.isInteger(data.contentId) && data.contentId > 0) {
            event.waitUntil(caches.open(CACHE).then(function (cache) {
                return purgeContent(cache, String(data.contentId));
            }));
        }

        return;
    }

    if (data.type !== 'contao-h5p-precache' || !Array.isArray(data.urls)) {
        return;
    }

    var urls = data.urls.filter(function (url) {
        return typeof url === 'string';
    });

    var port = event.ports && event.ports[0];

    event.waitUntil(caches.open(CACHE).then(function (cache) {
        return checkVersion(cache, data.contentId, data.contentVersion);
    }).then(function () {
        return precache(urls, function (message) {
            if (port) {
                port.postMessage(message);
            }
        });
    }));
});

function networkFirst(event, url, key) {
    return caches.open(CACHE).then(function (cache) {
        return fetch(event.request).then(function (response) {
            event.waitUntil(storable(response) ? cache.put(key, response.clone()) : discard(cache, url, key, response));

            return expired(response) ? cache.match(key).then(function (hit) {
                return hit || response;
            }) : response;
        }).catch(function (error) {
            return cache.match(key).then(function (hit) {
                if (hit) {
                    return hit;
                }

                throw error;
            });
        });
    });
}

function cacheFirst(request, key) {
    return caches.open(CACHE).then(function (cache) {
        return cache.match(key).then(function (hit) {
            if (hit) {
                return hit;
            }

            return fetch(request).then(function (response) {
                if (storable(response)) {
                    cache.put(key, response.clone());
                }

                return response;
            });
        });
    });
}

function partial(response, range) {
    var match = /^bytes=(\d*)-(\d*)$/.exec(range);

    if (!match || (match[1] === '' && match[2] === '')) {
        return Promise.resolve(response);
    }

    return response.blob().then(function (blob) {
        var size = blob.size;
        var start = match[1] === '' ? Math.max(0, size - Number(match[2])) : Number(match[1]);
        var end = match[1] === '' || match[2] === '' ? size - 1 : Math.min(Number(match[2]), size - 1);

        if (start >= size || start > end) {
            return new Response(null, { status: 416, headers: { 'Content-Range': 'bytes */' + size } });
        }

        var headers = new Headers(response.headers);
        headers.set('Content-Range', 'bytes ' + start + '-' + end + '/' + size);
        headers.set('Content-Length', String(end - start + 1));
        headers.set('Accept-Ranges', 'bytes');

        return new Response(blob.slice(start, end + 1), { status: 206, statusText: 'Partial Content', headers: headers });
    });
}

function rangeNetworkFirst(event, url, key) {
    var request = event.request;

    return fetch(request).then(function (response) {
        if (revoked(response)) {
            event.waitUntil(caches.open(CACHE).then(function (cache) {
                return discard(cache, url, key, response);
            }));
        }

        return expired(response) ? caches.open(CACHE).then(function (cache) {
            return cache.match(key);
        }).then(function (hit) {
            return hit ? partial(hit, request.headers.get('range')) : response;
        }) : response;
    }, function (error) {
        return caches.open(CACHE).then(function (cache) {
            return cache.match(key);
        }).then(function (hit) {
            if (!hit) {
                throw error;
            }

            return partial(hit, request.headers.get('range'));
        });
    });
}

self.addEventListener('fetch', function (event) {
    var request = event.request;

    if (request.method !== 'GET') {
        return;
    }

    var url = new URL(request.url);

    if (!isOurs(url)) {
        return;
    }

    var key = cacheKey(url);

    if (request.headers.has('range')) {
        event.respondWith(rangeNetworkFirst(event, url, key));

        return;
    }

    event.respondWith(isEmbed(url) || isContent(url) ? networkFirst(event, url, key) : cacheFirst(request, key));
});
