# DPA-Fallsteuerung

Nextcloud-App `flz_dpa`: Pilot für die Vormerkung ZM-02 im systemweiten Zukunftsplan. Die App stellt die DPA-Fallsteuerung bereit: Fallliste, Falleröffnung und Fallbearbeitung für den Betriebsrat (BR) über eine HTTP-Fall-API auf einem persistenten Anwendungsservice. Offene Entscheidungen und Cross-App-Verträge stehen in `ROADMAP.md`.

## Aktueller Stand

- **Seite**: `GET /` rendert die Einstiegsseite mit Fallliste (nur BR), Aufnahme-Overlay („Fall eröffnen“) und Fall-Detail als Overlay (`PageController::index`, `templates/partials/frontend/`).
- **Fall-API**: `CaseApiController` über dem persistenten Anwendungsservice (`DpaCaseStoreService`, atomarer Versionsvergleich/CAS auf dem kanonischen Schema `flz_dpa_cases`/`flz_dpa_audit`): Falleröffnung mit Aufnahmefeldern (betroffene Assistenzkraft und EB als Combobox-Suche über `GET /api/users/search`, AS-Teams als Tag-Feld, Weiterführung eines alten Falls), Monatswerte (BR/GF), Beiträge, Dokumentationsschalter, Feldfreigaben, D-Merkmal mit Zeitstempel, Absicherung, Pause/Fortsetzung, Zusatzstatus, gemeinsame Bestätigung von Abschluss/Wiederöffnung mit expliziter Rücknahme. Schreibrouten sind CSRF-geschützt, Lesezugriffe serverseitig auf die jeweilige Partei begrenzt (400/403/404/409); app-lokales Audit für Lesen und Ändern (`DpaCaseLogService`, `GET/POST /api/cases/{id}/log`). Die bestätigten Fachentscheidungen und Grenzen stehen in `docs/architecture.md`.
- **Admin**: Native Gruppenkonfiguration der Rollen `role_group_{dpa,br,gf,dpo,eb}` (Admin; ohne gültige Zuordnung erteilt der Resolver keine Fallrolle — deny by default), Fallgruppen-Whitelist `case_groups` (DSB administriert, Fallback Nextcloud-Admin ohne benannten DSB) und konfigurierbare Zusatzstatus über `AdminConfigController` plus Admin-Panel; Demo-Pack über `occ flz_dpa:demo:seed` / `occ flz_dpa:demo:cleanup` (nur synthetische Daten).
- **Löschung**: Täglicher Retention-Job (`DpaRetentionJob`) löscht Falldaten und fallbezogene Audit-Einträge sechs Monate nach endgültigem Abschluss (idempotent, nach Restore erneut wirksam).
- **Datenschutz**: Verarbeitungen `dpa_faelle`, `dpa_fall_audit`, `dpa_fall_dokumentation` im Katalog `resources/privacy-processing.json`; `PersonalDataProvider` (Art. 15, partial mit Drittpersonenschutz), `PermissionProvider` (fail-closed) und `ProcessingMetadataProvider` sind eingeführt. Die konkrete kundenlokale Rechtsgrundlage bleibt als `PRIVACY-DECISION-REQUIRED` außerhalb des Pakets offen (siehe `docs/architecture.md`).
- **Öffentliche V1-Verträge**: `dpa-case-capacity` (`DpaCapacityProvider` für `flz_kapazitaet`) und `dpa-d-marked` (`DpaDMarkProvider` für `flzplaner`, `flzcalendar`, `flz_akut`).
- **Menü**: Die App gehört zur Org-Suite (FLZ), nicht zu BR. Der `StandaloneNavigationListener` konsumiert das zentrale Modul `SuiteNavigation` aus dem app-lokalen Vendor-Bundle `flz_shared` 0.5.0 (`vendor/flz-shared`, Suite `flz`, Order 88) und registriert den Eintrag „DPA-Fallsteuerung“ (Route `flz_dpa.page.index`), wenn OrgSuite nicht aktiv ist, das Suite-Menü deaktiviert ist (`menu_enabled === false`) oder die eigene App-ID in `menu_apps.flz` fehlt; keine statische `<navigations>`-Deklaration in `info.xml`. Navigation erteilt keine Rechte.
- **Lokalisierung**: Sichtbare Texte laufen über Nextcloud-l10n (deutsche Quelltexte markiert mit `t()`/`IL10N::t()`, Kataloge `l10n/en.*` und `l10n/en_GB.*` für Englisch, JS-Adapter `js/shared/l10n.js` aus dem flz_shared-Browser-Bundle mit dem bewahrten App-Global `window.FlzDpa.l10n`); ohne Katalogeintrag greift der deutsche Quelltext. Siehe [Lokalisierungsinventar](docs/l10n-inventory.md).

## Installation und Betrieb

- App im `custom_apps`-Verzeichnis ablegen und in Nextcloud aktivieren (`occ app:enable flz_dpa`); dabei wird das kanonische Installationsschema (`flz_dpa_cases`, `flz_dpa_audit`) angelegt.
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
