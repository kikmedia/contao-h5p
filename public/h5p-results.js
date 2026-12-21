/*
 * Meldet der einbettenden Seite das Ergebnis einer Übung: Punkte, Höchstpunktzahl, erledigt, Dauer.
 * Nur die Hauptübung zählt (keine Teilfragen); keine Antworten, keine Namen, keine Kennungen.
 */
(function () {
    'use strict';

    if (window.parent === window || typeof window.H5P !== 'object' || window.H5P === null || !window.H5P.externalDispatcher) {
        return;
    }

    function number(value) {
        return typeof value === 'number' && isFinite(value) && value >= 0 && value < 100000 ? value : null;
    }

    // xAPI-Dauer wie „PT1M6.5S“ in Sekunden
    function seconds(value) {
        var match = typeof value === 'string' ? /^PT(?:(\d+)H)?(?:(\d+)M)?(?:(\d+(?:\.\d+)?)S)?$/.exec(value) : null;

        if (!match) {
            return null;
        }

        return Math.round((+(match[1] || 0)) * 3600 + (+(match[2] || 0)) * 60 + (+(match[3] || 0)));
    }

    function target() {
        // Ziel-Origin, wo der Browser ihn verrät; sonst regelt die CSP (frame-ancestors), wer einbetten darf.
        var origins = window.location.ancestorOrigins;

        return origins && origins.length > 0 && /^https:\/\//.test(origins[0]) ? origins[0] : '*';
    }

    window.H5P.externalDispatcher.on('xAPI', function (event) {
        var statement = event && event.data && event.data.statement;

        if (!statement || !statement.verb || typeof statement.verb.id !== 'string') {
            return;
        }

        var verb = statement.verb.id.replace(/^.*\//, '');
        var context = statement.context || {};
        var object = statement.object || {};
        var extensions = (object.definition && object.definition.extensions) || {};

        if ((verb !== 'completed' && verb !== 'answered')
            || (context.contextActivities && context.contextActivities.parent)
            || extensions['http://h5p.org/x-api/h5p-subContentId']) {
            return;
        }

        var result = statement.result || {};
        var score = result.score || {};
        var raw = number(score.raw);
        var max = number(score.max);

        if (raw === null || max === null || raw > max) {
            return;
        }

        window.parent.postMessage({
            type: 'contao-h5p-result',
            verb: verb,
            score: raw,
            max: max,
            completed: verb === 'completed' || result.completion === true,
            success: result.success === true,
            seconds: seconds(result.duration)
        }, target());
    });
})();
