# Changelog

## Unreleased

- Irrtümlich aus dem Datenschutz-Center übernommene Processing-Registrierung samt Katalog und Provider entfernt. Der Dienstplanausschuss-Pilot veröffentlicht keine nicht implementierte Art.-15-Aggregation; der Bootstrap-Test prüft die alleinige Navigationsregistrierung. Die Nichtanwendbarkeit aller drei Providerverträge ist für den aktuellen Umfang ausdrücklich begründet.
- Initialer Pilot `flz_dpa` (ZM-02): App-Scaffold mit Einstiegsseite, Standalone-Navigation, Fast-Tests und CI; keine fachlichen Funktionen, keine Datenbank.
- L10N-Migration (ZM-06, erstes App-Repo nach `flzcalendar`-Vorbild): deutsche Quelltexte mit `t()`/`IL10N::t()` markiert, Kataloge `l10n/en.*` + `l10n/en_GB.*`, JS-Adapter `js/l10n.js`, Inventar `docs/l10n-inventory.md`; Vertragstests erzwingen Katalogvollständigkeit und Template-Markierung.
