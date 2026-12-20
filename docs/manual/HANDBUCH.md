# Filzmann DPA-Fallsteuerung

Die DPA-Fallsteuerung (DPA = Datenschutz-Fall) ist die Pilot-App zur zentralen
Steuerung von Datenschutz-Fällen über alle Fach-Apps hinweg. Sie ist ein
Arbeits-Pilot (Vormerkung) und noch kein vollständiges Produkt.

## Für Anwenderinnen und Anwender

### Fallübersicht (Hauptansicht)

Die Hauptansicht listet die erfassten DPA-Fälle mit Status und betroffener App.
Der Pilot arbeitet mit einer einzigen, statischen Übersichtsseite.

![Hauptansicht mit synthetischen Demo-Daten](screenshots/hauptansicht.png)

### Fall bearbeiten (Bedienung)

Im Pilot ist die Bedienansicht mit der Hauptansicht identisch — die Seite ist eine
einheitliche Fallübersicht.

![Bedienung mit synthetischen Demo-Daten](screenshots/bedienung.png)

## Für Administratorinnen und Administratoren

### Einrichtung

Aktivieren Sie die App. Die Fallsteuerung greift nicht direkt auf Tabellen anderer
Fach-Apps zu, sondern konsumiert deren öffentliche V1-Verträge (z. B. die
Provider-Registrierung von `flz_data_protection`).

![Admin-Bereich mit synthetischen Demo-Daten](screenshots/admin.png)

### Demo-Content

`occ flz_dpa:demo:seed` / `occ flz_dpa:demo:cleanup`; zentral (de-)aktivierbar über
`flz_organization`.

### Querverträge zu anderen Apps

- **flz_data_protection** liefert das Verarbeitungsverzeichnis und die Provider-
  Registrierungen, auf denen DPA-Fälle aufsetzen — empfohlen wird der gemeinsame
  Betrieb.
- **flz_permission_matrix** stellt Berechtigungen zentral dar.

## Anhang für Entwicklerinnen und Entwickler: offene Verträge (V1)

- `ProductFamilyCapability` (Version 1.0), Produktfamilie `flz`.
- Consumer öffentlicher V1-Verträge (insb. flz_data_protection); fail-closed ohne
  Provider; additive Änderungen; deny by default — siehe
  `docs/contracts/public-v1-registry.md` (Parent).
- Demo-Content-Vertrag DC-01: `flz_dpa:demo:seed` / `flz_dpa:demo:cleanup`.

Alle Screenshots in diesem Handbuch zeigen ausschließlich synthetische Demo-Daten.
