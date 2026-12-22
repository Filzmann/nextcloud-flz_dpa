# Roadmap

Pilot für ZM-02 (DPA-Fallsteuerung) aus dem systemweiten Zukunftsplan.
Die bestätigten Fachentscheidungen und die Freigabe der ersten Ausbaustufe vom
04.12.2026 stehen in `docs/architecture.md`. Diese Datei enthält nur noch offene
Arbeit; die Freigabe umfasst keine Änderungen anderer App-Repositories.

## Offene Entscheidungen vor abhängiger Implementierung

- Erledigt 2026-12-20 (Fachentscheidungen Simon): Die Betriebsvereinbarung
  Dienstplanung gilt nur für AD, nicht für andere Kunden; DPA ist eine
  firmeninterne App. Ein Fall ist immer personenbezogen (eine*r Assistent*in);
  die Assistenzgruppe wird pro Fall aus einer Whitelist gewählt, die der DSB
  administriert (Fallback: Nextcloud-Admin ohne benannten DSB). Die zuständige
  Einsatzbegleitung (Gruppe `role_group_eb`, Referenz auf bestehende native
  Gruppe) wird im Fall festgehalten und muss nach Eröffnung, Wiedereröffnung
  und Fortsetzung nach Pause eine Stellungnahme schreiben.
- Tatsächliche native Gruppen-IDs für DPA, BR, GF, DSB und EB
  administrierbar zuordnen. Der getestete Resolver übernimmt keine Rollen aus
  Browserdaten und erteilt ohne gültige Zuordnung keine Fallrolle.
- Änderung der Rechtsgrundlage durch Datenschutzbeauftragte ohne Zugriff auf
  Fallinhalte: Rollenquelle, Wirksamkeit und Änderungsnachweis festlegen und
  den autorisierten kundenlokalen Änderungsweg außerhalb des Produktpakets
  klären. Der auslieferbare Katalog führt app-eigene fachliche Metadaten;
  konkrete kundenlokale Rechtsgrundlage und DPO-/Betriebsratsfreigabe gehören
  außerhalb des Pakets. Keinen neuen DSB-Speicher oder AppConfig-Override
  einführen.
- Verfahren für operative Aufbewahrungsausnahmen und gegebenenfalls laufende
  gemeinsame Wiederöffnungsanfragen an der Löschfrist festlegen. Die Fristen
  selbst sind entschieden: Falldaten und zugehörige Zugriffs-/Änderungsprotokolle
  sechs Monate nach endgültigem Abschluss, Backups maximal ein Jahr,
  abgelaufene Löschungen nach Restore erneut ausführen. Für aktive und pausierte
  Langzeitfälle eine regelmäßige Prüfung der weiteren Erforderlichkeit vorsehen.
- Erledigt 2026-12-20: Die Betriebsvereinbarung Dienstplanung gilt nur für
  AD; für andere Kunden werden keine daraus abgeleiteten Fristen automatisiert.

## Nächste Häppchen (app-lokal, nach den Entscheidungen vom 2026-12-20)

- Erledigt 2026-12-20: Fallgruppen-Whitelist (`case_groups`, DSB administriert
  mit Admin-Fallback ohne benannten DSB, Admin-Endpunkt `POST /api/admin/case-groups`)
  und Auswahl der Assistenzgruppe beim Falleröffnen (`employeeGroup` Pflichtparameter,
  serverseitige Whitelist-Prüfung, im Fall als `employee_group` festgehalten);
  siehe CHANGELOG.
- Erledigt 2026-12-20: EB-Rolle `role_group_eb`; zuständige EB wird beim
  Eröffnen im Fall festgehalten (`ebUid` Pflichtparameter, serverseitige Prüfung
  aktives Konto + Mitgliedschaft in der EB-Gruppe); Stellungnahme-Pflicht
  (`eb_statement_pending`) direkt nach Eröffnung/Wiedereröffnung/Fortsetzung
  nach Pause, ausgeräumt nur durch die festgehaltene EB; siehe CHANGELOG.
- Erledigt 2026-12-20: Merkmal „D" pro Fall (`d_marked`, BR setzt es bei
  Eröffnung und in der Verhandlung) und Absicherung (`security`: Stunden mit
  abgeleiteter Kapazität oder Bruttolohn mit expliziter Kapazitätshöhe);
  siehe CHANGELOG.
- Erledigt 2026-12-20: Öffentlicher V1-Vertrag „dpa-case-capacity"
  (`DpaCapacityProvider` in `lib/PublicApi/V1/`): Kapazitätsdatensätze der
  D-markierten Fälle mit Absicherung (security + capacity_hundredths) für
  `flz_kapazitaet`, dort hervorgehoben; siehe CHANGELOG.

## Cross-App-Verträge (gesondert zu beauftragen, je Repo eigener Auftrag)

- `flz_kapazitaet`: Konsum des DPA-Kapazitätsvertrags (Absicherung aus dem
  Fall, gemeldete Kapazität, Abzug geplanter Stunden/Urlaube, Hervorhebung).
- `flzplaner`, `flzcalendar`, `flz_akut`: Mitloggen jedes Schichtangebots an
  DPA-AS mit Merkmal „D“ (inkl. Zu-/Absagen; Entscheidung Simon 2026-12-21).
  Erledigt in flz_dpa: Vertrag `dpa-d-marked` (D-Mark-Provider) und zentrale
  manuelle Dokumentation durch die EB (`flz_dpa_case_log`, API `/api/cases/{id}/log`).
  Offen: Logging in den drei Quell-Apps (je eigenes Repo, eigener Auftrag).

## Erste Ausbaustufe im Repository flz_dpa

- Erledigt 2026-12-20: Persistenter Anwendungsservice (`DpaCaseStoreService`)
  mit atomaren persistenten Versionsvergleichen (CAS), nativ aufgelösten
  Mitarbeiterreferenzen, app-lokalem Audit und Nextcloud-DI-Verdrahtung
  (siehe CHANGELOG). Ebenfalls erledigt: Integration in die Oberfläche,
  explizite Rücknahme offener Bestätigungen und konfigurierbare zusätzliche
  Status (Systemstatus „abgeschlossen“ bleibt unangetastet).
- Der Repositoryadapter läuft auf dem kanonischen Installationsschema
  (siehe CHANGELOG); Provider, Inventar, Retention und persistenter
  Anwendungsservice müssen vollständig sein, bevor reale Speicherpfade über
  HTTP angeschlossen werden.
- Erledigt 2026-12-20: Autorisierte HTTP-Endpunkte (`CaseApiController`, CSRF durch
  das Framework auf allen Schreibrouten, typisierte Validierung, 400/403/404/409)
  und native administrative Gruppenkonfiguration (`AdminConfigController` +
  Admin-Panel, `role_group_{dpa,br,gf,dpo}` in der AppConfig mit Existenzprüfung)
  über dem persistenten Anwendungsservice; siehe CHANGELOG.
- Erledigt 2026-12-20: Anbindung der Fall-API an die Einstiegsseite — Fallliste
  (`GET /api/cases`, nur BR), Fall-Eröffnung (nur BR) und Detail mit allen
  Mutationen als dünne UI über der API (siehe CHANGELOG). Offen: explizite
  Rücknahme offener Bestätigungen und konfigurierbare zusätzliche Status.
- App-lokales Audit für das Lesen und Ändern von Fällen einschließlich
  Beitragsherkunft und historischer gemeinsamer Abschlüsse ist eingeführt.
  Erledigt 2026-12-20: Löschung von Falldaten und fallbezogenen Protokollen
  sechs Monate nach endgültigem Abschluss via täglichem Retention-Job
  (idempotent, nach Restore erneut wirksam); siehe CHANGELOG.
- Erledigt 2026-12-20: Daten-/Rechteinventar, `processing_id`
  (`dpa_faelle`, `dpa_fall_audit`), `resources/privacy-processing.json`,
  `PersonalDataProvider` (Art. 15, partial mit Drittpersonenschutz),
  `PermissionProvider` (fail-closed bei fehlender Gruppenzuordnung) und
  `ProcessingMetadataProvider` einschließlich Negativtests eingeführt
  (siehe CHANGELOG); die bisherige Nichtanwendbarkeit ist abgelöst. Die
  kundenlokale Rechtsgrundlage bleibt als blockierende
  `PRIVACY-DECISION-REQUIRED` außerhalb des Pakets offen.
- Erledigt 2026-12-22 (lokal): Datenintegrität, API- und UI-Verhalten über
  die schnellen Suiten geprüft (`php tests/run.php`, `node tests/run-js.mjs`,
  JS-Laufzeitnachweis `check-js-runtime-coverage`, Handbuch-Vertrag
  `check-app-manuals` — alle grün). Frische Installation und verbleibende
  Runtime-Nachweise in DDEV bleiben gesondert freigabepflichtig
  (zustandsändernde DDEV-/occ-Befehle). Siehe CHANGELOG.
- Erledigt 2026-12-22: Nutzerdokumentation und Handbuch (`README.md`,
  `docs/manual/HANDBUCH.md`) für den implementierten Umfang aktualisiert;
  keine Fachfunktion wird vor abgeschlossenen Schutz- und
  Datenschutz-Nachweisen als vollständig ausgewiesen (kundenlokale
  Rechtsgrundlage bleibt `PRIVACY-DECISION-REQUIRED` außerhalb des Pakets).
  Siehe CHANGELOG.

## Spätere, gesondert zu beauftragende Integrationen

- Öffentlichen Vertrag mit Akut- und Assistenzplan-App für Schichtangebote,
  Zu- und Absagen und manuelle Angebotserfassung durch zuständige
  Einsatzbegleitungen festlegen und mit Provider-/Consumer-Tests belegen.
- Integration mit der Kapazitäten-App für die dort geführte Verfügbarkeit
  und den Hinweis DPA bestimmen; keine zweite Kapazitätsquelle in flz_dpa.
- Aufnahme in den FLZ-Suite-Bereich von orgsuite (`SuiteTargetCatalog`) ist
  eine gesondert zu beauftragende Cross-App-Änderung.

## Noch offene Pilot-Abnahme

- L10N (ZM-06): manuelle Browserabnahme der Einstiegsseite in beiden Locales (de, en);
  jeder neue sichtbare Text landet vorab markiert in `l10n/en.*`/`l10n/en_GB.*`
  (Rohtext-Gate, siehe `docs/l10n-inventory.md`).

## Marktanalyse 2026-12-06 (Quelle: Parent docs/market-analysis/, siehe roadmap-empfehlungen.md, produkte/flz_dpa.md, review-2026-12-06.md)

### MKT-DPA-01 – Zurückgestellt bis zu den ZM-02-Fachentscheidungen

- Aufgabe: Zurückgestellt; keine Vermarktung, kein Store-Ziel. Erst nach den ZM-02-Fachentscheidungen (siehe bestehende Roadmap) weiterentwickeln.
- Begründung: Piloten (flz_dpa, flz_prognose, flz_berichte) werden bis zu den fachlichen Entscheidungen ZM-02/03/05 zurückgestellt (Parent `docs/market-analysis/roadmap-empfehlungen.md`, `docs/market-analysis/produkte/flz_dpa.md`).
- Status: zurückgestellt
