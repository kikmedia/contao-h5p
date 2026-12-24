# Mitarbeit

## Commit-Nachrichten und PR-Titel

Versionen und CHANGELOG entstehen mit release-please aus [Conventional Commits](https://www.conventionalcommits.org/de/v1.0.0/). Pull Requests werden per „Squash and merge“ übernommen; der PR-Titel wird dabei zur Commit-Nachricht und muss so beginnen:

- `feat: …` neue Funktion (erhöht die Minor-Version)
- `fix: …` Fehlerbehebung (erhöht die Patch-Version)
- `feat!: …` oder `BREAKING CHANGE:` im Text für inkompatible Änderungen
- `perf`, `refactor`, `docs`, `test`, `build`, `ci`, `chore`, `revert` für alles andere (ohne neue Version)

Der Text nach dem Doppelpunkt darf deutsch sein, z. B. `fix: Weiter-Knopf im Fragen-Set nicht verzerren`.

## Prüfungen

Jeder Pull Request durchläuft PHPUnit, PHPStan (falls eingerichtet), JavaScript-Tests, `composer audit` und Semgrep mit Contao 5.7 und 6.0.
