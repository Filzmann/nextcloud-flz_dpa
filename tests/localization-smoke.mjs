import { readFileSync } from 'node:fs'
import { fileURLToPath } from 'node:url'
import { runInNewContext } from 'node:vm'

const l10nUrl = new URL('../js/shared/l10n.js', import.meta.url)
const source = readFileSync(l10nUrl, 'utf8')
if (!source.includes("const appId = 'flz_dpa';") || !source.includes('window.FlzDpa.l10n = l10n;')) {
    throw new Error('Das gebündelte shared/l10n.js ersetzt App-ID und App-Global nicht app-spezifisch.')
}

function load(locale, withTranslations) {
    const window = {}
    if (withTranslations) {
        const catalog = JSON.parse(readFileSync(new URL('../l10n/en.json', import.meta.url), 'utf8')).translations
        window.t = (app, key) => (app === 'flz_dpa' && catalog[key]) ? catalog[key] : key
    }
    const context = {
        window,
        document: { documentElement: { dataset: locale === undefined ? {} : { locale }, lang: locale === undefined ? '' : locale.split(/[-_]/)[0] } },
        Intl,
        Date,
    }
    runInNewContext(source, context, { filename: fileURLToPath(l10nUrl) })
    if (window.OCA?.FlzDpa?.Shared?.l10n !== window.FlzDpa.l10n) {
        throw new Error('Das gebündelte shared/l10n.js exportiert window.OCA.FlzDpa.Shared.l10n und window.FlzDpa.l10n nicht als dasselbe Objekt.')
    }
    return window.FlzDpa.l10n
}

const english = load('en-GB', true)
if (english.locale !== 'en-GB') throw new Error('Aktive Nextcloud-Locale wird nicht übernommen.')
if (english.t('DPA-Fallsteuerung') !== 'DPA case management') throw new Error('window.t-Adapter liefert nicht den en-Katalog.')
if (english.t('Unbekannter Quelltext') !== 'Unbekannter Quelltext') throw new Error('Fallback ohne Katalogeintrag muss den deutschen Quelltext liefern.')
if (english.date(new Date('2026-12-31T12:00:00Z'), { day: '2-digit', month: '2-digit', year: 'numeric', timeZone: 'UTC' }) !== '31/12/2026') throw new Error('Englisches Datumsformat folgt nicht der aktiven Locale.')
if (english.n('Ein Fall', 'Viele Fälle', 1) !== 'Ein Fall' || english.n('Ein Fall', 'Viele Fälle', 3) !== 'Viele Fälle') throw new Error('Plural-Fallback ohne window.n fehlt.')

const german = load('de-DE', false)
if (german.locale !== 'de-DE') throw new Error('Deutsche Locale wird nicht übernommen.')
if (german.t('DPA-Fallsteuerung') !== 'DPA-Fallsteuerung') throw new Error('Ohne window.t muss der deutsche Quelltext als Fallback dienen.')
if (german.date(new Date('2026-12-31T12:00:00Z'), { day: '2-digit', month: '2-digit', year: 'numeric', timeZone: 'UTC' }) !== '31.12.2026') throw new Error('Deutsches Datumsformat folgt nicht der aktiven Locale.')
if (german.time(new Date('2026-03-29T01:30:00Z'), { timeZone: 'Europe/Berlin' }) !== '03:30') throw new Error('Localezeit berücksichtigt Zeitzone oder Zeitumstellung nicht.')
if (german.lower('ÄPFEL') !== 'äpfel') throw new Error('Localeabhängige Suchnormalisierung fehlt.')

const underscore = load('de_DE', false)
if (underscore.locale !== 'de-DE') throw new Error('Nextcloud-Locale de_DE wird nicht normalisiert.')
const invalid = load('not_a_locale!', false)
if (invalid.locale !== 'de-DE') throw new Error('Ungültige Locale muss auf den fachlichen Fallback de-DE zurückfallen.')
const fallback = load(undefined, false)
if (fallback.locale !== 'de-DE') throw new Error('Ohne Locale-Attribut muss de-DE als fachlicher Fallback greifen.')

console.log('localization-smoke: OK')
