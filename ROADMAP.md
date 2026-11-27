# Roadmap

Pilot für ZM-02 (DPA-Fallsteuerung) aus dem systemweiten Zukunftsplan.
Fachliche Festlegungen vom 27.11.2026 (siehe Parent `docs/change-report-2026-11-27.md`):

- **DPA = Dienstplanausschuss.** Ein DPA-Fall ist die Meldung einer Mitarbeiterin
  über ihre Kapazitäten (zu wenig Stunden), die abgesichert werden muss.
- **Fachowner:** native Nextcloud-Gruppe „Dienstplanausschuss“ (niemals app-eigene
  UID-Liste in AppConfig; nur die Gruppen-ID wird gespeichert).
- **Geplante Datenklassen (noch nicht umgesetzt):** Fall-Meldung (Mitarbeiter-UID,
  Zeitraum, gemeldete Stunden, Fallstatus, kurze Notiz), app-lokales Audit (wer wann
  welchen Fall sah/änderte). Keine Leistungs- oder Vermittlungsscores, Rankings,
  Blacklists, Diagnosen oder automatische Personalentscheidungen.
- **Rechtsgrundlage:** `PRIVACY-DECISION-REQUIRED` (Mitbestimmung/Dienstplan,
  DSGVO-Rechtsgrundlage ist fachlich zu klären) — wird nicht durch technische Defaults
  ersetzt. Bis dahin verarbeitet der Pilot keine personenbezogenen Daten.
- **Audit:** app-lokal, revisionssicher, sobald die erste fachliche Funktion kommt.
- **Retention:** `PRIVACY-DECISION-REQUIRED` mit Review-Default; technisches DELETE-Gate
  erst nach fachlicher Festlegung.

Noch offen vor fachlicher Umsetzung:

- Produktgrenze, Datenmodell, Rechtevertrag, Datenschutz-Katalog
  (`resources/privacy-processing.json` samt Provider-/Retention-Aufgaben), Runtimegrenze
  und Releaseweg.
- Aufnahme in den FLZ-Suite-Bereich von orgsuite (`SuiteTargetCatalog`) ist eine
  gesondert zu beauftragende Cross-App-Änderung.
- L10N (ZM-06): manuelle Browserabnahme der Einstiegsseite in beiden Locales (de, en);
  jeder neue sichtbare Text landet vorab markiert in `l10n/en.*`/`l10n/en_GB.*`
  (Rohtext-Gate, siehe `docs/l10n-inventory.md`).
