# L10N-Inventar – DPA-Fallsteuerung (flz_dpa)

Stand: Pilot. Quellsprache ist Deutsch (Suite-Konvention ZM-06); sichtbare
Texte sind mit `t()`/`IL10N::t()` unter der App-ID `flz_dpa` markiert; die
Kataloge `l10n/en.json`/`en.js` und `l10n/en_GB.json`/`en_GB.js` liefern
Englisch. Ohne Katalogeintrag greift der deutsche Quelltext als Fallback; die
Locale kommt aus Nextcloud (`document.documentElement.dataset.locale`,
serverseitig `config.php locale`), fachlicher Fallback `de-DE`.

## Unveränderte Maschinenverträge

- App-ID, Routen, DOM-IDs (`flz-dpa-*`), CSS-Klassen und `data-*`-Attribute
  bleiben sprachunabhängig.
- `ZM-02` und `ROADMAP.md` sind technische Referenzen und werden nicht übersetzt.

## Serverseitig sichtbare Texte

| Bereich | Datei | Quelltexte |
| --- | --- | --- |
| Einstiegsseite | `templates/index.php`, `templates/partials/frontend/*` | `DPA-Fallsteuerung`, `Pilot – Fall-API angebunden, weitere Ausbaustufen folgen.`, `Pilot (ZM-02)`, Pilot-Absatz, Fallbereich (Liste, Eröffnen inkl. Assistenzgruppen- und EB-Auswahl, Tabellenspalten) |
| Navigation | `lib/Listener/StandaloneNavigationListener.php` | `DPA-Fallsteuerung` |
| App-Metadaten | `appinfo/info.xml` | `name`, `summary`, `description` |
| Admin: Gruppenkonfiguration | `templates/partials/backend/panel-role-groups.php` | `Fallrollen – Gruppenzuordnung`, Erläuterungstext, Rollenbezeichnungen (`Dienstplanausschuss (DPA)`, `Betriebsrat (BR)`, `Geschäftsführung (GF)`, `Datenschutzbeauftragte (DSB)`, `Einsatzbegleitung (EB)`), `Gruppenzuordnung speichern` |
| Admin: Demo-Pack | `templates/partials/backend/panel-demo.php` | Demo-Texte (Bestätigungen, Buttons, Status) |
| Admin: Fallgruppen-Whitelist | `templates/partials/backend/panel-case-groups.php` | `Fallgruppen (Whitelist)`, Erläuterungstext, `Fallgruppen (komma-separierte Gruppen-IDs)`, `Fallgruppen speichern` |
| API-Fehlermeldungen | `lib/Controller/CaseApiController.php`, `lib/Controller/AdminConfigController.php` | Validierungs- und Fehlertitel (400/403/404/409) |
| Berechtigungsprojektion | `lib/Permission/DpaPermissionProvider.php` | Regeltypen/-namen/-details, Rollen-Warnung mit `{role}`-Platzhalter, Admin-Regeln (Fallrollen konfigurieren, Zusatzstatus konfigurieren) |

## Clientseitig sichtbare Texte

| Bereich | Datei | Quelltexte |
| --- | --- | --- |
| Statusmeldung | `js/app.js` via `js/shared/l10n.js` (`window.FlzDpa.l10n.t`) | `Pilot ZM-02 – DPA-Fallsteuerung: Fall-API angebunden, weitere Ausbaustufen folgen.` |
| Fallbereich | `js/cases.js`, `templates/partials/frontend/panel-cases.php` | Aktions- und Fehlertexte der Fall-UI inkl. `Zuständige Einsatzbegleitung (EB)`, `EB-Stellungnahme ausstehend`, `Monat`, `DPA-AS mit Merkmal „D“`, `Absicherung`, `Absicherungsart`, `Stunden-Absicherung`, `Bruttolohn-Absicherung`, `Kapazitätshöhe in Stunden (Hundertstel)` usw. |
| Admin: Demo-Pack | `js/admin-demo.js` | Status- und Hinweistexte des Demo-Panels |
| Admin: Gruppenkonfiguration | `js/admin-role-groups.js` | `Gruppenzuordnung wird gespeichert …`, `Gruppenzuordnung gespeichert.`, `Die Gruppenzuordnung konnte nicht gespeichert werden.` |

Der clientseitige Adapter `window.FlzDpa.l10n` (t/n/date/time/lower) wird nicht
mehr app-lokal gepflegt, sondern aus dem zentralen Kategorie-A-Modul `l10n`
des app-lokal gebündelten `flz_shared`-Browser-Bundles geladen
(`js/shared/l10n.js`, Lock `js/shared/flz-shared.lock.json`; exportiert zugleich
`window.OCA.FlzDpa.Shared.l10n` und das bewahrte App-Global
`window.FlzDpa.l10n`). App-Code konsumiert weiterhin ausschließlich
`window.FlzDpa.l10n`.

`tests/Ui/L10nCatalogContractTest.php` erzwingt, dass jeder Quelltext in
jedem Katalog vorhanden ist; `tests/Ui/TemplateLocalizationContractTest.php`
erzwingt die `t()`-Markierung im Template. Neue sichtbare Texte landen nur
markiert in den Katalogen (Rohtext-Gate).
