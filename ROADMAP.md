# Roadmap

Pilot für ZM-02 (DPA-Fallsteuerung) aus dem systemweiten Zukunftsplan.
Die bestätigten Fachentscheidungen und die Freigabe der ersten Ausbaustufe vom
04.12.2026 stehen in `docs/architecture.md`. Diese Datei enthält nur noch offene
Arbeit; die Freigabe umfasst keine Änderungen anderer App-Repositories.

## Offene Entscheidungen vor abhängiger Implementierung

- Tatsächliche native Gruppen-IDs für DPA, BR, GF und Datenschutzbeauftragte
  administrierbar zuordnen. Der getestete Resolver übernimmt keine Rollen aus
  Browserdaten und erteilt ohne gültige Zuordnung keine Fallrolle. Die Quelle
  der fallbezogen zuständigen Einsatzbegleitung vor deren direktem Schreibzugriff
  festlegen; bis dahin erfasst der BR gesammelte Stellungnahmen manuell.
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
- Aktuelle Geltung und Vollständigkeit der öffentlich verfügbaren
  Betriebsvereinbarung Dienstplanung samt Ergänzungen bestätigen, bevor
  daraus Fristen oder zusätzliche Abläufe automatisiert werden.

## Erste Ausbaustufe im Repository flz_dpa

- Das bereits getestete Domain-/Servicemodell mit seiner validierten internen
  Repräsentation der Version 1 in Datenbank, Nextcloud-DI und Oberfläche
  integrieren. Die In-Memory-Revisionsprüfung durch atomare
  persistente Versionsvergleiche und Nachweise über konkurrierende Requests
  ergänzen; Mitarbeiterreferenzen nativ auflösen. Explizite Rücknahme offener
  Bestätigungen und konfigurierbare zusätzliche Status ergänzen, ohne den
  Systemstatus „abgeschlossen“ oder gemeinsame Entscheidungen zu umgehen.
- Den vorbereiteten Repositoryadapter mit seinem SQLite-Nachweis gegen die
  tatsächliche Nextcloud-DB-/QueryBuilder-Implementierung, ein kanonisches
  Installationsschema und unterstützte Datenbanktypen prüfen. Die separate
  SQLite-Testfixture ist keine ausgeführte App-Migration. Provider, Inventar,
  Retention und persistenter Anwendungsservice müssen vollständig sein, bevor
  reale Speicherpfade angeschlossen werden.
- Autorisierte HTTP-Endpunkte mit Validierung und CSRF-Schutz sowie native
  administrative Gruppenkonfiguration implementieren. Bestehende fachliche
  Tests für Runtime, tatsächliche Benutzer-/Gruppenauflösung und verweigerte
  Requests ohne Datenänderung erweitern.
- App-lokales Audit für das Lesen und Ändern von Fällen einschließlich
  Beitragsherkunft und historischer gemeinsamer Abschlüsse einführen.
  Löschung von Falldaten und fallbezogenen Protokollen nach sechs Monaten
  sowie die erneute Anwendung nach Restore testgetrieben integrieren.
- Bei der ersten tatsächlichen Verarbeitung Daten-/Rechteinventar,
  `processing_id`, `resources/privacy-processing.json`, anwendbare
  `PersonalDataProvider`, `PermissionProvider` und
  `ProcessingMetadataProvider` einschließlich Drittpersonenschutz,
  Retention- und Provider-/Consumer-Tests mitführen. Die aktuelle
  Nichtanwendbarkeit des statischen Pilots entsprechend ablösen.
- Frische Installation, Datenintegrität, API- und UI-Verhalten sowie die
  verbleibenden Runtime-Nachweise prüfen. Zustandsändernde DDEV-/occ-Befehle
  bleiben gesondert freigabepflichtig.
- Nutzerdokumentation, Handbuch und Releaseweg für den implementierten
  Umfang aktualisieren; keine Fachfunktion vor abgeschlossenen Schutz- und
  Datenschutz-Nachweisen als vollständig ausweisen.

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
