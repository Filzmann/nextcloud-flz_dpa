# Architektur – DPA-Fallsteuerung (flz_dpa)

## Stand

Pilot für die Vormerkung ZM-02 im systemweiten Zukunftsplan. Die App besitzt keine fachliche Logik, keine Datenbank und keine Schreibendpunkte; die einzige Route ist die lesende Einstiegsseite `GET /`.

## Fachvertrag des Pilots (festgelegt 27.11.2026)

- **DPA = Dienstplanausschuss.** Ein DPA-Fall ist die Meldung einer Mitarbeiterin über
  ihre Kapazitäten (zu wenig Stunden), die abgesichert werden muss.
- **Fachowner:** native Nextcloud-Gruppe „Dienstplanausschuss“; die App speichert
  höchstens die Gruppen-ID, niemals eine UID-Liste.
- **Geplante Datenklassen:** Fall-Meldung (Mitarbeiter-UID, Zeitraum, gemeldete
  Stunden, Fallstatus, Notiz) + app-lokales Audit. Keine Scores, Rankings, Blacklists,
  Diagnosen, individuellen Ausfallprognosen oder automatischen Personalentscheidungen.
- **Rechtsgrundlage und Retention:** `PRIVACY-DECISION-REQUIRED`; bis zur fachlichen
  Klärung verarbeitet der Pilot keine personenbezogenen Daten.

## Runtime- und Navigationsvertrag

- Kategorie A ohne gemeinsame Laufzeitabhängigkeit (ADR 0001): kein LocalBase, keine Abhängigkeit zu flz_organization. Bewusst lokaler, OCP-only `StandaloneNavigationListener` (LoadAdditionalEntriesEvent, Order 88) registriert den Menüeintrag „DPA-Fallsteuerung“, solange OrgSuite nicht aktiv ist; keine statische `<navigations>`-Deklaration in `info.xml`. Navigation erteilt keine Rechte.
- Controller bleiben dünn: `PageController::index` liefert ausschließlich ein `TemplateResponse`.
- Assets: `css/app.css`, `js/l10n.js`, `js/app.js`, `img/app.svg`; Standard-Layout wie alle FLZ-Apps mit `orgsuite-host`-Quermenü im Template und deckendem App-Hintergrund (`background: var(--color-main-background)`, volle Breite).
- Lokalisierung (ZM-06): Quellsprache Deutsch (Fallback); sichtbare Texte sind mit `t()`/`IL10N::t()` markiert und liegen in den Katalogen `l10n/en.*` und `l10n/en_GB.*` (Englisch als Bonus); clientseitig liefert `js/l10n.js` den Adapter `window.FlzDpa.l10n` (Locale aus `document.documentElement.dataset.locale`, fachlicher Fallback `de-DE`). Ohne Katalogeintrag greift der deutsche Quelltext; Maschinenverträge (App-ID, Routen, DOM-IDs, `ZM-02`) bleiben sprachunabhängig. Inventar und Rohtext-Gate: `docs/l10n-inventory.md` und `tests/Ui/`.

## Daten und Datenschutz

- Keine eigenen persistierten personenbezogenen Daten, keine AppConfig-Werte mit Personenbezug, keine Dateien, Shares oder Exporte. Der Pilot zeigt ausschließlich eine statische Einstiegsseite und aggregiert keine Auskünfte oder Verarbeitungsmetadaten anderer Apps. `PersonalDataProvider` und `PermissionProvider` sind aktuell nicht anwendbar. `ProcessingMetadataProvider` ist für den aktuellen Umfang nicht anwendbar. Daher existiert bewusst kein `resources/privacy-processing.json`. Diese Nichtanwendbarkeit wird bei jeder Scopeänderung neu bewertet; neue oder wesentlich erweiterte Datenklassen erhalten spätestens vor fachlicher Fertigstellung eine konkrete Provider-, Retention-, Drittpersonen- und Testaufgabe.
- Es gibt keine SQL-, Reflection-, Datei-, AppConfig- oder Migrator-Fallbacks für fehlende Provider.

## Cross-App-Grenzen

- Keine direkten Zugriffe auf Tabellen, Controller, interne Klassen, Assets oder Dateipfade anderer Apps. Optionale Integrationen erfolgen später ausschließlich über kleine öffentliche, versionierte Event-Verträge; ein fehlender Provider ist ein gültiger Standalone-Zustand und erteilt keine Rechte.
