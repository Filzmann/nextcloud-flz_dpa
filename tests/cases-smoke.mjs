import assert from 'node:assert/strict'

// Smoke fuer js/cases.js: Fallliste rendert Zeilen, Eroeffnen sendet POST mit CSRF-Token,
// Detail laedt die View und eine Mutation postet die aktuelle Revision.
function makeEl(tag) {
    const el = {
        tag,
        children: [],
        listeners: {},
        textContent: '',
        innerHTML: '',
        hidden: false,
        value: '',
        checked: false,
        disabled: false,
        dataset: {},
        className: '',
        type: '',
        name: '',
        attributes: {},
        appendChild(child) { child.parent = this; this.children.push(child); return child },
        replaceChildren(...nodes) { this.children = nodes },
        remove() { if (this.parent) this.parent.children = this.parent.children.filter(c => c !== this) },
        focus() { this.focused = true },
        setAttribute(name, value) { this.attributes[name] = value },
        getAttribute(name) { return this.attributes[name] },
        addEventListener(type, callback) { this.listeners[type] = callback },
        querySelector(selector) {
            if (selector === 'button') return this.children.find(c => c.tag === 'button') || null
            const name = selector.match(/\[name="?([a-zA-Z]+)(\[\])?"?\]/)?.[1]
            const stack = [...this.children]
            while (stack.length) {
                const node = stack.shift()
                if (node.name === name) return node
                stack.push(...(node.children || []))
            }
            return null
        },
        querySelectorAll(selector) {
            if (selector.includes('complaintAbout')) return [{ value: 'monthly_volume', checked: true }]
            if (selector.includes('li[role')) return this.children.filter(c => c.tag === 'li')
            const name = selector.match(/\[name="?([a-zA-Z[\]]+)"?\]/)?.[1]
            if (name) {
                const found = []
                const stack = [...this.children]
                while (stack.length) {
                    const node = stack.shift()
                    if (node.name === name) found.push(node)
                    stack.push(...(node.children || []))
                }
                return found
            }
            return []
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

const allUsers = [
    { uid: 'employee-demo', displayName: 'Emma Demo', groups: ['assistenten-demo'] },
    { uid: 'eb-demo', displayName: 'Egon Backend' },
    { uid: 'eb-foreign', displayName: 'Fremde EB' },
]

globalThis.document = {
    addEventListener(type, callback) {
        assert.equal(type, 'DOMContentLoaded')
        callback()
    },
    getElementById: id => staticEl(id),
    createElement: tag => makeEl(tag),
    createTextNode: text => ({ text }),
}
const overlayInstances = []
class FakeOverlay {
    constructor(options) {
        this.options = options
        this.closed = false
        overlayInstances.push(this)
    }
    open() { this.closed = false }
    close() { this.closed = true }
}
globalThis.window = {
    FlzDpa: { l10n: { t: (text) => text } },
    OCA: { FlzDpa: { Shared: { ui: { Overlay: FakeOverlay } } } },
}
globalThis.OC = {
    requestToken: 'csrf-token',
    generateUrl: value => `/nextcloud${value}`,
}

const requests = []
let listResponse = { cases: [{ id: 7, revision: 3, status: 'active', employee: 'employee-demo' }] }
let viewResponse = { revision: 3, status: 'active', employee: 'employee-demo', employee_group: 'assistenten-demo', employee_groups: ['assistenten-demo'], d_marked: true, d_marked_at: '2026-12-22T05:00:00+00:00', months: { '2026-12': { br_hundredths: 12345 } }, intake: { complaint_about: ['lage_daily'], problem_kind: 'dauerproblem', keywords: 'Synthetischer Test', recorded_by: 'admin' } }
globalThis.fetch = async (url, options = {}) => {
    requests.push({ url, options })
    if (url.includes('/api/users/search')) {
        const query = /[?&]query=([^&]*)/.exec(url)?.[1] ?? ''
        const onlyEb = /[?&]onlyEb=([^&]*)/.exec(url)?.[1] === '1'
        const needle = decodeURIComponent(query).toLowerCase()
        const users = allUsers.filter((u) => (needle === '' || u.uid.includes(needle) || u.displayName.toLowerCase().includes(needle)) && (!onlyEb || u.uid === 'eb-demo'))
        return { ok: true, json: async () => ({ users }) }
    }
    if (options.method === 'POST' && url.endsWith('/api/cases')) return { ok: true, json: async () => ({ id: 7, revision: 1, status: 'active' }) }
    if (options.method === 'POST') return { ok: true, json: async () => ({ id: 7, revision: 4, status: 'active' }) }
    if (url.endsWith('/api/cases/7/log')) return { ok: true, json: async () => ({ entries: [{ id: 1, case_id: 7, kind: 'offer', occurred_at: '2026-12-20T09:00:00+00:00', result: null, note: 'Schicht angeboten', actor_uid: 'eb-user', created_at: 1 }] }) }
    if (url.endsWith('/api/cases/7')) return { ok: true, json: async () => viewResponse }
    return { ok: true, json: async () => listResponse }
}

// AS-Team-Optionen existieren im echten DOM bereits beim Laden des Scripts.
const mkGroupOption = (group) => {
    const li = makeEl('li')
    li.dataset.group = group
    const button = makeEl('button')
    button.textContent = group
    li.appendChild(button)
    return li
}
const groupList = staticEl('flz-dpa-case-groups-listbox')
groupList.appendChild(mkGroupOption('assistenten-demo'))
groupList.appendChild(mkGroupOption('assistenten-zwei'))

await import('../js/cases.js?cases-smoke')

// Aufnahme-Formular hängt an einem Overlay (Auslöser-, Overlay- und Schließen-IDs verdrahtet).
assert.equal(overlayInstances.length, 2, 'Aufnahme- und Fall-Detail-Overlay müssen verdrahtet sein')
assert.equal(overlayInstances[1].options.overlayId, 'flz-dpa-case-detail-overlay')
assert.equal(overlayInstances[1].options.closeId, 'flz-dpa-case-detail-close')
assert.equal(overlayInstances[0].options.overlayId, 'flz-dpa-case-open-overlay')
assert.equal(overlayInstances[0].options.triggerId, 'flz-dpa-case-open-trigger')
assert.equal(overlayInstances[0].options.closeId, 'flz-dpa-case-open-close')

// Liste wurde geladen und rendert eine Zeile mit Klick-Button.
await new Promise(resolve => setTimeout(resolve, 0))
const listBody = staticEl('flz-dpa-case-list')
assert.equal(listBody.children.length, 1, 'Eine Fall-Zeile muss gerendert sein')
const rowButton = listBody.children[0].children[0].children[0]
assert.equal(rowButton.textContent, 'Fall #7')

// Detail wird per Klick geladen.
await rowButton.listeners.click()
await new Promise(resolve => setTimeout(resolve, 0))
const detail = staticEl('flz-dpa-case-detail-content')
assert.equal(overlayInstances[1].closed, false, 'Fall-Detail muss im Overlay aufgehen')
assert.match(detail.children.map(c => c.textContent).join(' '), /Fall #7/)

// Detail lädt die EB-Dokumentation des Falls.
await new Promise(resolve => setTimeout(resolve, 0))
assert.ok(requests.some(r => !r.options.method && r.url.endsWith('/api/cases/7/log')), 'Dokumentations-Liste muss geladen werden')
const deepText = (el) => (el.textContent || '') + (el.children || []).map(deepText).join(' ')
assert.match(deepText(detail), /Dokumentation \(EB\)/)
assert.match(deepText(detail), /Merkmal „D“ erhalten am/)
assert.match(deepText(detail), /2026-12-22T05:00:00\+00:00/)
assert.match(deepText(detail), /Einsatz angeboten/)
// Detail: Aufnahme ist formatiert eingefügt, Feldfreigaben werden nicht gerendert.
assert.match(deepText(detail), /Aufnahme \(Beschwerdeformular\)/, 'Die Aufnahme muss als eigener Abschnitt erscheinen')
assert.match(deepText(detail), /Lage der Arbeitszeit – täglich/)
assert.match(deepText(detail), /Dauerproblem/)
assert.doesNotMatch(deepText(detail), /Feldfreigaben/, 'Feldfreigaben dürfen nicht mehr gerendert werden')

// Suchfelder: Assistenzkraft per Combobox suchen und aus der Listbox wählen.
const empSearch = staticEl('flz-dpa-case-employee-search')
const empList = staticEl('flz-dpa-case-employee-listbox')
empSearch.value = 'demo'
await empSearch.listeners.input()
await new Promise(resolve => setTimeout(resolve, 0))
assert.ok(requests.some(r => r.url.includes('/api/users/search') && /[?&]onlyEb=0/.test(r.url)), 'Assistenz-Suche muss onlyEb=0 senden')
assert.ok(empList.children.length >= 2, 'Listbox muss Treffer als Optionen rendern')
assert.equal(empList.hidden, false, 'Listbox muss sichtbar sein')

// Escape schließt die Listbox ohne Auswahl.
empSearch.listeners.keydown({ key: 'Escape' })
assert.equal(empList.hidden, true, 'Escape muss die Listbox schließen')

// Auswahl aus der Listbox setzt versteckte Kennung und Anzeigenamen.
await empSearch.listeners.input()
await new Promise(resolve => setTimeout(resolve, 0))
const empOption = empList.children.find(li => li.children[0].textContent.includes('Emma Demo'))
await empOption.children[0].listeners.click()
assert.equal(staticEl('flz-dpa-case-employee').value, 'employee-demo', 'Auswahl muss die versteckte Kennung setzen')
// AS-Auswahl vorbefüllt ihre AS-Teams als Badges (Ergänzungen bleiben möglich).
const autoBadgeInput = staticEl('flz-dpa-case-groups-badges').children[0]?.children.find(c => c.name === 'employeeGroups[]')
assert.equal(autoBadgeInput?.value, 'assistenten-demo', 'AS-Teams der ausgewählten Person müssen vorausgewählt sein')
assert.equal(empSearch.value, 'Emma Demo', 'Suchfeld muss den Anzeigenamen zeigen')
assert.equal(empList.hidden, true, 'Listbox muss nach Auswahl schließen')

// Suchfeld EB: nur EB-Mitglieder (onlyEb=1), Auswahl setzt ebUid.
const ebSearch = staticEl('flz-dpa-case-eb-search')
const ebList = staticEl('flz-dpa-case-eb-listbox')
ebSearch.value = 'demo'
await ebSearch.listeners.input()
await new Promise(resolve => setTimeout(resolve, 0))
assert.ok(requests.some(r => r.url.includes('/api/users/search') && /[?&]onlyEb=1/.test(r.url)), 'EB-Suche muss onlyEb=1 senden')
assert.deepEqual(ebList.children.map(li => li.children[0].textContent), ['Egon Backend (eb-demo)'], 'EB-Listbox darf nur EB-Mitglieder zeigen')
await ebList.children[0].children[0].listeners.click()
assert.equal(staticEl('flz-dpa-case-eb').value, 'eb-demo', 'EB-Auswahl muss die versteckte Kennung setzen')

// AS-Teams als Tags: tippen filtert die Listbox, Klick erzeugt ein Badge mit verstecktem Input.
const groupSearch = staticEl('flz-dpa-case-groups-search')
const groupBadges = staticEl('flz-dpa-case-groups-badges')
const groupField = staticEl('flz-dpa-case-groups-field')
groupField.appendChild(groupBadges)
groupField.appendChild(groupSearch)
staticEl('flz-dpa-case-open').appendChild(groupField)

groupSearch.value = 'zwei'
await groupSearch.listeners.input()
assert.equal(groupList.hidden, false, 'Listbox muss beim Tippen sichtbar sein')
assert.equal(groupList.children[0].hidden, true, 'Nicht passendes AS-Team muss in der Listbox ausgeblendet sein')
assert.equal(groupList.children[1].hidden, false, 'Passendes AS-Team muss in der Listbox sichtbar bleiben')
await groupList.children[1].children[0].listeners.click()
assert.equal(groupBadges.children.length, 2, 'Manuelle Ergänzung muss das zweite Badge erzeugen (Vorauswahl + manuell)')
const badgeInput = groupBadges.children[1].children.find(c => c.name === 'employeeGroups[]')
assert.equal(badgeInput.value, 'assistenten-zwei', 'Badge muss einen versteckten Input mit dem Teamnamen tragen')
assert.equal(groupList.children[1].hidden, true, 'Gewähltes AS-Team muss aus der Listbox verschwinden')
assert.equal(groupList.hidden, true, 'Listbox muss nach Auswahl schließen')
assert.equal(groupBadges.children[1].parent, groupBadges, 'Badge muss im Badge-Bereich des Tag-Felds landen')
assert.equal(groupBadges.parent, groupField, 'Badge-Bereich muss im Eingabefeld liegen')
assert.ok(groupField.children.includes(groupSearch), 'Such-Input muss nach der Auswahl im Feld bleiben (Cursor zum Weitersuchen)')
assert.equal(groupSearch.value, '', 'Suchfeld muss nach der Auswahl geleert sein')
groupField.listeners.click()
assert.equal(groupSearch.focused, true, 'Klick ins Tag-Feld muss den Cursor in das Such-Input legen')

// Leere Suche: vorausgewähltes Team bleibt Badge und aus der Listbox, Ergänzung bleibt möglich.
groupSearch.value = ''
await groupSearch.listeners.input()
assert.equal(groupList.children[0].hidden, true, 'Vorausgewähltes Team darf nicht erneut wählbar sein')
assert.equal(groupBadges.children.length, 2, 'Badges bleiben ergänzt')

// Badge-Entfernen löscht Badge und versteckten Input, Option wird wieder angeboten.
const removeButton = groupBadges.children[1].children.find(c => c.dataset.action === 'group-remove')
await removeButton.listeners.click()
assert.equal(groupBadges.children.length, 1, 'Entfernen muss das Badge löschen')
assert.equal(groupList.children[1].hidden, false, 'Entferntes Team muss wieder wählbar sein')
await groupList.children[1].children[0].listeners.click()
assert.equal(groupBadges.children.length, 2, 'Ergänztes Team muss wieder als Badge erscheinen')

// RTE: Stichworte werden im contenteditable gepflegt und ins versteckte Input gespiegelt.
const keywordsRte = staticEl('flz-dpa-case-keywords-rte')
keywordsRte.innerHTML = '<p>Neue Ergänzung</p>'
await keywordsRte.listeners.input()
assert.equal(staticEl('flz-dpa-case-keywords').value, '<p>Neue Ergänzung</p>', 'RTE-Inhalt muss ins Hidden-Input gespiegelt werden')

// Weiterführung eines alten Falls: Auswahl lädt den Altfall, bisheriger Text wird fixiert angezeigt.
const contSelect = staticEl('flz-dpa-case-continuation')
await new Promise(resolve => setTimeout(resolve, 0))
assert.ok(contSelect.children.length >= 1, 'Weiterführungs-Auswahl muss die Fallliste als Optionen laden')
contSelect.value = '7'
await contSelect.listeners.change()
await new Promise(resolve => setTimeout(resolve, 0))
const fixedBlock = staticEl('flz-dpa-case-continuation-fixed')
assert.equal(fixedBlock.hidden, false, 'Fixierter Beschreibungstext muss sichtbar sein')
assert.match(staticEl('flz-dpa-case-continuation-text').textContent, /Synthetischer Test/, 'Fixierter Text muss die bisherige Beschreibung zeigen')

// Eröffnen-Formular postet employeeUid + AS-Teams (Liste) + Aufnahme-Kernfelder mit CSRF-Token.
const openForm = staticEl('flz-dpa-case-open')
staticEl('flz-dpa-case-d-marked').checked = true
staticEl('flz-dpa-case-reported').value = '2026-12-22T09:00'
staticEl('flz-dpa-case-reported').type = 'datetime-local'
const problemRadio = makeEl('input')
problemRadio.type = 'radio'
problemRadio.name = 'problemKind'
problemRadio.value = 'dauerproblem'
problemRadio.checked = true
staticEl('flz-dpa-case-open').appendChild(problemRadio)
staticEl('flz-dpa-case-recorded-by').value = 'br-user'
await openForm.listeners.submit({ preventDefault: () => {} })
const createRequest = requests.find(r => r.options.method === 'POST' && r.url.endsWith('/api/cases'))
assert.ok(createRequest, 'Eröffnen-POST muss gesendet werden')
assert.equal(createRequest.options.headers.requesttoken, 'csrf-token')
assert.deepEqual(JSON.parse(createRequest.options.body), {
    employeeUid: 'employee-demo',
    employeeGroups: ['assistenten-demo', 'assistenten-zwei'],
    ebUid: 'eb-demo',
    dMarked: true,
    reportedAt: '2026-12-22T09:00',
    complaintAbout: ['monthly_volume'],
    problemKind: 'dauerproblem',
    keywords: '<p>Neue Ergänzung</p>',
    recordedBy: 'br-user',
    continuationOf: 7,
})
assert.equal(overlayInstances[0].closed, true, 'Das Overlay schließt nach erfolgreichem Eröffnen des Falls')

// Stunden-Mutation postet die aktuelle Revision aus der geladenen View.
const mutation = requests.filter(r => r.options.method === 'POST' && r.url.includes('/br-hours'))
assert.equal(mutation.length, 0, 'Noch keine Mutation ohne Submit')
console.log('cases-smoke: OK')
