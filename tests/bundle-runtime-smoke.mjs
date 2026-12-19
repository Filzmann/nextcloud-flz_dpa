import fs from 'node:fs'
import vm from 'node:vm'
import assert from 'node:assert/strict'
import {fileURLToPath} from 'node:url'

// Laufzeitnachweis für das app-lokale Kategorie-A-Browser-Bundle (js/shared):
// Jede Bundle-Datei wird mindestens einmal ausgeführt; das Bundle selbst wird
// im flz_shared-Repo getestet, hier zählt nur die Ausführung je Datei.
const bundleDir = new URL('../js/shared/', import.meta.url)
const lock = JSON.parse(fs.readFileSync(new URL('flz-shared.lock.json', bundleDir), 'utf8'))
assert.equal(lock.app_id, 'flz_dpa')
assert.equal(lock.browser_global, 'window.OCA.FlzDpa.Shared')

const files = fs.readdirSync(bundleDir).filter(f => f.endsWith('.js')).sort()
assert.deepEqual(files, ['api-client.js', 'app-shell.js', 'components.js', 'l10n.js', 'model.js', 'overlay.js', 'pdfjs-loader.js', 'repository.js', 'tabs.js', 'ui.js'], `Bundle-Dateiliste weicht ab: ${files.join(',')}`)

const window = {}
window.window = window
window.OC = {
    generateUrl: path => `/index.php${path}`,
    requestToken: 'dpa-smoke-token',
    linkTo: (app, path) => `/apps/${app}/${path}`,
}
window.fetch = async () => ({ ok: true, status: 200, text: async () => '{}' })
const context = vm.createContext({
    window,
    document: {
        documentElement: { dataset: { locale: 'de_DE' }, lang: 'de' },
        getElementById: () => null,
        createElement: () => ({ style: {}, setAttribute() {}, appendChild() {} }),
        querySelectorAll: () => [],
        addEventListener() {},
        head: { appendChild() {} },
    },
    OC: window.OC,
    Intl,
    Date,
    console,
})

for (const file of files) {
    const path = fileURLToPath(new URL(file, bundleDir))
    vm.runInContext(fs.readFileSync(path, 'utf8'), context, { filename: path })
}

const shared = window.OCA?.FlzDpa?.Shared
assert.ok(shared?.api?.ApiClient, 'shared.api.ApiClient fehlt')
assert.ok(shared?.models?.Model, 'shared.models.Model fehlt')
assert.ok(shared?.repositories?.Repository, 'shared.repositories.Repository fehlt')
assert.ok(shared?.ui?.Notice && shared?.ui?.Overlay, 'shared.ui.Primitives fehlen')
assert.equal(typeof shared?.l10n?.t, 'function', 'shared.l10n.t fehlt')
assert.ok(!('LocalBase' in window), 'Bundle darf kein window.LocalBase erzeugen')

console.log('flz_dpa shared bundle runtime smoke passed')
