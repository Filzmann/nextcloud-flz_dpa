import assert from 'node:assert/strict'

// Smoke fuer js/cases.js mit Partei 'eb': Detail rendert das
// Dokumentations-Formular (logForm) und dessen Submit postet den Eintrag.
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
        append(...nodes) { this.children.push(...nodes) },
        addEventListener(type, callback) { this.listeners[type] = callback },
        querySelector(selector) {
            const name = selector.match(/\[name=([a-zA-Z]+)]/)?.[1]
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
staticEl('flz-dpa-cases').dataset.party = 'eb'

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
const listResponse = { cases: [{ id: 9, revision: 2, status: 'active', employee: 'employee-eb' }] }
const viewResponse = { revision: 2, status: 'active', employee: 'employee-eb' }
globalThis.fetch = async (url, options = {}) => {
    requests.push({ url, options })
    if (options.method === 'POST') return { ok: true, json: async () => ({ id: 9, revision: 3 }) }
    if (url.endsWith('/api/cases/9/log')) return { ok: true, json: async () => ({ entries: [] }) }
    if (url.endsWith('/api/cases/9')) return { ok: true, json: async () => viewResponse }
    return { ok: true, json: async () => listResponse }
}

await import('../js/cases.js?cases-eb-smoke')

await new Promise(resolve => setTimeout(resolve, 10))
const listBody = staticEl('flz-dpa-case-list')
assert.equal(listBody.children.length, 1, 'Eine Fall-Zeile muss gerendert sein')
await listBody.children[0].children[0].children[0].listeners.click()
await new Promise(resolve => setTimeout(resolve, 10))

const detail = staticEl('flz-dpa-case-detail')
const deepText = (el) => (el.textContent || '') + (el.children || []).map(deepText).join(' ')
assert.match(deepText(detail), /Keine Dokumentationseinträge vorhanden/)

// EB-Detail enthaelt das Dokumentations-Formular (logForm) mit Feldern.
const sections = detail.children.filter((c) => c.tag === 'section')
assert.ok(sections.length > 0, 'Dokumentations-Sektion muss gerendert sein')
const logFormEl = sections.flatMap((s) => s.children).find((c) => c.listeners && c.listeners.submit)
assert.ok(logFormEl, 'EB-Detail enthaelt das Dokumentations-Formular')
logFormEl.querySelector('[name=kind]').value = 'offer'
logFormEl.querySelector('[name=occurredAt]').value = '2026-12-20'
logFormEl.querySelector('[name=result]').value = 'team'
logFormEl.querySelector('[name=note]').value = 'Schicht angeboten'
const beforeSubmit = requests.length
await logFormEl.listeners.submit({ preventDefault: () => {} })
await new Promise(resolve => setTimeout(resolve, 10))
const logPost = requests.slice(beforeSubmit).find(r => r.options.method === 'POST' && r.url.includes('/log'))
assert.ok(logPost, 'Dokumentationseintrag muss gesendet werden')
assert.deepEqual(JSON.parse(logPost.options.body), { kind: 'offer', occurredAt: '2026-12-20', result: 'team', note: 'Schicht angeboten' })
assert.equal(logPost.options.headers.requesttoken, 'csrf-token')

console.log('cases-eb-smoke: OK')
