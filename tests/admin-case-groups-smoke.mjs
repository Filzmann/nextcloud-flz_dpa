import assert from 'node:assert/strict'

// Smoke fuer js/admin-case-groups.js: Submit parst die komma-separierte
// Whitelist, sendet sie als JSON POST mit CSRF-Token an /api/admin/case-groups,
// Notice ist aria-live.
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
    return { ok: true, json: async () => ({ caseGroups: ['assistenten-demo', 'assistenten-zwei'] }) }
}

el('flz-dpa-case-groups-input').value = 'assistenten-demo, assistenten-zwei ,, '
await import('../js/admin-case-groups.js?admin-case-groups-smoke')

const form = el('flz-dpa-case-groups-form')
const notice = el('flz-dpa-case-groups-notice')
let prevented = false
await listeners.get('flz-dpa-case-groups-form:submit')({ preventDefault: () => { prevented = true } })
assert.equal(prevented, true, 'Default-Submit wird unterdrückt')
assert.equal(requests[0].url, '/nextcloud/apps/flz_dpa/api/admin/case-groups')
assert.equal(requests[0].options.method, 'POST')
assert.equal(requests[0].options.headers.requesttoken, 'admin-csrf-token')
assert.deepEqual(JSON.parse(requests[0].options.body), { groups: ['assistenten-demo', 'assistenten-zwei'] })
assert.match(notice.textContent, /gespeichert/)

globalThis.fetch = async () => ({ ok: false, json: async () => ({ error: 'Keine Berechtigung.' }) })
await listeners.get('flz-dpa-case-groups-form:submit')({ preventDefault: () => {} })
assert.equal(notice.textContent, 'Keine Berechtigung.')

console.log('admin-case-groups-smoke: OK')
