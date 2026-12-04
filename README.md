# DPA-Fallsteuerung

Nextcloud-App `flz_dpa`: Pilot für die Vormerkung ZM-02 im systemweiten Zukunftsplan. Die App stellt aktuell nur eine Einstiegsseite bereit; fachliche Funktionen folgen erst nach den in `ROADMAP.md` aufgeführten Entscheidungen.

## Aktueller Stand (Pilot)

- **Seite**: `GET /` rendert eine Pilot-Seite mit Status-Hinweis (`PageController::index`, `templates/index.php`).
- **Entwicklungsgrundlage**: Domainmodell und Session-gebundener Service sind mit synthetischen Fällen getestet: BR-Fallanlage, Monatswerte, geschützte Beiträge/Feldfreigaben, Dokumentationsschalter, Pause/Fortsetzung und gemeinsam bestätigter Abschluss/Wiederöffnung. Native Gruppen bestimmen die Fachrolle; interne Argumentation bleibt geschützt. Es fehlen noch Oberfläche, Runtime-Verdrahtung, Persistenz, Audit, Datenschutzprovider und Löschprozess. Die bestätigten Fachentscheidungen und Grenzen stehen in `docs/architecture.md`.
- **Menü**: Die App gehört zur Org-Suite (FLZ), nicht zu BR. Der `StandaloneNavigationListener` konsumiert das zentrale Modul `SuiteNavigation` aus dem app-lokalen Vendor-Bundle `flz_shared` 0.5.0 (`vendor/flz-shared`, Suite `flz`, Order 88) und registriert den Eintrag „DPA-Fallsteuerung“ (Route `flz_dpa.page.index`), wenn OrgSuite nicht aktiv ist, das Suite-Menü deaktiviert ist (`menu_enabled === false`) oder die eigene App-ID in `menu_apps.flz` fehlt; keine statische `<navigations>`-Deklaration in `info.xml`. Navigation erteilt keine Rechte.
- **Datenschutz**: Keine eigenen personenbezogenen Verarbeitungen oder Auskunftsaggregation; `PersonalDataProvider`, `PermissionProvider` und `ProcessingMetadataProvider` sind aktuell begründet nicht anwendbar (siehe `docs/architecture.md`). Es wird kein Verarbeitungskatalog nicht implementierter Fachfunktionen veröffentlicht.
- **Lokalisierung**: Sichtbare Texte laufen über Nextcloud-l10n (deutsche Quelltexte markiert mit `t()`/`IL10N::t()`, Kataloge `l10n/en.*` und `l10n/en_GB.*` für Englisch, JS-Adapter `js/shared/l10n.js` aus dem flz_shared-Browser-Bundle mit dem bewahrten App-Global `window.FlzDpa.l10n`); ohne Katalogeintrag greift der deutsche Quelltext. Siehe [Lokalisierungsinventar](docs/l10n-inventory.md).

## Installation und Betrieb

- App im `custom_apps`-Verzeichnis ablegen und in Nextcloud aktivieren (`occ app:enable flz_dpa`); der Pilot legt keine Datenbankstruktur an.
- Deklarierter Support: Nextcloud 33–35. Lizenz: AGPL (siehe `LICENSE`).

## Tests

- PHP: `php tests/run.php` (Domain-/Service-Laufzeittests, native Session-/Gruppen- und Zeitzonenadapter mit Test-Stubs, Struktur-, L10N-Katalog- und Vertragstests).
- Optionaler Datenbanknachweis: `php tests/Integration/CaseRepositorySqliteSmoke.php` (echte SQLite-Transaktionen, CAS über zwei Verbindungen, Audit-Rollback und Bindings über einen kleinen Test-Port; benötigt lokal PHP-FFI und `libsqlite3.so.0`). Fehlende Voraussetzungen ergeben Exit 2 und „nicht vollständig verifiziert“. FFI ist keine Produktabhängigkeit; Nextcloud-DI, tatsächlicher nativer QueryBuilder und Installationsmigration sind damit noch nicht nachgewiesen.
- JavaScript: `node tests/run-js.mjs` (Syntax-/Smoke-, Lokalisierungs- und Runtime-Verhaltenstests gegen gemockte DOM-Umgebung).

## Dokumentationsindex

- `ROADMAP.md`: offene Arbeit und Entscheidungen (Vormerkung ZM-02).
- `CHANGELOG.md`: abgeschlossene Änderungen.
- `docs/architecture.md`: fachliche und technische Architektur, Daten- und Integrationsgrenzen.
- `docs/l10n-inventory.md`: Lokalisierungsinventar (Quelltexte und Kataloge).
- `docs/manual-acceptance.md`: manuelle Prüfvorschrift.
- `docs/manual/HANDBUCH.md`: Handbuch für Anwenderinnen/Anwender und Administratorinnen/Administratoren (PDF beim Release).
