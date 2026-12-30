import assert from 'node:assert/strict'

// Smoke fuer js/cases.js: Fallliste rendert Zeilen, Eroeffnen sendet POST mit CSRF-Token,
// Detail laedt die View und eine Mutation postet die aktuelle Revision.
function makeEl(tag) {
    const el = {
        tag,
        children: [],
        listeners: {},
        textContent: '',
        hidden: false,
        value: '',
        checked: false,
        disabled: false,
        dataset: {},
        className: '',
        type: '',
        name: '',
        appendChild(child) { this.children.push(child); return child },
        addEventListener(type, callback) { this.listeners[type] = callback },
        querySelector(selector) {
            const name = selector.match(/\[name=([a-z]+)\]/)?.[1]
            const stack = [...this.children]
            while (stack.length) {
                const node = stack.shift()
                if (node.name === name) return node
                stack.push(...(node.children || []))
            }
            return null
        },
        scrollIntoView() {},
        reset() {},
    }
    return el
}

const staticIds = {}
function staticEl(id) {
    if (!staticIds[id]) staticIds[id] = makeEl('div')
    return staticIds[id]
}
staticEl('flz-dpa-cases').dataset.party = 'br'

globalThis.document = {
    addEventListener(type, callback) {
        assert.equal(type, 'DOMContentLoaded')
        callback()
    },
    getElementById: id => staticEl(id),
    createElement: tag => makeEl(tag),
    createTextNode: text => ({ text }),
}
globalThis.window = { FlzDpa: { l10n: { t: (text) => text } } }
globalThis.OC = {
    requestToken: 'csrf-token',
    generateUrl: value => `/nextcloud${value}`,
}

const requests = []
let listResponse = { cases: [{ id: 7, revision: 3, status: 'active', employee: 'employee-demo' }] }
let viewResponse = { revision: 3, status: 'active', employee: 'employee-demo', months: { '2026-12': { br_hundredths: 12345 } } }
globalThis.fetch = async (url, options = {}) => {
    requests.push({ url, options })
    if (options.method === 'POST' && url.endsWith('/api/cases')) return { ok: true, json: async () => ({ id: 7, revision: 1, status: 'active' }) }
    if (options.method === 'POST') return { ok: true, json: async () => ({ id: 7, revision: 4, status: 'active' }) }
    if (url.endsWith('/api/cases/7/log')) return { ok: true, json: async () => ({ entries: [{ id: 1, case_id: 7, kind: 'offer', occurred_at: '2026-12-20T09:00:00+00:00', result: null, note: 'Schicht angeboten', actor_uid: 'eb-user', created_at: 1 }] }) }
    if (url.endsWith('/api/cases/7')) return { ok: true, json: async () => viewResponse }
    return { ok: true, json: async () => listResponse }
}

await import('../js/cases.js?cases-smoke')

// Liste wurde geladen und rendert eine Zeile mit Klick-Button.
await new Promise(resolve => setTimeout(resolve, 0))
const listBody = staticEl('flz-dpa-case-list')
assert.equal(listBody.children.length, 1, 'Eine Fall-Zeile muss gerendert sein')
const rowButton = listBody.children[0].children[0].children[0]
assert.equal(rowButton.textContent, 'Fall #7')

// Detail wird per Klick geladen.
await rowButton.listeners.click()
await new Promise(resolve => setTimeout(resolve, 0))
const detail = staticEl('flz-dpa-case-detail')
assert.equal(detail.hidden, false, 'Detail muss sichtbar sein')
assert.match(detail.children.map(c => c.textContent).join(' '), /Fall #7/)

// Detail lädt die EB-Dokumentation des Falls.
await new Promise(resolve => setTimeout(resolve, 0))
assert.ok(requests.some(r => !r.options.method && r.url.endsWith('/api/cases/7/log')), 'Dokumentations-Liste muss geladen werden')
const deepText = (el) => (el.textContent || '') + (el.children || []).map(deepText).join(' ')
assert.match(deepText(detail), /Dokumentation \(EB\)/)
assert.match(deepText(detail), /Einsatz angeboten/)

// Eröffnen-Formular postet employeeUid + reportedAt mit CSRF-Token.
const openForm = staticEl('flz-dpa-case-open')
staticEl('flz-dpa-case-employee').value = 'employee-demo'
staticEl('flz-dpa-case-group').value = 'assistenten-demo'
staticEl('flz-dpa-case-eb').value = 'eb-demo'
staticEl('flz-dpa-case-d-marked').checked = true
staticEl('flz-dpa-case-reported').value = ''
await openForm.listeners.submit({ preventDefault: () => {} })
const createRequest = requests.find(r => r.options.method === 'POST' && r.url.endsWith('/api/cases'))
assert.ok(createRequest, 'Eröffnen-POST muss gesendet werden')
assert.equal(createRequest.options.headers.requesttoken, 'csrf-token')
assert.deepEqual(JSON.parse(createRequest.options.body), { employeeUid: 'employee-demo', employeeGroup: 'assistenten-demo', ebUid: 'eb-demo', dMarked: true, reportedAt: null })

// Stunden-Mutation postet die aktuelle Revision aus der geladenen View.
const mutation = requests.filter(r => r.options.method === 'POST' && r.url.includes('br-hours'))
assert.equal(mutation.length, 0, 'Noch keine Mutation ohne Submit')

// Mutation-Submit (BR-Stunden-Formular) postet Revision + Feldwerte.
const detailForms = detail.children.filter((c) => c.listeners && c.listeners.submit)
assert.ok(detailForms.length > 0, 'Detail enthaelt Absende-Formulare')
const hoursFormEl = detailForms.find((f) => f.children.some((c) => (c.children || []).some((p) => (p.children || []).some((l) => (l.children || []).some((i) => i.name === 'hundredths')))))
assert.ok(hoursFormEl, 'Stunden-Formular muss vorhanden sein')
const setField = (form, name, value) => {
    const input = form.querySelector(`[name=${name}]`)
    if (input) input.value = value
}
setField(hoursFormEl, 'month', '2026-12')
setField(hoursFormEl, 'hundredths', '500')
const beforeSubmit = requests.length
await hoursFormEl.listeners.submit({ preventDefault: () => {} })
await new Promise(resolve => setTimeout(resolve, 0))
const hoursPost = requests.slice(beforeSubmit).find(r => r.options.method === 'POST' && r.url.includes('br-hours'))
assert.ok(hoursPost, 'Stunden-Mutation muss gesendet werden')
assert.deepEqual(JSON.parse(hoursPost.options.body), { revision: 3, month: '2026-12', hundredths: 500 })

// Fehlerpfad der Mutation: Notice mit Server-Fehlermeldung.
globalThis.fetch = async (url, options = {}) => {
    if (options.method === 'POST') return { ok: false, json: async () => ({ error: 'Revision ueberholt.' }) }
    if (url.endsWith('/api/cases/7/log')) return { ok: true, json: async () => ({ entries: [] }) }
    if (url.endsWith('/api/cases/7')) return { ok: true, json: async () => viewResponse }
    return { ok: true, json: async () => listResponse }
}
await hoursFormEl.listeners.submit({ preventDefault: () => {} })
await new Promise(resolve => setTimeout(resolve, 10))
assert.match(staticEl('flz-dpa-cases-notice').textContent, /ueberholt/)

console.log('cases-smoke: OK')
