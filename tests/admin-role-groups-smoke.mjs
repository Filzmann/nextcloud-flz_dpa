import assert from 'node:assert/strict'

// Smoke fuer js/admin-role-groups.js: Formular-Submit sammelt die fuenf Rollen-Gruppen-IDs,
// sendet sie als JSON POST mit CSRF-Token an /api/admin/role-groups, Notice ist aria-live.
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
    return { ok: true, json: async () => ({ roleGroups: { dpa: 'dpa-members', br: 'br-members', gf: 'gf-members', dpo: '', eb: '' } }) }
}

el('flz-dpa-role-group-dpa').value = 'dpa-members'
el('flz-dpa-role-group-br').value = 'br-members'
el('flz-dpa-role-group-gf').value = 'gf-members'
el('flz-dpa-role-group-dpo').value = '  '
el('flz-dpa-role-group-eb').value = 'eb-members'

await import('../js/admin-role-groups.js?admin-role-groups-smoke')

const form = el('flz-dpa-role-groups-form')
const notice = el('flz-dpa-role-groups-notice')
assert.ok(listeners.get('flz-dpa-role-groups-form:submit'), 'Submit-Listener registriert')

let prevented = false
await listeners.get('flz-dpa-role-groups-form:submit')({ preventDefault: () => { prevented = true } })
assert.equal(prevented, true, 'Default-Submit wird unterdrückt')
assert.equal(requests[0].url, '/nextcloud/apps/flz_dpa/api/admin/role-groups')
assert.equal(requests[0].options.method, 'POST')
assert.equal(requests[0].options.headers.requesttoken, 'admin-csrf-token')
assert.deepEqual(JSON.parse(requests[0].options.body), { groups: { dpa: 'dpa-members', br: 'br-members', gf: 'gf-members', dpo: '', eb: 'eb-members' } })
assert.match(notice.textContent, /gespeichert/)

// Fehlerpfad: HTTP-Fehler landet als Meldung im aria-live-Notice, ohne Exception-Leak.
globalThis.fetch = async () => ({ ok: false, json: async () => ({ error: 'Keine Berechtigung.' }) })
await listeners.get('flz-dpa-role-groups-form:submit')({ preventDefault: () => {} })
assert.equal(notice.textContent, 'Keine Berechtigung.')

console.log('admin-role-groups-smoke: OK')
