import assert from 'node:assert/strict'

// Smoke fuer js/admin-demo.js: DOM-Events, Confirm-Checkbox schaltet Buttons frei,
// Requests senden confirmed:true mit CSRF-Token, Status ist aria-live.
const listeners = new Map()
const elements = {}
function el(id) {
    if (!elements[id]) {
        elements[id] = {
            id,
            hidden: true,
            disabled: true,
            checked: false,
            textContent: '',
            addEventListener(type, callback) { listeners.set(`${id}:${type}`, callback) },
        }
    }
    return elements[id]
}

globalThis.document = {
    addEventListener(type, callback) {
        assert.equal(type, 'DOMContentLoaded')
        callback()
    },
    getElementById: id => el(id),
}
globalThis.window = { FlzDpa: { l10n: { t: (text) => text } } }
globalThis.OC = {
    requestToken: 'admin-csrf-token',
    generateUrl: value => `/nextcloud${value}`,
}

const requests = []
globalThis.fetch = async (url, options) => {
    requests.push({ url, options })
    return { ok: true, json: async () => ({ result: { cases: [1, 2], deletedCases: 2 } }) }
}

await import('../js/admin-demo.js?admin-demo-smoke')

const confirmInstall = el('flz-dpa-demo-confirm')
const installButton = el('flz-dpa-demo-install')
const confirmCleanup = el('flz-dpa-demo-cleanup-confirm')
const cleanupButton = el('flz-dpa-demo-cleanup')
const notice = el('flz-dpa-demo-notice')
const status = el('flz-dpa-demo-status')

assert.equal(installButton.disabled, true, 'Install-Button ist ohne Bestätigung deaktiviert')
assert.equal(cleanupButton.disabled, true, 'Cleanup-Button ist ohne Bestätigung deaktiviert')
confirmInstall.checked = true
await listeners.get('flz-dpa-demo-confirm:change')()
assert.equal(installButton.disabled, false, 'Bestätigungs-Checkbox aktiviert den Install-Button')
await listeners.get('flz-dpa-demo-install:click')()
assert.equal(requests[0].url, '/nextcloud/apps/flz_dpa/api/admin/demo-pack/install')
assert.equal(requests[0].options.method, 'POST')
assert.equal(requests[0].options.headers.requesttoken, 'admin-csrf-token')
assert.equal(JSON.parse(requests[0].options.body).confirmed, true)
assert.equal(installButton.disabled, true, 'Button ist nach dem Absenden deaktiviert')
assert.match(notice.textContent, /2 synthetische Demo-DPA-Fälle/)
assert.match(status.textContent, /aktiv/)

confirmCleanup.checked = true
await listeners.get('flz-dpa-demo-cleanup-confirm:change')()
assert.equal(cleanupButton.disabled, false, 'Cleanup-Checkbox aktiviert den Cleanup-Button')
await listeners.get('flz-dpa-demo-cleanup:click')()
assert.equal(requests[1].url, '/nextcloud/apps/flz_dpa/api/admin/demo-pack/cleanup')
assert.equal(JSON.parse(requests[1].options.body).confirmed, true)
assert.match(status.textContent, /nicht aktiv/)

// Fehlerpfad: HTTP-Fehler landet als Meldung im aria-live-Notice, ohne Exception-Leak.
requests.length = 0
globalThis.fetch = async () => ({ ok: false, json: async () => ({ error: 'Keine Berechtigung.' }) })
confirmInstall.checked = true
await listeners.get('flz-dpa-demo-confirm:change')()
await listeners.get('flz-dpa-demo-install:click')()
assert.equal(notice.textContent, 'Keine Berechtigung.')
assert.equal(installButton.disabled, false, 'Button wird nach Fehler wieder freigegeben')

console.log('admin-demo-smoke: OK')
