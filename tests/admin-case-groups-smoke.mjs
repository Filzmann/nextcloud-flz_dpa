import assert from 'node:assert/strict'

// Smoke fuer js/admin-case-groups.js: Tag-Feld (Combobox + Badges mit hidden
// inputs name="groups[]"); Submit sendet die Badge-Werte als JSON POST mit
// CSRF-Token an /api/admin/case-groups, Notice ist aria-live.
const listeners = new Map()
function makeEl(id, extra = {}) {
    return {
        id,
        hidden: true,
        value: '',
        textContent: '',
        dataset: {},
        children: [],
        addEventListener(type, callback) { listeners.set(`${id}:${type}`, callback) },
        setAttribute(name, value) { this[name] = value },
        querySelector() { return null },
        querySelectorAll() { return [] },
        appendChild(child) { this.children.push(child) },
        remove() {},
        focus() {},
        ...extra,
    }
}

const badgeInputA = { value: 'assistenten-demo', name: 'groups[]' }
const badgeInputB = { value: 'assistenten-zwei', name: 'groups[]' }
const badges = makeEl('flz-dpa-case-groups-badges', {
    querySelectorAll(selector) {
        if (selector === 'input[name="groups[]"]') return [badgeInputA, badgeInputB]
        return []
    },
})
const form = makeEl('flz-dpa-case-groups-form')
const notice = makeEl('flz-dpa-case-groups-notice')
const search = makeEl('flz-dpa-case-groups-search')
const listbox = makeEl('flz-dpa-case-groups-listbox', { querySelectorAll: () => [] })
const field = makeEl('flz-dpa-case-groups-field')

const elements = {
    'flz-dpa-case-groups-form': form,
    'flz-dpa-case-groups-notice': notice,
    'flz-dpa-case-groups-search': search,
    'flz-dpa-case-groups-listbox': listbox,
    'flz-dpa-case-groups-badges': badges,
    'flz-dpa-case-groups-field': field,
}

globalThis.document = {
    addEventListener(type, callback) {
        assert.equal(type, 'DOMContentLoaded')
        callback()
    },
    getElementById: id => elements[id] || null,
    createElement: () => makeEl('created'),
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

await import('../js/admin-case-groups.js?admin-case-groups-smoke')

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
