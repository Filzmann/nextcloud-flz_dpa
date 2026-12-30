# Manuelle Abnahme – DPA-Fallsteuerung (flz_dpa)

Version 1.0 – unausgefüllte Prüfvorschrift. Lokale Einträge besitzen keinen Freigabestatus.

## Kopfdaten

| Feld | Eintrag |
| --- | --- |
| App | flz_dpa |
| Version | 1.0 |
| Umgebung | lokales DDEV (nextcloud-dev) |

## Prüfungen

| ID | Prüfung | Ergebnis | Warum/Beleg/Abweichung |
| --- | --- | --- | --- |
| PILOT-01 | App-Seite `GET /apps/flz_dpa/` rendert nach Aktivierung bei aktiver Sprache Deutsch mit sichtbarem Titel „DPA-Fallsteuerung“ und Pilot-Hinweis | [ ] | |
| PILOT-02 | Menü: OrgSuite inaktiv → Eintrag „DPA-Fallsteuerung“ (Order 88) im App-Menü, kein Duplikat; OrgSuite aktiv → Seite weiterhin direkt erreichbar | [ ] | |
| PILOT-03 | App-Icon (`img/app.svg`) wird im Menü geladen | [ ] | |
| PILOT-04 | Nextcloud-Sprache nacheinander auf Deutsch und English (United Kingdom) stellen; App-Seite `GET /apps/flz_dpa/` und Menü jeweils neu laden | Titel, Statusmeldung, Menüname und Pilot-Absatz folgen der aktiven Sprache (de: „DPA-Fallsteuerung“, en: „DPA case management“); keine gemischten Rohtexte oder Katalogschlüssel sichtbar | [ ] | |
| PILOT-05 | Locale `de` (z. B. `de_DE`): Seite, Menüname und Status zeigen die deutschen Quelltexte (Fallback); Locale `en`/`en_GB`: englische Katalogtexte aus `l10n/en.*` bzw. `l10n/en_GB.*`; ohne Katalogeintrag deutscher Fallback | [ ] | |

## Bedienungsregression (Release-Gate)

Verbindliches Prinzip ab 2026-12-04: „Was funktioniert, darf bleiben“. Vor
jedem Release ist eine nachvollziehbare Auswirkungsanalyse des erlernten
Bedienablaufs zu dokumentieren; unbegründete Bedienungsregressionen oder
fehlende verpflichtende Nachweise blockieren die reguläre Freigabe. Details
stehen im lokalen Skill `work-in-nextcloud-app` (Abschnitt „UI and
accessibility contract“).

Dokumentierter Referenzstand bei Einführung (2026-12-04): kein freigegebener Tag vorhanden; Entwicklungsreferenzstand `565876c` (HEAD), Nextcloud 35.0.3 (lokale DDEV-Runtime) – als Entwicklungsstand, nicht als freigegeben, kennzeichnen.

Automatisierter semantischer Browser-Smoke (lokales DDEV, synthetischer Testnutzer `flz-smoke`, 2026-12-04, Stand `565876c`, Nextcloud 35.0.3, synthetische Daten, keine Pixelvergleiche): NICHT GEPRÜFT – HTTP 404: Pilot-Seite im DDEV-Stand ohne fachlichen Zugang nicht erreichbar. Flow: `tests/js/browser-ddev-smoke.mjs` über `scripts/browser-ddev-smoke.sh` (Parent).

| Feld | Eintrag |
|---|---|
| Referenzstand (Release/Tag/Commit) | |
| Plattformversion (Nextcloud) | |
| Referenzstand freigegeben? | [ ] ja [ ] nein – dann eindeutig als Entwicklungsreferenzstand kennzeichnen, nicht als freigegeben ausgeben |
| Betroffene Rollen | |
| Betroffene Kernabläufe | |


Kernabläufe anhand stabiler semantischer Merkmale prüfen: notwendige Aktionen
auffindbar, Bezeichnungen und Reihenfolge nachvollziehbar, Navigation und
Kernabläufe erhalten, Berechtigungsgrenzen korrekt; bei relevanter Änderung
zusätzlich Tastatur/Fokus, responsive Ansicht, Fehlersituationen und fachliche
Standardwerte. Visuelle Vergleiche nur mit synthetischen Testdaten und nach
bewusster Prüfung. Ergebnis je Kernablauf dokumentieren (bestanden /
fehlgeschlagen / nicht geprüft / nicht betroffen mit Begründung); die
projektspezifischen Statusbegriffe dieses Formulars haben Vorrang.

| ID | Kernablauf | Geprüfte semantische Merkmale | Ergebnis | Warum/Beleg/Abweichung |
|---|---|---|---|---|
| R1 | PILOT-01: App-Seite `GET /apps/flz_dpa/` rendert nach Aktivierung bei aktiver Sprache Deutsch mit sichtbarem Titel „DPA-Fallsteuerung“ und Pilot-Hinweis | | [ ] bestanden [ ] fehlgeschlagen [ ] nicht geprüft [ ] nicht betroffen | |
| R2 | PILOT-02: Menü: OrgSuite inaktiv → Eintrag „DPA-Fallsteuerung“ (Order 88) im App-Menü, kein Duplikat; OrgSuite aktiv → Seite weiterhin direkt erreichbar | | [ ] bestanden [ ] fehlgeschlagen [ ] nicht geprüft [ ] nicht betroffen | |
| R3 | PILOT-03: App-Icon (`img/app.svg`) wird im Menü geladen | | [ ] bestanden [ ] fehlgeschlagen [ ] nicht geprüft [ ] nicht betroffen | |
| R4 | PILOT-04: Nextcloud-Sprache nacheinander auf Deutsch und English (United Kingdom) stellen; App-Seite `GET /apps/flz_dpa/` und Menü jeweils neu laden | | [ ] bestanden [ ] fehlgeschlagen [ ] nicht geprüft [ ] nicht betroffen | |
| R5 | PILOT-05: Locale `de` (z. B. `de_DE`): Seite, Menüname und Status zeigen die deutschen Quelltexte (Fallback); Locale `en`/`en_GB`: englische Katalogtexte aus `l10n/en.*` bzw. `l10n/en_GB.*`; ohne Katalogeintrag deutscher Fallback | | [ ] bestanden [ ] fehlgeschlagen [ ] nicht geprüft [ ] nicht betroffen | |

## DDEV-Abnahmelauf 2026-12-19 (maschinell prüfbarer Anteil)

Maschinell geprüft in diesem Lauf (DDEV `nextcloud-dev`, Nextcloud 35.0.3.2, `occ status`: maintenance false, needsDbUpgrade false):

- App ist enabled (`occ config:app:get flz_dpa enabled` = yes).
- PHP-Suite `php tests/run.php`: OK. JS-Suite `node tests/run-js.mjs`: OK.
- Browser (headless Chrome, synthetischer Account `brwcheck`): `GET /index.php/apps/flz_dpa/` → HTTP 200, App-Root vorhanden; keine JS-Konsolenfehler außer den umgebungsbedingten Theming-Favicon-500ern (appdata-Theming in DDEV nicht schreibbar) und fachlich erwarteten 403s (fehlende Berechtigung des synthetischen Accounts).

- `tests/ddev-smoke.sh`: OK (CaseRepositoryDdevSmoke, CAS-Konflikt abgelehnt, Cleanup).


Manuelle Browser-Feinschritte (Tastatur/Fokus im Detail, reale Smartphone-Ansicht) bleiben außerhalb dieses Laufs und sind — soweit nicht oben als bestanden belegt — als „nicht geprüft“ zu werten.

---

## Automatisierte Abnahme (DDEV)

Die oben aufgeführten Fälle werden – soweit automatisierbar – per DDEV abgenommen:

```bash
# im Parent-Workspace (br-nextcloud-apps), alle Apps:
bash scripts/check-manual-acceptance-ddev.sh
# nur diese App:
bash scripts/check-manual-acceptance-ddev.sh flz_dpa
```

App-spezifische Prüfschritte liegen in `tests/acceptance-ddev.cases.sh` dieser App
(`handle_case <ID> ...`, Rückgabe 0 = automatisiert bestanden, 2 = manuell).
Rein fachliche UI-/API-Flows (Anlegen/Bearbeiten/Löschen von Fachobjekten,
Berechtigungsworkflows mit mehreren Akteuren) bleiben manuelle Abnahmefälle;
der Lauf weist sie als „manuell ausstehend" aus und schlägt nur bei echten
Fehlern (FAIL) fehl. Synthetische Akzeptanz-Konten (`flz-accept-*`) werden
vor dem Lauf angelegt und danach entfernt.
