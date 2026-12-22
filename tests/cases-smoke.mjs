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
    open() { this.closed = false; if (this.options.onOpen) this.options.onOpen() }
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
let listResponse = { cases: [{ id: 7, revision: 3, status: 'active', employee: 'employee-demo' }, { id: 8, revision: 1, status: 'active', employee: 'employee-demo' }], total: 3, limit: 50, offset: 0 }
let viewResponse = {
    revision: 3,
    status: 'active',
    employee: 'employee-demo',
    employee_display_name: 'Emma Demo',
    employee_group: 'assistenten-demo',
    employee_groups: ['assistenten-demo'],
    eb_uid: 'eb-demo',
    eb_display_name: 'Egon Backend',
    reported_at: '2026-12-22T06:00:00+00:00',
    d_marked: true,
    d_marked_at: '2026-12-22T05:00:00+00:00',
    documentation_required: true,
    security: { kind: 'hours', hours_hundredths: 20000 },
    closed_at: null,
    months: {
        '2026-10': { br_hundredths: 10000, gf_hundredths: 8000 },
        '2026-11': { br_hundredths: 12000, gf_hundredths: 8000 },
        '2026-12': { br_hundredths: 12345, br_determined_at: '2026-12-22T06:00:00+01:00' },
    },
    intake: { complaint_about: ['lage_daily'], keywords: 'Synthetischer Test', recorded_by: 'admin', continuation_of: 5 },
    report_br: [{ text: 'Erster BR-Bericht', created_at: '2026-12-21T10:00:00+01:00' }, { text: 'Ergänzung mit Datum', created_at: '2026-12-22T08:00:00+01:00' }],
    report_gf: [{ text: 'GF-Bericht', created_at: '2026-12-21T11:00:00+01:00' }],
    extensions: [{ note: 'Synthetische Verlängerung', actor_uid: 'br-user', created_at: '2026-12-04T09:00:00+00:00', applies_month: '2026-12' }],
}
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
    if (url.endsWith('/api/cases/8')) return { ok: true, json: async () => ({ ...viewResponse }) }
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

// Fallaufnahme: Der Beschwerdezeitpunkt ist default „now" (datetime-local), sobald das Overlay aufgeht.
overlayInstances[0].open()
assert.match(staticEl('flz-dpa-case-reported').value, /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/, 'Beschwerdezeitpunkt muss beim Öffnen des Aufnahme-Overlays auf jetzt vorbefüllt sein')
overlayInstances[0].close()

// Liste wurde geladen und rendert eine Zeile mit Klick-Button.
await new Promise(resolve => setTimeout(resolve, 0))
const listBody = staticEl('flz-dpa-case-list')
assert.equal(listBody.children.length, 2, 'Zwei Fall-Zeilen muessen gerendert sein')
assert.ok(requests.some(r => !r.options.method && r.url.includes('/api/cases?') && r.url.includes('limit=50') && r.url.includes('offset=0')), 'Liste muss paginiert mit limit/offset geladen werden')
const moreWrap = staticEl('flz-dpa-case-more')
assert.equal(moreWrap.hidden, false, 'Bei total > geladen muss der Nachlade-Button sichtbar sein')
const rowButton = listBody.children[0].children[0].children[0]
assert.equal(rowButton.textContent, 'Fall #7')
// Nachladen: naechste Seite per offset, Dubletten werden nicht erneut gerendert.
await staticEl('flz-dpa-case-more-button').listeners.click()
await new Promise(resolve => setTimeout(resolve, 0))
assert.ok(requests.some(r => !r.options.method && r.url.includes('offset=2')), 'Weitere laden muss die naechste Seite per offset anfordern')
assert.equal(listBody.children.length, 2, 'Bereits geladene Faelle duerfen nicht doppelt gerendert werden')
assert.equal(moreWrap.hidden, true, 'Nach der letzten Seite muss der Nachlade-Button verschwinden')

// Detail wird per Klick geladen.
await rowButton.listeners.click()
await new Promise(resolve => setTimeout(resolve, 0))
const detail = staticEl('flz-dpa-case-detail-content')
assert.equal(overlayInstances[1].closed, false, 'Fall-Detail muss im Overlay aufgehen')
// Überschrift: <Fallnummer> - <Name> - <Revision>, D-Icon oben rechts (d_marked gesetzt).
const headingWrap = detail.children.find(c => (c.className || '').includes('flz-dpa-case-heading'))
assert.ok(headingWrap, 'Überschrift-Zeile muss oben stehen')
const headingEl = headingWrap.children.find(c => c.tag === 'h3')
assert.equal(headingEl.textContent, 'Fall #7 - Emma Demo - Revision 3', 'Überschrift muss Fallnummer - Name - Revision sein')
const dBadge = headingWrap.children.find(c => (c.className || '').includes('flz-dpa-d-badge'))
assert.ok(dBadge && dBadge.textContent === 'D', 'D-Icon muss oben rechts erscheinen, wenn das Merkmal gesetzt ist')

// Slideshow: Vorheriger/Nächster Fall als Navigation im Detail.
const navWrap = detail.children.find(c => (c.className || '').includes('flz-dpa-case-nav'))
assert.ok(navWrap, 'Detail muss eine Slideshow-Navigation tragen')
const navButtons = navWrap.children.filter(c => c.tag === 'button')
assert.equal(navButtons.length, 2, 'Vorheriger und nächster Fall als Buttons')
assert.match(navButtons[0].textContent, /Vorheriger Fall/)
assert.match(navButtons[1].textContent, /Nächster Fall/)
assert.equal(navButtons[0].disabled, true, 'Vorheriger Fall ist am Anfang deaktiviert')
assert.equal(navButtons[1].disabled, false, 'Nächster Fall ist mit weiteren Faellen aktiv')
await navButtons[1].listeners.click()
await new Promise(resolve => setTimeout(resolve, 0))
const headingWraps = detail.children.filter(c => (c.className || '').includes('flz-dpa-case-heading'))
assert.equal(headingWraps[headingWraps.length - 1].children.find(c => c.tag === 'h3').textContent, 'Fall #8 - Emma Demo - Revision 3', 'Nächster Fall muss ins Detail geladen werden')
// Zurueck zur ersten Seite des Details fuer die folgenden Asserts.
await rowButton.listeners.click()
await new Promise(resolve => setTimeout(resolve, 0))

// Detail lädt die EB-Dokumentation des Falls.
await new Promise(resolve => setTimeout(resolve, 0))
assert.ok(requests.some(r => !r.options.method && r.url.endsWith('/api/cases/7/log')), 'Dokumentations-Liste muss geladen werden')
const deepText = (el) => (el.textContent || '') + (el.children || []).map(deepText).join(' ')
assert.match(deepText(detail), /Dokumentation \(EB\)/)
assert.match(deepText(detail), /Einsatz angeboten/)
// Hardfacts oben: AS-Teams, EB, DPA seit, Status.
assert.match(deepText(detail), /AS-Teams/)
assert.match(deepText(detail), /assistenten-demo/)
assert.match(deepText(detail), /Zuständige Einsatzbegleitung \(EB\)/)
assert.match(deepText(detail), /Egon Backend/)
assert.match(deepText(detail), /DPA seit/)
assert.match(deepText(detail), /2026-12-22T06:00:00\+00:00/)
// Weitergeführter Fall: Vergleich Absicherung vs. Ø geleistete Stunden (Zahlen + Balken).
assert.match(deepText(detail), /Absicherung vs\. geleistete Stunden/)
assert.match(deepText(detail), /Ø geleistete Stunden pro Monat/)
assert.match(deepText(detail), /200\.00 h/)
assert.match(deepText(detail), /167\.82 h/)
// Detail: Aufnahme ist formatiert eingefügt, Feldfreigaben werden nicht gerendert.
assert.match(deepText(detail), /Aufnahme \(Beschwerdeformular\)/, 'Die Aufnahme muss als eigener Abschnitt erscheinen')
assert.match(deepText(detail), /Lage der Arbeitszeit – täglich/)
assert.doesNotMatch(deepText(detail), /Dauerproblem/, 'Problemart darf nicht mehr gerendert werden')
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

// Eröffnen-Formular postet employeeUid + AS-Teams (Liste) + Aufnahme-Kernfelder mit CSRF-Token.
// Neuaufnahme ohne D-Kennzeichen und ohne Problemart/Weiterführung (wird über DPA-Verlängerung geregelt).
const openForm = staticEl('flz-dpa-case-open')
assert.equal(openForm.querySelector('[name=dMarked]'), null, 'Neuaufnahme darf kein D-Merkmal-Feld mehr haben')
assert.equal(openForm.querySelector('[name=problemKind]'), null, 'Neuaufnahme darf keine Problemart mehr haben')
assert.equal(openForm.querySelector('[name=continuationOf]'), null, 'Neuaufnahme darf keine Weiterführungs-Auswahl mehr haben')
staticEl('flz-dpa-case-reported').value = '2026-12-22T09:00'
staticEl('flz-dpa-case-reported').type = 'datetime-local'
staticEl('flz-dpa-case-recorded-by').value = 'br-user'
await openForm.listeners.submit({ preventDefault: () => {} })
const createRequest = requests.find(r => r.options.method === 'POST' && r.url.endsWith('/api/cases'))
assert.ok(createRequest, 'Eröffnen-POST muss gesendet werden')
assert.equal(createRequest.options.headers.requesttoken, 'csrf-token')
assert.deepEqual(JSON.parse(createRequest.options.body), {
    employeeUid: 'employee-demo',
    employeeGroups: ['assistenten-demo', 'assistenten-zwei'],
    ebUid: 'eb-demo',
    reportedAt: '2026-12-22T09:00',
    complaintAbout: ['monthly_volume'],
    keywords: '<p>Neue Ergänzung</p>',
    recordedBy: 'br-user',
})
assert.equal(overlayInstances[0].closed, true, 'Das Overlay schließt nach erfolgreichem Eröffnen des Falls')

// Detail ist in Ebenen aufgebaut: oben Hardfacts + erfasste Daten (ein Stift pro Sektion),
// dann Berichte/Verlauf (Ablaufbericht BR/GF mit je einem Stift), dann Aktions-Buttons.
const dataSection = detail.children.find(c => c.tag === 'section' && (c.className || '').includes('flz-dpa-case-data'))
const historySection = detail.children.find(c => c.tag === 'section' && (c.className || '').includes('flz-dpa-case-history'))
const actionsRow = detail.children.find(c => (c.className || '').includes('flz-dpa-case-actions'))
assert.ok(dataSection, 'Abschnitt „Erfasste Daten“ muss oben stehen')
assert.ok(historySection, 'Abschnitt „Berichte / Verlauf“ muss folgen')
assert.ok(actionsRow, 'Aktions-Zeile mit Buttons muss unten stehen')
assert.ok(detail.children.indexOf(dataSection) < detail.children.indexOf(historySection), 'Erfasste Daten vor Berichte/Verlauf')
assert.ok(detail.children.indexOf(historySection) < detail.children.indexOf(actionsRow), 'Berichte/Verlauf vor Aktions-Buttons')

// Hardfacts als dl im Daten-Abschnitt.
const dl = dataSection.children.find(c => c.tag === 'dl')
assert.ok(dl, 'Hardfacts müssen als Definitionsliste gerendert sein')
const dlText = deepText(dl)
for (const label of ['AS-Teams', 'Zuständige Einsatzbegleitung (EB)', 'DPA seit', 'Status']) {
    assert.ok(dlText.includes(label), `Hardfact „${label}“ muss vorhanden sein`)
}

// Erfasste Daten: GENAU ein Bearbeiten-Icon für die ganze Sektion (nicht pro Feld).
const editableSection = dataSection.children.find(c => c.tag === 'section' && (c.className || '').includes('flz-dpa-case-editable'))
assert.ok(editableSection, 'Sektion „Erfasste Daten“ muss im Daten-Abschnitt stehen')
const editableHead = editableSection.children.find(c => c.tag === 'h4')
assert.match(editableHead.textContent || '', /Erfasste Daten/)
const editButtons = editableHead.children.filter(c => c.tag === 'button' && (c.className || '').includes('flz-dpa-case-field-edit'))
assert.equal(editButtons.length, 1, 'Ein Stift pro Sektion — nicht mehrere Stifte pro Feld')
assert.match(editButtons[0].getAttribute('aria-label') || '', /bearbeiten/, 'Bearbeiten-Icon braucht ein aria-label mit „bearbeiten“')
const caseTable = editableSection.children.find(c => c.tag === 'table' && (c.className || '').includes('flz-dpa-case-table'))
assert.ok(caseTable, 'Erfasste Daten müssen als editierbare Tabelle gerendert sein')
const groupRows = caseTable.children.filter(r => (r.className || '').includes('flz-dpa-case-group-row'))
const caseRows = caseTable.children.filter(r => !(r.className || '').includes('flz-dpa-case-group-row'))
assert.deepEqual(groupRows.map(r => r.children[0].textContent), ['Stundenermittlung HyCare', 'Abschluss'], 'Kluge Gruppierung: nur Stundenermittlung + Abschluss (Verhandlungsvorbereitung)')
assert.ok(caseRows.length >= 2, 'Erfasste Daten müssen die Bearbeitungszeilen tragen (Stundenermittlung, Abschluss)')
for (const row of caseRows) {
    assert.equal(row.tag, 'tr', 'Jede Zeile der editierbaren Tabelle ist eine Tabellenzeile')
    const label = row.children.find(c => c.tag === 'th' && (c.className || '').includes('flz-dpa-case-row-label'))
    const cell = row.children.find(c => c.tag === 'td')
    const viewEl = cell && cell.children.find(c => (c.className || '').includes('flz-dpa-case-field-view'))
    const formWrap = cell && cell.children.find(c => (c.className || '').includes('flz-dpa-case-field-form'))
    assert.ok(label && viewEl && formWrap, 'Jede Zeile braucht Label (th), Wert-Anzeige und Formular in der Zelle (td)')
    assert.equal(formWrap.hidden, true, 'Formular muss in der Übersicht versteckt sein')
    assert.equal(viewEl.hidden, false, 'Aktueller Wert muss als Text sichtbar sein')
}
// D-Merkmal ist kein Stift-Feld mehr, sondern ein Button in der Aktions-Zeile.
assert.equal(caseRows.filter(r => (r.children.find(c => (c.className || '').includes('flz-dpa-case-row-label'))?.textContent || '').includes('Merkmal „D“')).length, 0, 'D-Merkmal darf kein Stift-Feld mehr sein')
const actionButtons = actionsRow.children.map(f => f.querySelector('button')).filter(Boolean)
assert.ok(actionButtons.some(b => (b.textContent || '').includes('Merkmal „D“')), 'D-Merkmal muss als Button gerendert sein (setzen/entfernen)')
// Noch keine Mutation ohne Submit.
assert.equal(requests.filter(r => r.options.method === 'POST' && r.url.includes('/br-hours')).length, 0, 'Noch keine Mutation ohne Submit')

// Vergleichskarte (weitergeführter Fall): Zahlen und zwei Balken.
const comparison = detail.children.find(c => (c.className || '').includes('flz-dpa-case-comparison'))
assert.ok(comparison, 'Weitergeführter Fall muss die Vergleichskarte zeigen')
assert.match(deepText(comparison), /Absicherung: 200\.00 h/)
assert.match(deepText(comparison), /167\.82 h/, 'Ø geleistete Stunden über die Monate (10000+8000+12000+8000+12345)/3/100 = 167.82')
const bars = []
const collectBars = (el) => { for (const c of el.children || []) { if ((c.className || '').includes('flz-dpa-bar')) bars.push(c); collectBars(c) } }
collectBars(comparison)
assert.equal(bars.length, 2, 'Vergleich muss zwei Balken rendern (Absicherung und Ø Stunden)')

// Ablaufbericht BR und GF: Einträge mit Datum; BR-Partei darf ergänzen (ein Stift je Bericht).
const reportSections = historySection.children.filter(c => c.tag === 'section' && (c.className || '').includes('flz-dpa-case-report'))
assert.equal(reportSections.length, 2, 'Es muss je einen Ablaufbericht für BR und GF geben')
const brReport = reportSections.find(sec => (sec.children.find(c => c.tag === 'h4')?.textContent || '').includes('Ablaufbericht (BR)'))
const gfReport = reportSections.find(sec => (sec.children.find(c => c.tag === 'h4')?.textContent || '').includes('Ablaufbericht (GF)'))
assert.ok(brReport && gfReport, 'Ablaufbericht (BR) und (GF) müssen vorhanden sein')
assert.match(deepText(brReport), /21\.12\.2026 10:00 — Erster BR-Bericht/, 'Alte Einträge bleiben mit Datum und Uhrzeit am Textanfang unveränderlich sichtbar')
const brList = brReport.children.find(c => c.tag === 'ul')
assert.ok(brList && (brList.className || '').includes('flz-dpa-case-scrolllist'), 'Ablaufbericht muss ein scrollbarer Bereich sein')
assert.match(deepText(brReport), /Ergänzung mit Datum/)
assert.match(deepText(gfReport), /GF-Bericht/)
const brEdit = brReport.children.find(c => c.tag === 'h4').children.find(c => c.tag === 'button' && (c.className || '').includes('flz-dpa-case-field-edit'))
assert.ok(brEdit, 'BR-Partei muss den Ablaufbericht (BR) ergänzen können')
assert.ok((brEdit.className || '').includes('icon-add'), 'Neue Einträge werden über ein Plus-Icon hinzugefügt')
assert.match(brEdit.getAttribute('aria-label') || '', /ergänzen/)
assert.equal(gfReport.children.find(c => c.tag === 'h4').children.filter(c => c.tag === 'button').length, 0, 'GF-Bericht darf für BR-Partei keinen Stift haben')
// Verlauf trägt weiterhin das eine Ergänzen-Feld für Beiträge — als RTE mit parteifixem Zielfeld (BR -> report_br).
const histFields = historySection.children.filter(c => c.tag === 'section' && (c.className || '').includes('flz-dpa-case-field'))
assert.equal(histFields.length, 1, 'Verlauf darf nur das eine Ergänzen-Feld für Beiträge tragen')
assert.match(histFields[0].children.find(c => c.tag === 'h4').textContent, /Ablaufbericht \(BR\) ergänzen/, 'Beitragstitel muss parteifix sein')
const contribForm = histFields[0].children.find(c => (c.className || '').includes('flz-dpa-case-field-form')).children[0]
assert.equal(contribForm.querySelector('[name=field]'), null, 'Bei parteifixem Zielfeld darf keine Feld-Auswahl existieren')
assert.ok(contribForm.querySelector('[name=text]'), 'Beitrag braucht ein (verstecktes) Textfeld fürs RTE-Mirroring')
const findRte = (el) => { for (const c of el.children || []) { if (c.contentEditable === 'true') return c; const r = findRte(c); if (r) return r } return null }
const contribRte = findRte(contribForm)
assert.ok(contribRte, 'Beitrag hinzufügen muss ein RTE-Feld sein')
contribRte.innerHTML = '<p>BR-Ergänzung</p>'
await contribRte.listeners.input()
assert.equal(contribForm.querySelector('[name=text]').value, '<p>BR-Ergänzung</p>', 'RTE-Inhalt muss ins versteckte Input gespiegelt werden')
await contribForm.listeners.submit({ preventDefault: () => {} })
await new Promise(resolve => setTimeout(resolve, 0))
const contribPosts = requests.filter(r => r.options.method === 'POST' && r.url.includes('/api/cases/7/contributions'))
assert.equal(contribPosts.length, 1, 'Beitrag muss genau einmal gepostet werden')
assert.deepEqual(JSON.parse(contribPosts[0].options.body), { revision: 3, field: 'report_br', text: '<p>BR-Ergänzung</p>' }, 'BR-Beitrag postet parteifix in den Ablaufbericht (BR)')

// Der eine Stift der Sektion schaltet ALLE Bearbeitungszeilen frei.
const hoursRow = caseRows.find(r => (r.children.find(c => (c.className || '').includes('flz-dpa-case-row-label'))?.textContent || '').includes('Stundenermittlung HyCare'))
assert.ok(hoursRow, 'Zeile „Stundenermittlung HyCare“ muss in den erfassten Daten existieren')
assert.equal(caseRows.filter(r => (r.children.find(c => (c.className || '').includes('flz-dpa-case-row-label'))?.textContent || '').includes('BR-Stunden')).length, 0, '„BR-Stunden“ darf nicht mehr heißen')
const hoursCell = hoursRow.children.find(c => c.tag === 'td')
const hoursWrap = hoursCell.children.find(c => (c.className || '').includes('flz-dpa-case-field-form'))
const hoursView = hoursCell.children.find(c => (c.className || '').includes('flz-dpa-case-field-view'))
assert.match(hoursView.textContent, /2026-12: 123\.45 h \(ermittelt 22\.12\.2026 06:00\)/, 'Stunden-Übersicht muss Dezimalwert und Ermittlungszeitpunkt (Datum + Uhrzeit) zeigen')
await editButtons[0].listeners.click()
for (const row of caseRows) {
    const cell = row.children.find(c => c.tag === 'td')
    assert.equal(cell.children.find(c => (c.className || '').includes('flz-dpa-case-field-form')).hidden, false, 'Stift schaltet alle Zeilen der Sektion frei')
    assert.equal(cell.children.find(c => (c.className || '').includes('flz-dpa-case-field-view')).hidden, true, 'Wert-Text muss im Edit-Modus ausgeblendet sein')
}


// Stunden-Mutation: Dezimal-Eingabe (max 2 Nachkommastellen) wird in Hundertstel gerechnet;
// der Ermittlungszeitpunkt defaultet auf den Unfokus-Zeitpunkt des Stundenfelds.
const hoursForm = hoursWrap.children[0]
const hoursInput = hoursForm.querySelector('[name=hours]')
const determinedInput = hoursForm.querySelector('[name=determinedAt]')
assert.ok(hoursInput && determinedInput, 'Stundenermittlung braucht Stunden- und Ermittlungszeitpunkt-Feld')
assert.equal(determinedInput.type, 'datetime-local', 'Ermittlungszeitpunkt muss ein echtes Datums-/Zeitfeld sein')
assert.equal(hoursInput.step, '0.25', 'Stundenfeld erlaubt 0,25er-Schritte')
assert.equal(hoursInput.max, '999.99', 'Stundenfeld ist auf 3 Stellen + 2 Dezimalstellen gedeckelt')
const monthInput = hoursForm.querySelector('[name=month]')
assert.equal(monthInput.type, 'month', 'Bezugsmonat muss ein Monatspicker sein')
const nowD = new Date()
const prevD = new Date(nowD.getFullYear(), nowD.getMonth() - 1, 1)
const padM = (n) => String(n).padStart(2, '0')
assert.equal(monthInput.value, `${prevD.getFullYear()}-${padM(prevD.getMonth() + 1)}`, 'Bezugsmonat defaultet auf den Vormonat')
assert.equal(determinedInput.value, '', 'Ermittlungszeitpunkt ist vor dem Blur leer')
hoursForm.querySelector('[name=month]').value = '2026-12'
hoursInput.value = '5,10'
await hoursInput.listeners.blur()
assert.match(determinedInput.value, /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/, 'Unfokus des Stundenfelds vorbefüllt den Ermittlungszeitpunkt mit jetzt')
await hoursForm.listeners.submit({ preventDefault: () => {} })
await new Promise(resolve => setTimeout(resolve, 0))
const mutation = requests.filter(r => r.options.method === 'POST' && r.url.includes('/br-hours'))
assert.equal(mutation.length, 1, 'Stunden-Mutation muss nach dem Freischalten gesendet werden')
const mutationBody = JSON.parse(mutation[0].options.body)
assert.equal(mutationBody.revision, 3, 'Mutation postet die aktuelle Revision')
assert.equal(mutationBody.month, '2026-12')
assert.equal(mutationBody.hundredths, 500, 'Dezimal 5,10 h müssen in 0,25er-Schritten gerundet als 500 Hundertstel gesendet werden')
assert.match(mutationBody.determinedAt, /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/, 'Ermittlungszeitpunkt (datetime-local) wird mitgesendet')

// Verlängerungen erscheinen im Verlauf; ohne Sprechstundenbuch löst ein Button im Fall die Verlängerung aus.
assert.match(deepText(historySection), /DPA-Verlängerung/, 'Verlauf muss den Abschnitt „DPA-Verlängerung“ zeigen')
assert.match(deepText(historySection), /Synthetische Verlängerung/)
assert.match(deepText(historySection), /2026-12/, 'Geltungsmonat muss im Verlauf sichtbar sein')
// Button in der Aktions-Zeile schaltet das Notiz-Formular frei.
const extWrap = actionsRow.children.find(c => (c.className || '').includes('flz-dpa-case-ext'))
assert.ok(extWrap, 'Aktions-Zeile muss einen DPA-Verlängerung-Button tragen')
const extToggle = extWrap.children.find(c => c.tag === 'button')
assert.match(extToggle.textContent || '', /DPA-Verlängerung/)
const extFormWrap = extWrap.children.find(c => (c.className || '').includes('flz-dpa-case-ext-form'))
assert.ok(extFormWrap && extFormWrap.hidden === true, 'Verlängerungs-Formular muss zunächst versteckt sein')
await extToggle.listeners.click()
assert.equal(extFormWrap.hidden, false, 'Button muss das Notiz-Formular freischalten')
const extForm = extFormWrap.children[0]
extForm.querySelector('[name=note]').value = 'Bitte um weitere Absicherung ergänzen'
await extForm.listeners.submit({ preventDefault: () => {} })
await new Promise(resolve => setTimeout(resolve, 0))
const extPosts = requests.filter(r => r.options.method === 'POST' && r.url.includes('/api/cases/7/extension'))
assert.equal(extPosts.length, 1, 'Verlängerung muss genau einmal gepostet werden')
assert.deepEqual(JSON.parse(extPosts[0].options.body), { revision: 3, note: 'Bitte um weitere Absicherung ergänzen' }, 'Verlängerung postet Revision + Notiz')
console.log('cases-smoke: OK')
