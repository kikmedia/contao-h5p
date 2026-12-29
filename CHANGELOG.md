# Changelog

## [0.1.1](https://github.com/kikmedia/contao-h5p/compare/v0.1.0...v0.1.1) (2026-12-29)


### Behoben

* Titel im Backend unter Contao 6 nur einmal kodieren ([#9](https://github.com/kikmedia/contao-h5p/issues/9)) ([be08d3d](https://github.com/kikmedia/contao-h5p/commit/be08d3daaa44090bd80dfc8ae51bf57a3e19ab2f))

## 0.1.0 (2026-12-24)


### Behoben

* Player-Einbettung meldet Bereitschaft und lädt bei abgelaufener Signatur die Seite neu ([#5](https://github.com/kikmedia/contao-h5p/issues/5)) ([ac24d00](https://github.com/kikmedia/contao-h5p/commit/ac24d007f7de169fc64f9eeb1d853e4a0392cf45))


### Sonstiges

* erste Version 0.1.0 ([#7](https://github.com/kikmedia/contao-h5p/issues/7)) ([c36b8a5](https://github.com/kikmedia/contao-h5p/commit/c36b8a5abc9d302a5c58b30cf9e0ea7c30030155))

## Changelog

## Unveröffentlicht

Erste Fassung für Contao 5.7 LTS und 6.x:

- Upload von `.h5p`-Paketen mit eigener Vorprüfung (Pfade, Symlinks, Größe), SVG-Bereinigung und strengerem Inhaltsvalidator
- Bibliotheksverwaltung nur für Admins
- Inhaltselement „H5P-Inhalt“
- Player ausschließlich auf einer eigenen Subdomain (System → Einstellungen), nur über https, mit eigener CSP
- Zugriffsschutz über Element, Artikel und Seite, befristete signierte URLs
- Offline-Betrieb per Service Worker, Fortschritt in sessionStorage oder localStorage
- Player-Antworten mit `no-transform`, damit Beschleuniger wie PageSpeed keine Dateien umbenennen
- Player meldet der einbettenden Seite per `postMessage`, ob er offline bereit ist (`contao-h5p-offline`)
- Ereignis `OfflineStorageEvent`: Andere Bundles können erlauben, dass geschützte Inhalte offline verfügbar sind (Standard: nein)
- Ereignis `PlayerStylesheetsEvent`: Andere Bundles können eigene Stylesheets in den Player bringen, auch offline
- Hinweis „Die Übung ist gerade nicht erreichbar“ mit „Erneut versuchen“ statt eines leeren Rahmens
- Warn-Mails an eine oder mehrere Adressen aus den Einstellungen (eine je Zeile) (stündliche Prüfung und Meldungen der Geräte), höchstens eine pro Stunde, Absender wählbar
- Player meldet der Seite Punkte, „erledigt“ und Dauer der Hauptübung (`contao-h5p-result`)
- Behoben: Abgelaufene Adressen oder Cookies löschen die Offline-Kopie nicht mehr (z. B. bei schwachem Netz)
- Signierte Seite zum Löschen aller gespeicherten Inhalte im Browser (`EmbedUrlSigner::clearUrl()`)
- Konsolenbefehl `contao-h5p:import` zum Einspielen mehrerer Pakete
- Andockstellen für einen Backend-Editor: Rechteprüfung `H5pEditorVoter` (das Feld an Benutzern und Gruppen bringt erst ein Editor-Bundle mit), `EditorStorageInterface` mit Dateiablage für Editor-Uploads (`saveFile`, `cloneContentFile`, `moveContentDirectory`), Ereignisse `ContentSavedEvent` und `EditorAssetsEvent`
- Offline-Kopien merken, wenn ein Inhalt geändert wurde (`offlineVersion`, Manifest liefert `contentVersion`), und laden ihn neu
- Behoben: `getUpgradeScript()` akzeptiert den Aufruf aus h5p-editor mit einem Bibliotheks-Array
- Eigener Bereich „H5P“ in der Backend-Navigation (nach „Inhalte“) mit H5P-Inhalten und H5P-Bibliotheken; Modulnamen und vergebene Rechte bleiben gleich
- Stündlicher Cronjob löscht Editor-Uploads, die nie gespeichert wurden, nach 24 Stunden (nur im Ordner `editor/`, ohne symbolischen Links zu folgen)
- Getestet mit Contao 5.7.19 und 6.0.9 in Chrome, Firefox und Safari (WebKit)
