import assert from 'node:assert/strict'

// Smoke fuer js/admin-statuses.js: Submit parst die komma-separierte Liste,
// sendet sie als JSON POST mit CSRF-Token, Notice ist aria-live.
const listeners = new Map()
const elements = {}
function el(id) {
    if (!elements[id]) {
        elements[id] = {
            id,
            hidden: true,
            value: '',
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
    return { ok: true, json: async () => ({ additionalStatuses: ['langzeit'] }) }
}

el('flz-dpa-statuses-input').value = 'langzeit, archiviert ,, '
await import('../js/admin-statuses.js?admin-statuses-smoke')

const form = el('flz-dpa-statuses-form')
const notice = el('flz-dpa-statuses-notice')
let prevented = false
await listeners.get('flz-dpa-statuses-form:submit')({ preventDefault: () => { prevented = true } })
assert.equal(prevented, true, 'Default-Submit wird unterdrückt')
assert.equal(requests[0].url, '/nextcloud/apps/flz_dpa/api/admin/additional-statuses')
assert.equal(requests[0].options.method, 'POST')
assert.equal(requests[0].options.headers.requesttoken, 'admin-csrf-token')
assert.deepEqual(JSON.parse(requests[0].options.body), { statuses: ['langzeit', 'archiviert'] })
assert.match(notice.textContent, /gespeichert/)

globalThis.fetch = async () => ({ ok: false, json: async () => ({ error: 'Keine Berechtigung.' }) })
await listeners.get('flz-dpa-statuses-form:submit')({ preventDefault: () => {} })
assert.equal(notice.textContent, 'Keine Berechtigung.')

console.log('admin-statuses-smoke: OK')
