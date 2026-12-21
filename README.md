# contao-h5p

H5P-Inhalte in **Contao 5.7 LTS und 6.x** abspielen, ohne externe Server und mit Offline-Unterstützung (Stufe 2).
Phase 1: fertige `.h5p`-Pakete hochladen, prüfen und über ein Inhaltselement ausgeben. Die Erstellung von
Inhalten in Contao (H5P-Editor) folgt in Phase 2.

Lizenz: GPL-3.0-or-later (wegen `h5p/h5p-core`).

## Installation

```bash
composer require kikmedia/contao-h5p
vendor/bin/contao-console contao:migrate   # legt tl_h5p_* an und ergänzt tl_content
```

## H5P-Subdomain (Pflicht)

H5P-Inhalte werden **nur** über eine eigene Subdomain geladen und ausgeführt, immer über https.
Ohne Subdomain zeigt das Inhaltselement im Frontend nichts an (im Backend steht ein Hinweis).

1. DNS-Eintrag für die Subdomain, z. B. `h5p.example.org`, auf denselben Server.
2. Virtual Host mit TLS-Zertifikat. **Pflicht:** Der Webserver leitet auf dieser Subdomain **nur** `/_h5p/`
   an Contao weiter und beantwortet alles andere mit 404 (Beispiele unten). Das Bundle sperrt in PHP alles
   außer `/_h5p/` (keine Contao-Seiten, kein Backend, kein Login), erreicht aber keine statischen Dateien:
   Ohne diese Regel lägen z. B. `/files/…` unter dem Origin des Players und wären für `script-src 'self'` erlaubt.
3. Subdomain in `TRUSTED_HOSTS` aufnehmen, falls gesetzt. Hinter einem Reverse Proxy `TRUSTED_PROXIES`
   setzen, sonst erkennt Symfony https nicht und leitet endlos um.
4. **System → Einstellungen → H5P → H5P-Subdomain** eintragen (nur Hostname, ohne `https://`).
   Erlaubt sind nur Subdomains (mindestens drei Teile) und nicht die Domain der Seite oder des Backends.
   Die Subdomain muss unter der eigenen Domain liegen (`h5p.example.org`, nicht `h5p.co.uk`): Eingebettet werden
   darf der Player auf `https://example.org` und allen `https://*.example.org`.

Nginx (Subdomain-Server):

```nginx
location ^~ /_h5p/ { try_files $uri /index.php$is_args$args; }
location = /index.php { include fastcgi_params; fastcgi_param SCRIPT_FILENAME $document_root/index.php; fastcgi_pass php; internal; }
location / { return 404; }
```

Apache (`<VirtualHost>` der Subdomain):

```apache
RewriteEngine On
RewriteCond %{REQUEST_URI} !^/_h5p/
RewriteRule ^ - [R=404,L]
```

Was das Bundle auf der Subdomain erzwingt:

- **https:** Player-Routen nur mit `https` (http wird mit 400 abgelehnt), HSTS (`max-age=31536000`, nur auf der Subdomain),
  Cookies mit `Secure`, Resizer und Service Worker akzeptieren nur https-Origins.
- **CSP der Player-Seite:** `default-src 'none'; script-src 'self'; script-src-attr 'none'; style-src 'self' 'unsafe-inline';
  img-src 'self' data: blob:; media-src 'self' blob:; font-src 'self' data:; connect-src 'self'; worker-src 'self';
  manifest-src 'none'; frame-src 'none'; child-src 'none'; object-src 'none'; base-uri 'none'; form-action 'none';
  frame-ancestors https://<übergeordnete Domain> https://*.<übergeordnete Domain> <https-Startpunkte>; upgrade-insecure-requests`.
  Dazu `Permissions-Policy` (nur Vollbild und Autoplay), `Cross-Origin-Opener-Policy: same-origin`,
  `Referrer-Policy: no-referrer`, `X-Content-Type-Options: nosniff`, `X-Robots-Tag: noindex`.
- **CSP für Dateien:** `default-src 'none'; style-src 'unsafe-inline'; sandbox` und `Cross-Origin-Resource-Policy: same-origin`.
- **Hauptseite:** Ist in Contao die CSP des Startpunkts aktiv, ergänzt das Inhaltselement `frame-src https://<Subdomain>`.

## Konfiguration (`config/config.yaml`, optional)

```yaml
contao_h5p:
    # Fortschritt im Browser: session (Standard), local oder none
    user_data_storage: session
    # Weitere Werte mit Standard:
    # storage_dir: '%kernel.project_dir%/var/h5p'
    # max_package_size: 104857600     # 100 MB
    # max_unpacked_size: 524288000    # 500 MB, gezählt wird auch beim Entpacken
    # max_files: 5000
    # embed_url_ttl: 14400            # Gültigkeit signierter Player-URLs, 600 bis 604800; geschützte Elemente höchstens 3600
```

## Bedienung

- **Inhalte → H5P-Inhalte → Paket hochladen**: `.h5p`-Datei wählen. Redakteure können nur Inhalte hochladen,
  deren Bibliotheken schon installiert sind.
- **System → H5P-Bibliotheken** (nur Admins): Beim Upload „Neue oder aktualisierte Bibliotheken installieren“
  ankreuzen, um Bibliotheken einzuspielen. Bibliotheken enthalten JavaScript; nur Pakete aus vertrauenswürdiger
  Quelle verwenden.
- Inhalt veröffentlichen, dann im Artikel das Inhaltselement **H5P-Inhalt** anlegen und den Inhalt wählen.
  Redakteure brauchen dafür das Feldrecht `tl_content.h5pContent`.

Empfohlene Inhaltstypen für den Start: Wahr/Falsch, Multiple Choice, Lückentext, Wörter ziehen,
Wörter markieren, Dialogkarten, Akkordeon, Quiz (Fragenset).

## Architektur und Sicherheit

| Baustein | Umsetzung |
| --- | --- |
| Speicher | `var/h5p/` (nicht öffentlich), Auslieferung über `AssetController` mit `Path::isBasePath()` |
| Upload | eigene Backend-Route, Request-Token, Voter, Endung + `finfo`, Größenlimit |
| Paketprüfung | eigene Vorprüfung (Zip-Slip, Symlinks, ZIP-Bomben) vor dem H5P-Validator, SVG-Bereinigung |
| Bibliotheken | nur Admins (`ROLE_ADMIN`), Voter verweigert allen anderen |
| Player | nur auf der H5P-Subdomain über https, iframe mit Sandbox, befristete signierte URL, eigene CSP ohne Fremd-Hosts |
| Geschützte Elemente | Schutz von Element, Artikel und Seite (vererbt) zählt; Status steckt in der Signatur; Medien nur mit HMAC-Cookie, `no-store`, nicht offline (außer ein Bundle erlaubt es, siehe unten) |
| Titel aus Paketen | wie Contao-Eingaben kodiert gespeichert (HTML, Insert-Tags) |
| Inhaltsparameter | eigener, strengerer Validator (boolean, Gruppen, Quell-URLs nur http(s)) |
| Daten an JavaScript | JSON im `data`-Attribut mit `JSON_HEX_*`, `{{` maskiert |
| Höhenanpassung | eigener Resizer, prüft `event.source` und Origin |
| Netzwerk | `fetchExternalData()` liefert immer `null`: kein Hub, keine Telemetrie |

Routen: `/contao/h5p/upload` (Backend, Hauptdomain), auf der Subdomain `/_h5p/embed/{element}`,
`/_h5p/manifest/{element}`, `/_h5p/files/…`, `/_h5p/core/…`, `/_h5p/script/…`, `/_h5p/clear`, `/_h5p/sw.js`.

## Meldung „offline bereit“ an die Seite

Der Player meldet der Seite, die ihn einbettet, den Stand des Offline-Speichers:

```js
window.addEventListener('message', (event) => {
    if (event.origin === iframe.dataset.h5pOrigin && event.source === iframe.contentWindow
        && event.data?.type === 'contao-h5p-offline') {
        // event.data: { state, done, total, failed }
    }
});
```

`state` ist `progress`, `ready` (alle Dateien gespeichert), `failed` (`failed` Dateien fehlen) oder `unavailable`
(geschützter Inhalt ohne Erlaubnis oder Browser ohne Service Worker). Die Meldung enthält nur Zähler, keine Inhalte oder Antworten.

## Geschützte Inhalte offline erlauben

Standard ist „nein“. Ein eigenes Bundle kann es erlauben, zum Beispiel für eine Mitgliedergruppe mit vereinseigenen Geräten:

```php
#[AsEventListener]
public function __invoke(OfflineStorageEvent $event): void
{
    if ($this->security->isGranted(ContaoCorePermissions::MEMBER_IN_GROUPS, [$deviceGroupId])) {
        $event->allow();
    }
}
```

- Das Ereignis läuft auf der Contao-Seite, dort ist die Anmeldung bekannt. Die Erlaubnis steckt danach in der Signatur
  der Player-Adresse und im Zugriffs-Cookie; beide gelten höchstens eine Stunde und lassen sich im Browser nicht ändern.
- **Wer das Gerät hat, kann gespeicherte Inhalte ohne Anmeldung lesen.** Nur für Geräte erlauben, denen ihr vertraut.
- Entfällt die Erlaubnis, löscht der Player die Kopie, sobald die Übung wieder mit Netz geöffnet wird. Um alles auf einmal
  zu löschen, etwa nach dem Abmelden, die Adresse aus `EmbedUrlSigner::clearUrl()` in einem iframe laden (die CSP der Seite muss die H5P-Subdomain unter `frame-src` erlauben). Die Seite meldet
  per `postMessage` `{ type: 'contao-h5p-cleared', ok: true }`. Ohne Netz geht das nicht.

## Zusätzliche Stylesheets im Player

Andere Bundles können eigene Stylesheets in den Player bringen, z. B. größere Antwortfelder. Sie laden nach den
Stylesheets der Bibliotheken, kommen unter `/_h5p/style/{name}.css` von der H5P-Subdomain und werden offline gespeichert.

```php
#[AsEventListener]
public function __invoke(PlayerStylesheetsEvent $event): void
{
    $event->add('mein-bundle', \dirname(__DIR__, 2).'/public/player.css');
}
```

Name: kleine Buchstaben, Ziffern, Bindestriche (höchstens 40 Zeichen). Datei: lesbare `.css`-Datei, kein Symlink.

## Hinweis bei Störung und Warn-Mails

Meldet sich ein Player nach dem Laden nicht (Fehlerseite, kein Netz, Zertifikat), zeigt `h5p-resizer.js` statt
des leeren Rahmens „Die Übung ist gerade nicht erreichbar …“ mit „Erneut versuchen“. Dazu löst es am iframe das
DOM-Ereignis `contao-h5p:unavailable` aus (`detail: { origin, online }`).

Mit Adressen unter System → Einstellungen → „Warnungen an“ (eine je Zeile, höchstens 20) verschickt das Bundle Warn-Mails:

- stündlich prüft ein Contao-Cronjob, ob `https://<H5P-Subdomain>/_h5p/sw.js` antwortet;
- Geräte, die einen Player nicht laden konnten, melden das per POST an `/_contao-h5p/meldung` (mit Request-Token).

Höchstens eine Mail pro Stunde. Sie enthält Grund, Seite und Uhrzeit, keine Daten der Besucher. Versand über den
Contao-Mailer; unter „Absender für Warnungen“ lässt sich ein Mailer-Transport mit eigenem Absender wählen
(`framework.mailer.transports` und `contao.mailer.transports`), sonst gilt der Standardversand mit der
Adresse des Systemadministrators.

## Ergebnisse an die Seite melden

`h5p-results.js` meldet der einbettenden Seite das Ergebnis der Hauptübung (keine Teilfragen):

```js
{ type: 'contao-h5p-result', verb: 'completed' | 'answered', score, max, completed, success, seconds }
```

Keine Antworten, keine Namen, keine Kennungen. Ziel ist der Origin der Seite, wo der Browser ihn nennt
(`location.ancestorOrigins`), sonst `'*'`; wer einbetten darf, regelt die CSP (`frame-ancestors`). Beim Empfang
`event.origin` gegen `data-h5p-origin` und `event.source` gegen das iframe prüfen.

## Datenschutz: Was im Browser gespeichert wird

Alles liegt nur unter der H5P-Subdomain im Browser der Besucher. Antworten und Fortschritt verlassen den Browser
nicht, an Dritte geht nichts. Das Zugriffs-Cookie geht nur beim Abruf der Mediendateien an den eigenen Server.

| Was | Wo | Wie lange |
| --- | --- | --- |
| Antworten und Fortschritt (Freitext kann personenbezogen sein) | `sessionStorage`; mit `user_data_storage: local` im `localStorage`, mit `none` gar nicht | bis der Tab geschlossen wird; bei `local` bis zum Löschen |
| Zugriffs-Cookie `h5p_access_<Inhalt>`: Ablaufzeit, Schutzstatus, Prüfsumme, keine Kennung der Person | Cookie (`HttpOnly`, `Secure`) | `embed_url_ttl` (4 h), bei geschützten Inhalten höchstens 1 h |
| Player, Bibliotheken und Medien für die Offline-Nutzung | Service Worker und Cache | bis der Inhalt gesperrt oder der Browser-Speicher gelöscht wird |

Bei geschützten Inhalten entfallen der Fortschritt und, ohne ausdrückliche Erlaubnis, auch der Offline-Speicher. Die dauerhafte Zufallskennung
`H5PUserUUID`, die `h5p-core` sonst im `localStorage` ablegt, unterbindet das Bundle und löscht vorhandene;
xAPI-Ereignisse tragen nur eine Kennung je Seitenaufruf.

## Bekannte Grenzen

- Geschützte Inhalte (Element, Artikel oder Seite geschützt) sind ohne ausdrückliche Erlaubnis nicht offline verfügbar.
  Elemente außerhalb von Artikeln (z. B. in Nachrichten) gelten immer als geschützt.
- Steckt ein Inhalt auch in einem geschützten Element, werden seine Mediendateien überall mit `no-store`
  ausgeliefert und sind dann auch im öffentlichen Element nicht offline verfügbar.
- Wird ein Inhalt nachträglich geschützt, lehnt der Server alte URLs und Cookies sofort ab. Kopien im
  Offline-Speicher eines Browsers löscht der Service Worker, sobald dieser Browser den Player oder eine
  Mediendatei wieder online anfordert; aus der Ferne löschen lassen sie sich nicht.
- Dateinamen in Paketen: nur `A–Z a–z 0–9 . _ - /`. Pakete mit anderen Zeichen werden abgelehnt.
- Ein per Undo wiederhergestellter Inhalt bleibt unveröffentlicht und muss neu hochgeladen werden.
- Offline gilt für den Player. Damit auch die Contao-Seite selbst offline öffnet, braucht die Seite einen
  eigenen Service Worker (eigener Baustein).
- Bilder, Ton und Video brauchen das Zugriffs-Cookie. Browser nehmen es im iframe nur an, wenn Contao-Seite und
  H5P-Subdomain dieselbe Hauptdomain haben (`www.example.org` und `h5p.example.org`). Läuft in derselben
  Installation ein weiterer Startpunkt unter einer anderen Hauptdomain, fehlen dort die Medien, in jedem Browser.
- Der Copyright-Knopf erscheint nur zusammen mit „Rahmen anzeigen“ (Vorgabe von `h5p-core`). Der Rahmen ist
  anfangs aus; bei Inhalten mit Lizenzpflicht bitte einschalten.
- Einzelne Inhaltstypen (z. B. Wörter markieren, Quiz) erzeugen in Chrome die Konsolenmeldung „violates …
  base-uri 'none'“. jQuery versucht dort beim Einlesen von HTML eine Basisadresse zu setzen. Ohne Folgen für die
  Bedienung; die Regel bleibt deshalb streng.
- Lokal unter `*.localhost` zeigt Safari im iframe keine Medien, weil es dort jeden Host als eigene Website
  behandelt. Zum Testen den Player direkt öffnen.
- Safari gibt Frames fremder Origins nur einen Bruchteil der Speicherquote; große Videos offline sind begrenzt.
- Meldungen aus `h5p-core` beim Upload sind englisch.

## Entwicklung

```bash
composer install
vendor/bin/phpunit
node --test tests/js/*.test.js   # Service Worker, ohne weitere Pakete
```
