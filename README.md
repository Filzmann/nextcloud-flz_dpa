# DPA-Fallsteuerung

Nextcloud-App `flz_dpa`: Pilot für die Vormerkung ZM-02 im systemweiten Zukunftsplan. Die App stellt aktuell nur eine Einstiegsseite bereit; fachliche Funktionen folgen erst nach den in `ROADMAP.md` aufgeführten Entscheidungen.

## Aktueller Stand (Pilot)

- **Seite**: `GET /` rendert eine Pilot-Seite mit Status-Hinweis (`PageController::index`, `templates/index.php`).
- **Menü**: Die App gehört zur Org-Suite (FLZ), nicht zu BR. Standalone (OrgSuite inaktiv) registriert ein OCP-only `StandaloneNavigationListener` den Eintrag „DPA-Fallsteuerung“ (Order 88); keine statische `<navigations>`-Deklaration in `info.xml`. Navigation erteilt keine Rechte.
- **Datenschutz**: Keine eigenen personenbezogenen Verarbeitungen oder Auskunftsaggregation; `PersonalDataProvider`, `PermissionProvider` und `ProcessingMetadataProvider` sind aktuell begründet nicht anwendbar (siehe `docs/architecture.md`). Es wird kein Verarbeitungskatalog nicht implementierter Fachfunktionen veröffentlicht.
- **Lokalisierung**: Sichtbare Texte laufen über Nextcloud-l10n (deutsche Quelltexte markiert mit `t()`/`IL10N::t()`, Kataloge `l10n/en.*` und `l10n/en_GB.*` für Englisch, JS-Adapter `js/l10n.js`); ohne Katalogeintrag greift der deutsche Quelltext. Siehe [Lokalisierungsinventar](docs/l10n-inventory.md).

## Installation und Betrieb

- App im `custom_apps`-Verzeichnis ablegen und in Nextcloud aktivieren (`occ app:enable flz_dpa`); der Pilot legt keine Datenbankstruktur an.
- Deklarierter Support: Nextcloud 33–35. Lizenz: AGPL (siehe `LICENSE`).

## Tests

- PHP: `php tests/run.php` (Struktur-, L10N-Katalog- und Vertragstests).
- JavaScript: `node tests/run-js.mjs` (Syntax-/Smoke-, Lokalisierungs- und Runtime-Verhaltenstests gegen gemockte DOM-Umgebung).

## Dokumentationsindex

- `ROADMAP.md`: offene Arbeit und Entscheidungen (Vormerkung ZM-02).
- `CHANGELOG.md`: abgeschlossene Änderungen.
- `docs/architecture.md`: fachliche und technische Architektur, Daten- und Integrationsgrenzen.
- `docs/l10n-inventory.md`: Lokalisierungsinventar (Quelltexte und Kataloge).
- `docs/manual-acceptance.md`: manuelle Prüfvorschrift.
- `docs/manual/HANDBUCH.md`: Handbuch für Anwenderinnen/Anwender und Administratorinnen/Administratoren (PDF beim Release).
