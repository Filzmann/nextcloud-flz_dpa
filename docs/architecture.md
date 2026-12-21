# Architektur – DPA-Fallsteuerung (flz_dpa)

## Stand

Pilot für die Vormerkung ZM-02 im systemweiten Zukunftsplan. Die Einstiegsseite
`GET /` ist lesend; die Fall-API (`CaseApiController`, Routen in
`appinfo/routes.php`) ist an den persistenten Anwendungsservice angebunden.
Alle Schreibrouten sind CSRF-geschützt (kein `NoCSRFRequired`) und prüfen den
Akteur serverseitig über die native Session; die Lese-Route `show` ist
read-only mit begründeten `NoCSRFRequired`. Die Admin-Gruppenkonfiguration
(`AdminConfigController`, `POST /api/admin/role-groups` plus Admin-Panel)
schreibt `role_group_{dpa,br,gf,dpo}` in die AppConfig; ohne gültige Zuordnung
erteilt die App keine Fallrolle. Die Fall-API ist noch nicht in die
Einstiegsseite eingebunden (UI folgt).

## Implementierte Domain- und Servicegrundlage

`DpaCaseService` verbindet `CaseFile`, `CaseLifecycle`, `CaseMonthlyHours` und
`CaseDisclosure`. Er ermittelt den Akteur ausschließlich über die aktuelle
native Nextcloud-Session und Gruppenmitgliedschaft (`DpaRoleResolver`). Die
Gruppenkonfiguration enthält nur Gruppen-IDs für DPA, BR, GF und DSB. Sie wird
über die Admin-Oberfläche in der AppConfig (`role_group_{dpa,br,gf,dpo}`)
administriert und von dort beim DI-Build des Resolvers geladen. Ohne gültige
DPA-Mitgliedschaft, mit deaktiviertem Konto oder widersprüchlicher BR-/GF-Rolle
entsteht keine Fallrolle. Die native Adminrolle erteilt keine Fallrechte;
die DSB-Rolle allein erteilt ebenfalls keinen Fallzugriff.

Die verbundenen, mit synthetischen Daten getesteten Operationen umfassen:

- Fallanlage durch BR-Mitglieder im DPA und gefilterte Fallansicht;
- getrennte BR-/GF-Stundenwerte je Kalendermonat, als nicht negative
  Integer-Hundertstelstunden ohne Gleitkommarundung;
- eigene Textbeiträge zum Verhandlungsstand, BR-interne Argumentation und
  vom BR manuell erfasste EB-Stellungnahmen;
- explizite Feldfreigaben und deren Rücknahme durch den BR sowie den binären
  Dokumentationsschalter;
- Pausierung und Fortsetzung durch den BR ohne Speicherung von
  Arbeitsunfähigkeit oder anderen Gesundheitsangaben;
- gemeinsamen Abschluss mit Grund „vereinbart“ beziehungsweise „Ausscheiden“
  und gemeinsame Wiederöffnung.

BR-Mitglieder sehen alle Fallfelder. GF und andere Nicht-BR-Mitglieder sehen
nur ausdrücklich freigegebene Felder und ihre eigenen allgemeinen Beiträge.
GF-Mitglieder können eigene GF-Stunden erfassen und korrigieren, aber keine
fremden bestehenden GF-Werte überschreiben oder deren Urheberschaft übernehmen.
Eigene alte BR-Stunden bleiben nach einem Wechsel zur GF ohne ausdrückliche
Freigabe unsichtbar. Für fremde Benutzerkennungen gibt es keinen beiläufigen
Ausgabepfad an Nicht-BR-Mitglieder. Argumentation bleibt auch bei einem
Rollenwechsel der erfassenden Person BR-intern.

Als vorsichtige technische Beschränkung sind Textänderungen nur am eigenen
Beitrag erlaubt. Direkte EB-Erfassung ist noch nicht freigegeben: Eine
allgemeine Nicht-BR-Rolle beweist keine Zuständigkeit als Einsatzbegleitung.
Bis diese Quelle geklärt ist, erfasst nur der BR gesammelte Stellungnahmen;
die App bestätigt dadurch weder deren Herkunft noch die EB-Zuständigkeit.

Inhaltsänderungen entwerten offene gemeinsame Bestätigungen und entfernen die
bisherige Freigabe des geänderten Felds. Die neue Fassung benötigt damit eine
erneute ausdrückliche Freigabe. Ein Abschluss oder eine Wiederöffnung benötigt
je eine aktuelle Bestätigung von BR und GF für denselben unveränderten
Fallstand. Die Reihenfolge ist beliebig; doppelte Einzelbestätigungen zählen
nur einmal. Auch nach einem Rollenwechsel kann dieselbe Benutzerkennung nicht
beide Parteien bestätigen. Unterschiedliche Abschlussgründe werden abgewiesen.
Abgeschlossene Fälle sind erst nach gemeinsamer Wiederöffnung bearbeitbar.

Mutationen verlangen die aktuelle Revision. Ein veralteter Stand, ungültige
Monatswerte, fremde Beiträge oder unzulässige Freigaben ändern weder den
Fallinhalt noch die Revision. Diese Prüfung beweist ausschließlich Konflikte
am selben In-Memory-Aggregat. Sie ist kein Nachweis einer atomaren
Datenbankoperation oder einer Nebenläufigkeitsgarantie über mehrere Requests.

Bestätigungszeiten stammen im Anwendungsservice ausschließlich aus Nextclouds
`ITimeFactory`; der Service akzeptiert dafür keinen Zeitparameter. Ein
Beschwerdezeitpunkt in der Zukunft und eine Abschlussbestätigung vor dem
Beschwerdezeitpunkt werden abgewiesen. Das Abschlussdatum entsteht erst bei
der zweiten Bestätigung. Die interne Zeitnormalisierung erfolgt nach UTC;
die Darstellung verwendet ausschließlich
`IConfig::getSystemValueString('timezone', 'UTC')`, mit UTC als vertraglichem
Fallback bei leerem oder ungültigem Instanzwert. Persönliche und
Browser-Zeitzonen werden nicht verwendet.

Bei einer gemeinsam bestätigten Wiederöffnung lautet der aktuelle Zustand
wieder „aktiv“ und besitzt kein aktuelles Abschlussdatum. Daraus wird noch
keine Löschfrist berechnet; eine spätere Audit-/Persistenzschicht muss die
Historie abgeschlossener Wechsel unabhängig erhalten.

Umgesetzt in der ersten Ausbaustufe (2026-12-20): native Benutzerauflösung der
betroffenen Assistenzkraft, Persistenz mit atomarem Versionsvergleich (CAS),
app-lokales Audit, autorisierte HTTP-Endpunkte mit CSRF-Schutz und typisierter
Validierung sowie die native administrative Gruppenkonfiguration. Noch offen:
konfigurierbare zusätzliche Status, explizite Rücknahme offener Bestätigungen,
die Einbindung der Fall-API in die Einstiegsseite (UI) sowie Audit-Retention und
endgültige Löschung. `DpaActor` und Parteibezeichnungen sind außerhalb des
Session-gebundenen Service keine Berechtigungsnachweise.

Die Domain-, Service-, Rollen-, Zeitzonen- und Controller-Tests unter `tests/`
führen den betroffenen Produktivcode direkt aus (Controller-Test mit echter
Service-Kette und SQLite-Persistenz). Sie prüfen erlaubte und verweigerte
Operationen einschließlich unverändertem Zustand nach Ablehnung. Kleine
OCP-Testinterfaces werden ausschließlich über den zentralen Test-Bootstrap
geladen; sie ersetzen keine echte Nextcloud-DI-Abnahme. Noch offen bleiben die
echte Nextcloud-DI-Abnahme im DDEV-Runtime sowie die Providerintegration.

Die Domainobjekte besitzen zusätzlich eine explizite interne Repräsentation
der Version 1 für den späteren Datenspeicher. Der JSON-Roundtrip erhält
Monatswerte, Erfassende, Feldfreigaben, Revisionen und offene gemeinsame
Bestätigungen einschließlich Mikrosekunden. Typfalsche oder unbekannte Felder,
unmögliche Status-/Zeitkombinationen, private Freigaben und unvollständige
Urheber-/Bestätigungszuordnungen werden abgewiesen. Der Roundtrip-Test führt
auch die Rollenwechsel- und fremde-GF-Werte-Regressionen nach Hydration aus.
`snapshot()` enthält bewusst den vollständigen internen Fallstand und darf
niemals unmittelbar als API-Ausgabe dienen. Das Format aktiviert keine
Speicherung und ist kein kryptografischer Manipulationsnachweis für eine
Datenbank; App- und Datenbankzugriffe müssen weiterhin geschützt werden.

## Vorbereiteter transaktionaler Speicheradapter

`Db\CaseRepository` verwendet ausschließlich Nextclouds `IDBConnection` und
QueryBuilder mit gebundenen Werten. Migration, DI-Verdrahtung und der
Controller-Pfad über `DpaCaseStoreService` sind umgesetzt (kanonisches
Installationsschema `flz_dpa_cases`/`flz_dpa_audit`). Die separat ausgeführte
Datenbankprüfung nutzt ausschließlich
eine temporäre synthetische SQLite-Datei.

Der Adapter hält den vollständigen validierten JSON-Zustand als fachliche
Quelle. Mitarbeiterkennung, Revision, Status und Abschlusszeit sind daraus
abgeleitete Indexwerte; beim Laden werden sie gegen den JSON-Zustand geprüft.
Widersprüche und ungültiges JSON ergeben einen erkennbaren Speicherfehler,
keine stillschweigende Reparatur oder alternative Datenquelle.

`StoredCase` hält Kennung, geladene Revision und Ausgangsstatus unveränderlich
fest, während das gekapselte Domainobjekt bearbeitet wird. Das Speichern nutzt
ein einziges bedingtes Update auf Kennung und geladene Revision. Nur genau eine
geänderte Zeile gilt als Erfolg. Ein veralteter Stand erzeugt einen
`CaseConflictException` und keine weitere Auditzeile.

Anlage und Änderung werden zusammen mit ihrem Audit-Eintrag committed.
Ein geladener Fall wird erst nach erfolgreichem Leseaudit und Commit
zurückgegeben. Das Audit enthält ausschließlich Fallreferenz, Akteur/Partei,
Aktionsart, Zeitpunkt, Revisionen, Statuswechsel und gegebenenfalls den
Abschlussgrund; keine zweite Kopie von Stundenwerten oder Freitexten. Der
Adapter führt nur Audit-Inserts aus. Audit-Retention und endgültige Löschung
(sechs Monate nach endgültigem Abschluss) sind noch nicht implementiert und
müssen vor einer produktiven Fallverarbeitung folgen.

Eine fremde bereits offene Transaktion wird ausdrücklich abgewiesen, damit
ein vermeintlicher innerer Commit keine unbestätigte äußere Transaktion
verdeckt. Bei einem Fehler wird zurückgerollt. Scheitert auch dieser Rückbau,
enthält `CaseRollbackException` sowohl die ursprüngliche Ursache als auch
den Rückbaufehler; der Ausgang darf dann nicht als erfolgreich oder sicher
zurückgerollt gemeldet und nicht automatisch erneut versucht werden.

Der Adapter ist eine interne Datenzugriffsgrenze, keine Autorisierungsstelle.
Ein späterer persistenter Anwendungsservice muss vor jedem Aufruf die aktuelle
native Session und Rolle prüfen, Mitarbeiter nativ auflösen, ausschließlich
gefilterte Projektionen zurückgeben und Auditzeit/Akteur selbst bestimmen.
Browserdaten dürfen keine `DpaActor`-, `StoredCase`- oder Snapshot-Objekte
vorgeben. Datenschutzprovider benötigen eigene subjectgebundene öffentliche
Abfragen; sie erhalten keinen ungeprüften allgemeinen Repositoryzugriff.

`tests/Integration/CaseRepositorySqliteSmoke.php` führt Statements, Bindings,
CAS über zwei Verbindungen und Rollbacks gegen die installierte SQLite-Engine
aus. Der ausschließlich testseitige kleine OCP-Port ist kein Beleg für
Nextcloud-DI, tatsächliche QueryBuilder-Ausführung, App-Migrationen oder andere
Datenbanktypen. FFI und die SQLite-Systembibliothek sind optionale lokale
Testvoraussetzungen und keine Produktabhängigkeiten. Fehlen oder sperren sie
den DB-Test, meldet der separate Einstieg mit Exit 2 ausdrücklich „nicht
vollständig verifiziert“. Die normale schnelle Suite benötigt sie nicht.

## Fachvertrag des Pilots (festgelegt 27.11.2026)

- **DPA = Dienstplanausschuss.** Ein DPA-Fall ist die Meldung einer Mitarbeiterin über
  ihre Kapazitäten (zu wenig Stunden), die abgesichert werden muss.
- **Fachowner:** native Nextcloud-Gruppe „Dienstplanausschuss“; die App speichert
  höchstens die Gruppen-ID, niemals eine UID-Liste.
- **Geplante Datenklassen:** Fall-Meldung (Mitarbeiter-UID, Zeitraum, gemeldete
  Stunden, Fallstatus, Notiz) + app-lokales Audit. Keine Scores, Rankings, Blacklists,
  Diagnosen, individuellen Ausfallprognosen oder automatischen Personalentscheidungen.
- Die aktuellen Festlegungen für die freigegebene erste Ausbaustufe stehen im
  folgenden Abschnitt. Der Pilot verarbeitet weiterhin keine personenbezogenen
  Falldaten; die Freigabe allein aktiviert keine Datenverarbeitung.

## Fachliche Festlegungen für die erste Ausbaustufe (04.12.2026)

Simon hat die erste Ausbaustufe einschließlich Datenbank und serverseitiger
Berechtigungen freigegeben. Diese Festlegungen beschreiben den beauftragten
Zielumfang, keine bereits implementierten Funktionen. Noch offene Schutz- und
Zustandsregeln werden vor der davon abhängigen Implementierung entschieden;
die offenen Aufgaben stehen ausschließlich in `ROADMAP.md`.

### Fall, Monatswerte und Dokumentation

- Ein BR-Mitglied des Dienstplanausschusses eröffnet einen Fall nach einer
  Beschwerde beziehungsweise auf Wunsch der betroffenen Assistenzkraft und
  sammelt die für die Bearbeitung nötigen Angaben.
- Fälle können über Jahre laufen und werden monatlich neu verhandelt. Die vom
  BR errechneten Durchschnittsstunden und die von der Geschäftsführung
  errechneten Stunden werden getrennt für den jeweiligen aktuellen Monat
  geführt. Hinzu kommen Stellungnahmen der zuständigen Einsatzbegleitung,
  Argumentationshinweise und der mit der Geschäftsführung verhandelte Stand.
- Die vorgesehenen Fallstatus sind „aktiv“, „pausiert“ und „abgeschlossen“.
  Zusätzliche Status sind konfigurierbar; „abgeschlossen“ bleibt als
  unveränderlicher Systemstatus erhalten. Eine Wiederöffnung wird gemeinsam
  von BR und Geschäftsführung bestätigt.
- Der Abschluss wird gemeinsam von BR und Geschäftsführung festgelegt.
  Ausscheiden aus dem Unternehmen kann ebenfalls zum Abschluss führen;
  auch dafür müssen BR und Geschäftsführung gemeinsam bestätigen.
- Eine Pause kann durch längere Arbeitsunfähigkeit oder vorübergehend
  ausreichende Stunden entstehen. Dies ist keine Freigabe, Diagnosen oder
  Gesundheitsdaten als Fallangaben zu speichern.
- „DPA-AS“ bezeichnet Assistent*innen, die im DPA nach der Betriebsvereinbarung
  Dienstplanung abgesichert werden. Die erste Ausbaustufe beginnt mit einem
  binären Merkmal „Dokumentation erforderlich“. Später sollen Schichtangebote
  sowie Zu- und Absagen ausgewertet und dokumentiert werden; zuständige
  Einsatzbegleitungen sollen Angebote auch manuell hinterlegen können.

### Zugriff und Integrationsgrenzen

- BR-Mitglieder im DPA dürfen alle Fälle einschließlich der internen
  Argumentationshinweise lesen. Die Eröffnung eines Falls liegt beim BR.
- Zwischen BR-Mitgliedern, Nicht-BR-Mitgliedern und Geschäftsführung bestehen
  unterschiedliche Zugriffe. BR-interne Argumentationshinweise bleiben
  ausschließlich BR-Mitgliedern zugänglich. Einzelne Angaben werden der
  Arbeitgeberseite nur ausdrücklich freigegeben. Geschäftsführung und andere
  Nicht-BR-Mitglieder dürfen ausdrücklich freigegebene Fallangaben lesen und
  eigene Angaben eintragen. Die konkrete Rollenzuordnung und die Abgrenzung
  eigener Beiträge gegenüber fremden Angaben sind noch festzulegen.
- Assistent*innen im DPA müssen ihre Kapazitäten angeben, um für Arbeit zur
  Verfügung zu stehen. Diese Angaben gehören in die Kapazitäten-App, dort mit
  dem Hinweis DPA bei der betroffenen Person. Die DPA-App führt keine zweite
  unabhängig gepflegte Kapazitätsquelle ein.
- Die spätere Dokumentation benötigt einen öffentlichen Vertrag mit Akut-
  und Assistenzplan-App. Die Freigabe für diese Ausbaustufe gilt nur für
  `flz_dpa`; Änderungen anderer App-Repositories benötigen einen eigenen
  Cross-App-Auftrag. Private Fremdtabellen- und Dateizugriffe bleiben verboten.

### Datenschutzentscheidungen

- **Fachentscheidungen Simon, 2026-12-20 (Erweiterung ZM-02):**
  - **Geltung der Betriebsvereinbarung:** Die öffentlich eingesehene
    Betriebsvereinbarung Dienstplanung gilt nur für AD, nicht für andere
    Kunden; DPA wird eine firmeninterne App. Daraus abgeleitete Fristen werden
    nicht kundenübergreifend automatisiert.
  - **Fall-Subjekt:** Ein Fall ist immer auf eine*n Assistent*in bezogen
    (Ziel ist im Normalfall die finanzielle Absicherung). Die zugehörige
    Assistenzgruppe wird im Einzelfall beim Eröffnen aus einer Whitelist
    ausgewählt und im Fall festgehalten (Datenfeld, keine Berechtigung).
  - **Fallgruppen-Whitelist:** Welche Gruppen als Fall geführt werden dürfen,
    administriert der Datenschutzbeauftragte (AppConfig `case_groups`, native
    Gruppen-IDs mit Existenzprüfung). Ist kein DSB benannt
    (`role_group_dpo` leer/unbekannt), gilt der Fallback auf den
    Nextcloud-Admin.
  - **Einsatzbegleitung (EB):** Neue Rollengruppe `role_group_eb` (Referenz auf
    eine bestehende native Gruppe aus org/calendar; Neuanlage nur Fallback).
    Beim Eröffnen wird die zuständige EB aus dieser Gruppe im Fall
    festgehalten. Direkt nach Eröffnung, Wiedereröffnung und Fortsetzung
    nach Pause muss diese EB eine Stellungnahme (`eb_statement`) schreiben —
    als offene Pflicht im Fall geführt.
  - **Kapazitäten:** DPA-Assistent*innen müssen Kapazitäten mindestens in Höhe
    ihrer Absicherung abzüglich bereits geplanter Stunden/Urlaube angeben. Die
    Kapazitäten werden als öffentlicher V1-Vertrag an `flz_kapazitaet`
    übergeben und dort hervorgehoben (Cross-App-Consumer separat zu
    beauftragen).
  - **Merkmal „D":** Einzelne DPA-Assistent*innen erhalten in den Verhandlungen
    das Merkmal „D" (im Fall festgehalten). Jedes Schichtangebot, das sie über
    Planer, Calendar oder Akut erhalten, muss mitgeloggt werden (Logging in den
    Quell-Apps, Cross-App-Vertrag separat zu beauftragen); die Dokumentation
    muss manuell ergänzbar sein.
- **Zweck:** Bearbeitung der auf Wunsch der Assistenzkraft eröffneten
  DPA-Fälle, monatliche Verhandlung der Stundenabsicherung und Dokumentation
  des vereinbarten Ergebnisses im Rahmen der betriebsverfassungsrechtlichen
  Aufgabe.
- **Kundenlokale Rechtsgrundlage:** Simon hat die vorgeschlagene Grundlage
  im Auftrag übernommen. Die konkrete kundenlokale Rechtsgrundlage,
  Vereinbarung, DPO-/Betriebsratsfreigabe und Evidenz werden gemäß dem
  verbindlichen Datenschutzvertrag außerhalb des Produktpakets geführt.
  Dieser Pilot veröffentlicht weder einen rechtlichen Runtime-Default noch
  einen betriebsspezifischen Freigabenachweis. Der Wunsch der Assistenzkraft
  ist der Anlass des Falls und wird nicht automatisch als datenschutzrechtliche
  Einwilligung modelliert.
- **Änderungsbefugnis:** Die Rolle des Datenschutzbeauftragten darf die
  Rechtsgrundlage ohne Zugriff auf Fallinhalte anpassen. Rollenquelle,
  Wirksamkeit und Nachweis solcher Änderungen sind vor der technischen
  Umsetzung festzulegen. Der auslieferbare Katalog
  `resources/privacy-processing.json` ist die kanonische Quelle der
  app-eigenen fachlichen Metadaten; die konkrete kundenlokale Rechtsgrundlage
  und Freigabe gehört hingegen außerhalb des Produktpakets. Eine schreibende
  DSB-Oberfläche benötigt deshalb zuerst die autorisierte externe Quelle und
  ihren Änderungsvertrag. Ein eigener DSB-Speicher, eine Paketdateiänderung
  zur Laufzeit oder ein unabhängig gepflegter AppConfig-Override wird nicht
  eingeführt. Die isolierte Rollenprüfung aktiviert keinen solchen Schreibpfad.
- **Aufbewahrung:** Falldaten und fallbezogene Zugriffs-/Änderungsprotokolle
  werden sechs Monate nach dem endgültigen gemeinsamen Fallabschluss
  gelöscht. Eine gemeinsame Wiederöffnung führt wieder zu einem offenen
  Fall; die später operativ umgesetzte Frist knüpft an den endgültigen
  Abschluss an. Die bisherige Abschlusshistorie muss bis dahin im
  zugehörigen Audit erhalten bleiben.
- **Backups:** maximale Aufbewahrung ein Jahr. Nach einer Wiederherstellung
  werden bereits abgelaufene Löschungen erneut ausgeführt. Die Infrastruktur
  muss die Backup-Frist einhalten; die Fachapp muss ihre fälligen Löschungen
  nach Restore erneut bestimmen und durchführen können. Diese Festlegung
  ist noch kein implementierter Restore- oder Löschprozess.
- Mit der ersten tatsächlichen personenbezogenen Verarbeitung werden die
  app-lokale `processing_id`, der Verarbeitungskatalog, das Daten- und
  Rechteinventar sowie die zuständigen Provider einschließlich relevanter
  Negativtests im selben fachlichen Änderungsschritt eingeführt. Diese
  Artefakte sind mit Häppchen 5 (2026-12-20) vor produktiver Fallverarbeitung
  eingeführt; die kundenlokale Rechtsgrundlage bleibt als blockierende
  `PRIVACY-DECISION-REQUIRED` im Katalog offen (siehe Abschnitt „Daten und
  Datenschutz“).

### Herangezogene öffentliche Quellen

- [Betriebsvereinbarung Dienstplanung Arbeitnehmer*innen, insbesondere § 5](https://betriebsrat-ad.de/wp-content/uploads/2016/10/BV_Dienstplanung_Endfassung.pdf)
- [Protokollnotiz zum Dienstplanausschuss](https://betriebsrat-ad.de/update-dienstplanausschuss-protokollnotiz/)
- [§ 26 BDSG](https://www.gesetze-im-internet.de/bdsg_2018/__26.html)
- [§ 79a BetrVG](https://www.gesetze-im-internet.de/betrvg/__79a.html)

Die Quellen wurden am 04.12.2026 öffentlich eingesehen. Die aktuelle Geltung
und Vollständigkeit der veröffentlichten Betriebsvereinbarung samt Ergänzungen
ist noch zu bestätigen; ihre Fristen werden bis dahin nicht automatisiert.

## Runtime- und Navigationsvertrag

- Kategorie A ohne gemeinsame Laufzeitabhängigkeit (ADR 0001): kein LocalBase, keine Abhängigkeit zu flz_organization. `StandaloneNavigationListener` (LoadAdditionalEntriesEvent, Order 88) ist eine dünne Subklasse des Kategorie-A-Moduls `SuiteNavigation` aus dem app-lokalen Vendor-Bundle `flz_shared` 0.5.0 (`OCA\FlzDpa\Vendor\Filzmann\Shared\SuiteNavigation`; Bundle-Autoloader in `Application::__construct` und `tests/bootstrap.php` vor dem app-lokalen Autoloader, `.gitignore` mit `/vendor/*` + `flz-shared`-Negationen) und registriert den Menüeintrag „DPA-Fallsteuerung“ (Route `flz_dpa.page.index`), wenn OrgSuite nicht aktiv ist oder der öffentliche `SuiteMenuCapability`-Vertrag (orgsuite, verbindliche Fallback-Regel Simon 2026-12-01) `menu_enabled === false` oder `menu_apps.flz` ohne die eigene App-ID meldet; keine statische `<navigations>`-Deklaration in `info.xml`. Gelesen wird die Capability ausschließlich über den Vendor-`SuiteMenuReader` von der öffentlichen OCP-Capabilities-API (`OCP\Capabilities\ICapabilitiesManager`, Schnittstelle `OCP\INavigationManager` mit `TYPE_APPS === 'link'`); private Nextcloud-APIs (z. B. der private CapabilitiesManager, `Server::get` oder `OCP\Navigation\INavigationManager`) werden nicht verwendet. Fehlende oder fehlerhafte Capability (alte OrgSuite) ist ein gültiger Standalone-Zustand und lässt den eigenen Eintrag weg. Navigation erteilt keine Rechte.
- Controller bleiben dünn: `PageController::index` liefert ausschließlich ein `TemplateResponse`.
- Assets: `css/app.css`, `js/shared/l10n.js`, `js/app.js`, `img/app.svg`; Standard-Layout wie alle FLZ-Apps mit `orgsuite-host`-Quermenü im Template und deckendem App-Hintergrund (`background: var(--color-main-background)`, volle Breite).
- Lokalisierung (JS): Der l10n-Adapter kommt als Kategorie-A-Modul aus dem flz_shared-Browser-Bundle (`js/shared/l10n.js`, Lock `js/shared/flz-shared.lock.json`, `window.OCA.FlzDpa.Shared.l10n`); das App-Global `window.FlzDpa.l10n` bleibt bewahrt, `js/app.js` konsumiert es unverändert. Die app-lokale Kopie `js/l10n.js` entfällt.
- Lokalisierung (ZM-06): Quellsprache Deutsch (Fallback); sichtbare Texte sind mit `t()`/`IL10N::t()` markiert und liegen in den Katalogen `l10n/en.*` und `l10n/en_GB.*` (Englisch als Bonus); clientseitig liefert `js/shared/l10n.js` den Adapter `window.FlzDpa.l10n` (Locale aus `document.documentElement.dataset.locale`, fachlicher Fallback `de-DE`). Ohne Katalogeintrag greift der deutsche Quelltext; Maschinenverträge (App-ID, Routen, DOM-IDs, `ZM-02`) bleiben sprachunabhängig. Inventar und Rohtext-Gate: `docs/l10n-inventory.md` und `tests/Ui/`.

## Daten und Datenschutz

- Stand 2026-12-20 (Häppchen 5): Die Datenschutz-Artefakte sind eingeführt, bevor produktive Fallverarbeitung erfolgt. `resources/privacy-processing.json` ist die kanonische Quelle der app-eigenen fachlichen Metadaten mit den Verarbeitungen `dpa_faelle` (Falldaten) und `dpa_fall_audit` (fallbezogenes Audit); die kundenlokale Rechtsgrundlage ist als blockierende `PRIVACY-DECISION-REQUIRED` ausgewiesen und wird außerhalb des Produktpakets geführt. Registriert werden `DpaProcessingMetadataProvider`, `DpaPersonalDataProvider` (Art.-15-Auskunft, Status `partial`: Beitrags-Freitexte und Audit-Inhalte werden wegen möglichen Drittpersonenbezugs nicht ausgegeben, nur Anzahlen) und `DpaPermissionProvider` (Projektion der Fallrechte aus den nativ zugeordneten Gruppen; nicht zugeordnete Rollen bleiben fail-closed und werden als Warnung sichtbar) event-basiert über die PublicApi V1 in `Application::register()`. `CaseRepository` erhielt die auskunftsseitigen Lesezugriffe `idsForEmployee()`, `rowFor()` und `countAuditForCase()` (ohne Audit-Schreibzugriff). Neubewertung bei jeder Scopeänderung.
- Es gibt keine SQL-, Reflection-, Datei-, AppConfig- oder Migrator-Fallbacks für fehlende Provider.

## Cross-App-Grenzen

- Keine direkten Zugriffe auf Tabellen, Controller, interne Klassen, Assets oder Dateipfade anderer Apps. Optionale Integrationen erfolgen später ausschließlich über kleine öffentliche, versionierte Event-Verträge; ein fehlender Provider ist ein gültiger Standalone-Zustand und erteilt keine Rechte.
