import assert from 'node:assert/strict'

// Smoke fuer js/admin-extension.js: Submit sendet den Stichtag als JSON POST
// mit CSRF-Token, Notice ist aria-live.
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
    return { ok: true, json: async () => ({ extensionCutoffDay: 20 }) }
}

el('flz-dpa-extension-input').value = '20'
await import('../js/admin-extension.js?admin-extension-smoke')

const form = el('flz-dpa-extension-form')
const input = el('flz-dpa-extension-input')
const notice = el('flz-dpa-extension-notice')
let prevented = false
await listeners.get('flz-dpa-extension-form:submit')({ preventDefault: () => { prevented = true } })
assert.equal(prevented, true, 'Default-Submit wird unterdrückt')
assert.equal(requests[0].url, '/nextcloud/apps/flz_dpa/api/admin/extension-cutoff-day')
assert.equal(requests[0].options.method, 'POST')
assert.equal(requests[0].options.headers.requesttoken, 'admin-csrf-token')
assert.deepEqual(JSON.parse(requests[0].options.body), { day: 20 })
assert.equal(input.value, '20', 'Antwort-Stichtag wird ins Feld übernommen')
assert.match(notice.textContent, /gespeichert/)

globalThis.fetch = async () => ({ ok: false, json: async () => ({ error: 'Der Stichtag muss zwischen 1 und 28 liegen.' }) })
await listeners.get('flz-dpa-extension-form:submit')({ preventDefault: () => {} })
assert.equal(notice.textContent, 'Der Stichtag muss zwischen 1 und 28 liegen.')

// Vergleichsformular (zweites DOMContentLoaded im selben Skript).
el('flz-dpa-comparison-input').value = '6'
const comparisonRequests = []
globalThis.fetch = async (url, options) => {
    comparisonRequests.push({ url, options })
    return { ok: true, json: async () => ({ comparisonMonths: 6 }) }
}
const comparisonForm = el('flz-dpa-comparison-form')
const comparisonInput = el('flz-dpa-comparison-input')
const comparisonNotice = el('flz-dpa-comparison-notice')
let comparisonPrevented = false
await listeners.get('flz-dpa-comparison-form:submit')({ preventDefault: () => { comparisonPrevented = true } })
assert.equal(comparisonPrevented, true, 'Default-Submit des Vergleichs wird unterdrückt')
assert.equal(comparisonRequests[0].url, '/nextcloud/apps/flz_dpa/api/admin/comparison-months')
assert.deepEqual(JSON.parse(comparisonRequests[0].options.body), { months: 6 })
assert.equal(comparisonInput.value, '6', 'Antwort-Monatsanzahl wird ins Feld übernommen')
assert.match(comparisonNotice.textContent, /gespeichert/)

globalThis.fetch = async () => ({ ok: false, json: async () => ({ error: 'Die Monatsanzahl muss zwischen 1 und 24 liegen.' }) })
await listeners.get('flz-dpa-comparison-form:submit')({ preventDefault: () => {} })
assert.equal(comparisonNotice.textContent, 'Die Monatsanzahl muss zwischen 1 und 24 liegen.')

console.log('admin-extension-smoke: OK')
