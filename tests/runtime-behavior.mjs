import fs from 'node:fs'
import vm from 'node:vm'
import assert from 'node:assert/strict'
import {fileURLToPath} from 'node:url'

const l10nPath = fileURLToPath(new URL('../js/shared/l10n.js', import.meta.url))
const appPath = fileURLToPath(new URL('../js/app.js', import.meta.url))
const l10nSource = fs.readFileSync(l10nPath, 'utf8')
const appSource = fs.readFileSync(appPath, 'utf8')
const enCatalog = JSON.parse(fs.readFileSync(new URL('../l10n/en.json', import.meta.url), 'utf8')).translations

function makeEl(id) {
    return { id, textContent: '', innerHTML: '', attrs: {}, setAttribute(n, v) { this.attrs[n] = String(v) }, getAttribute(n) { return n in this.attrs ? this.attrs[n] : null }, addEventListener() {} }
}

function run(locale, withTranslations) {
    const elements = { 'flz-dpa-app': makeEl('flz-dpa-app'), 'flz-dpa-status': makeEl('flz-dpa-status') }
    const window = {}
    if (withTranslations) {
        window.t = (app, key) => (app === 'flz_dpa' && enCatalog[key]) ? enCatalog[key] : key
    }
    const context = {
        window,
        document: {
            documentElement: { dataset: { locale }, lang: locale.split(/[-_]/)[0] },
            getElementById: id => elements[id] ?? null,
        },
        Intl,
        Date,
        console,
    }
    vm.runInNewContext(l10nSource, context, { filename: l10nPath })
    vm.runInNewContext(appSource, context, { filename: appPath })
    return elements['flz-dpa-status'].textContent
}

const english = run('en-GB', true)
assert.ok(english.includes('case API connected'), `en-Render muss den en-Katalogtext liefern, got: ${english}`)
const german = run('de-DE', false)
assert.ok(german.includes('Fall-API angebunden'), `de-Render muss den deutschen Quelltext liefern, got: ${german}`)
console.log('runtime-behavior: OK')
