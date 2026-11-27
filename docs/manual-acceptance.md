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
| PILOT-04 | Locale `de` (z. B. `de_DE`): Seite, Menüname und Status zeigen die deutschen Quelltexte (Fallback); Locale `en`/`en_GB`: englische Katalogtexte aus `l10n/en.*` bzw. `l10n/en_GB.*`; ohne Katalogeintrag deutscher Fallback | [ ] | |
