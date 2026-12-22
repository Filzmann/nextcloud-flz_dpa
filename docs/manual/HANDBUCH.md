# Filzmann DPA-Fallsteuerung

Die DPA-Fallsteuerung (DPA = Datenschutz-Fall) ist die App zur zentralen
Steuerung von Datenschutz-Fällen, die der Betriebsrat (BR) über Assistentinnen
und Assistenten führt. Sie ist ein Arbeits-Pilot (Vormerkung ZM-02 im
systemweiten Zukunftsplan); offene Entscheidungen stehen in `ROADMAP.md`.

## Für Anwenderinnen und Anwender

### Fallübersicht

Die Hauptansicht listet alle DPA-Fälle mit Kennung, betroffener Person und
Status. Sie ist nur für Mitglieder der BR-Gruppe sichtbar.

![Hauptansicht mit synthetischen Demo-Daten](screenshots/hauptansicht.png)

### Fall eröffnen und bearbeiten

Über die Schaltfläche „Fall eröffnen“ öffnet sich ein Dialog: Betroffene
Assistenzkraft und zuständige Einsatzbegleitung (EB) werden über Suchfelder
ausgewählt, die AS-Teams lassen sich als Tags ergänzen (die Teams der
ausgewählten Person sind bereits vorausgewählt), dazu kommen Merkmal „D“,
Beschwerdezeitpunkt, Beschwerdegegenstand, Problemart und eine Beschreibung.
Ein bestehender Fall kann als Weiterführung eröffnet werden; seine bisherige
Beschreibung bleibt dann fest und nur Ergänzungen sind möglich.

Klickt man in der Liste auf einen Fall, öffnet sich das Fall-Detail in einem
eigenen Dialog: Stammdaten, Monatswerte (BR- und GF-Stunden), Beiträge,
Dokumentation, Absicherung, D-Merkmal, Status, Pause/Fortsetzung sowie der
Änderungsverlauf (Log) — jeweils begrenzt auf die eigene Partei.

![Bedienung mit synthetischen Demo-Daten](screenshots/bedienung.png)

### Datenschutz und Löschung

Falldaten und das zugehörige Änderungsprotokoll werden sechs Monate nach
endgültigem Abschluss automatisch gelöscht (täglicher Hintergrund-Job, auch
nach einem Restore erneut wirksam). Auskunft über die gespeicherten Daten
erfolgt über die Datenschutz-App (`flz_data_protection`).

## Für Administratorinnen und Administratoren

### Einrichtung

Aktivieren Sie die App (`occ app:enable flz_dpa`); dabei wird das Datenbankschema
angelegt. Im Admin-Bereich der App konfigurieren Sie:

- **Fallrollen**: die nativen Gruppen-IDs für die Rollen DPA, BR, GF, DSB und
  EB (`role_group_{dpa,br,gf,dpo,eb}`). Ohne gültige Zuordnung erhält niemand
  eine Fallrolle.
- **Fallgruppen**: die Whitelist der Assistenzgruppen, für die Fälle geführt
  werden dürfen. Diese pflegt der DSB; ist keine DSB-Gruppe benannt, fällt die
  Pflege an den Nextcloud-Admin zurück.
- **Zusatzstatus**: zusätzliche Fallstatus neben den Systemstatus
  „active“, „paused“ und „closed“.

![Admin-Bereich mit synthetischen Demo-Daten](screenshots/admin.png)

### Demo-Content

`occ flz_dpa:demo:seed` erzeugt zwei synthetische Demo-Fälle samt Demokonten
(`flz-demo-dpa-*`), `occ flz_dpa:demo:cleanup` entfernt sie vollständig wieder.

### Querverträge zu anderen Apps

- **flz_kapazitaet** konsumiert den öffentlichen V1-Vertrag `dpa-case-capacity`
  (Kapazitätsdatensätze der D-markierten Fälle mit Absicherung).
- **flzplaner**, **flzcalendar** und **flz_akut** konsumieren den Vertrag
  `dpa-d-marked` (D-markierte Fälle) und loggen Schichtangebote an D-markierte
  Assistentinnen und Assistenten über `POST /api/cases/{id}/log`.
- **flz_data_protection** stellt Auskunft (Art. 15) und das Verarbeitungsverzeichnis
  bereit; DPA liefert dafür die eigenen Provider (`PersonalDataProvider`,
  `PermissionProvider`, `ProcessingMetadataProvider`).

## Anhang für Entwicklerinnen und Entwickler: offene Verträge (V1)

- `ProductFamilyCapability` (Version 1.0), Produktfamilie `flz`.
- Öffentliche V1-Verträge `dpa-case-capacity` und `dpa-d-marked` in
  `lib/PublicApi/V1/`; additive Änderungen; deny by default — siehe
  `docs/contracts/public-v1-registry.md` (Parent).
- Demo-Content-Vertrag DC-01: `flz_dpa:demo:seed` / `flz_dpa:demo:cleanup`.

Alle Screenshots in diesem Handbuch zeigen ausschließlich synthetische Demo-Daten.
