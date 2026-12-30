import assert from 'node:assert/strict'

// Smoke fuer js/admin-case-groups.js: Tag-Feld (Combobox + Badges mit hidden
// inputs name="groups[]"); Optionen filtern/waehlen, Badges entfernen,
// Submit sendet die Badge-Werte als JSON POST mit CSRF-Token an
// /api/admin/case-groups, Notice ist aria-live.
const listeners = new Map()

function makeEl(id, extra = {}) {
    const el = {
        id,
        hidden: true,
        value: '',
        textContent: '',
        dataset: {},
        children: [],
        _listeners: {},
        addEventListener(type, callback) {
            this._listeners[type] = callback
            if (id) listeners.set(`${id}:${type}`, callback)
        },
        setAttribute(name, value) { this[name] = value },
        querySelector() { return null },
        querySelectorAll() { return [] },
        appendChild(child) { child.parent = this; this.children.push(child) },
        remove() {
            this.removed = true
            if (this.parent) this.parent.children = this.parent.children.filter((c) => c !== this)
        },
        focus() { this.focused = true },
        ...extra,
    }
    return el
}

// Option-Liste: zwei wählbare Gruppen mit Button je Option.
function makeOption(group) {
    const button = makeEl('', { type: 'button' })
    const option = makeEl('', {
        dataset: { group },
        textContent: group,
        hidden: false,
        querySelector: (selector) => (selector === 'button' ? button : null),
    })
    option._button = button
    return option
}
const optionAlpha = makeOption('alpha')
const optionBeta = makeOption('beta')

const badgeInputGamma = { value: 'gamma', name: 'groups[]' }
const removeGamma = makeEl('')
const badgeGamma = makeEl('', {
    dataset: { group: 'gamma' },
    querySelector: (selector) => (selector === '[data-action="group-remove"]' ? removeGamma : null),
})
badgeGamma.appendChild(badgeInputGamma)
badgeGamma.appendChild(removeGamma)

const badges = makeEl('flz-dpa-case-groups-badges', {
    querySelectorAll(selector) {
        if (selector === '.flz-dpa-case-group-badge') return [...this.children]
        if (selector === 'input[name="groups[]"]') return [...this.children.map((b) => b.children.find((c) => c.name === 'groups[]')).filter(Boolean)]
        return []
    },
})
badges.appendChild(badgeGamma)
const form = makeEl('flz-dpa-case-groups-form')
const notice = makeEl('flz-dpa-case-groups-notice')
const search = makeEl('flz-dpa-case-groups-search', { hidden: false })
const listbox = makeEl('flz-dpa-case-groups-listbox', {
    hidden: false,
    querySelectorAll: (selector) => (selector === 'li[role="option"]' ? [optionAlpha, optionBeta] : []),
})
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
    getElementById: (id) => elements[id] || null,
    createElement: () => {
        const el = makeEl('created')
        if (el.tagName === undefined) el.tagName = 'div'
        return el
    },
}
globalThis.window = { FlzDpa: { l10n: { t: (text) => text } } }
globalThis.OC = {
    requestToken: 'admin-csrf-token',
    generateUrl: (value) => `/nextcloud${value}`,
}

const requests = []
globalThis.fetch = async (url, options) => {
    requests.push({ url, options })
    return { ok: true, json: async () => ({ caseGroups: ['gamma', 'alpha'] }) }
}

await import('../js/admin-case-groups.js?admin-case-groups-smoke')

// Klick ins Tag-Feld fokussiert das Such-Input.
field._listeners.click()
assert.equal(search.focused, true, 'Klick ins Tag-Feld fokussiert die Suche')

// Filter: 'alp' blendet beta aus, listbox bleibt sichtbar.
search.value = 'alp'
search._listeners.input()
assert.equal(optionAlpha.hidden, false)
assert.equal(optionBeta.hidden, true)
assert.equal(listbox.hidden, false)
assert.equal(search['aria-expanded'], 'true')

// Filter ohne Treffer: listbox wird versteckt, aria-expanded false.
search.value = 'zzz'
search._listeners.input()
assert.equal(listbox.hidden, true)
assert.equal(search['aria-expanded'], 'false')
search.value = ''
search._listeners.focus()

// Escape schließt die Liste.
search._listeners.keydown({ key: 'Escape' })
assert.equal(listbox.hidden, true)
assert.equal(search['aria-expanded'], 'false')

// Doppeltes Hinzufügen derselben Gruppe ist ein No-Op.
optionAlpha._button._listeners.click()
optionAlpha._button._listeners.click()
const added = badges.children.filter((b) => b.dataset.group === 'alpha')
assert.equal(added.length, 1, 'Gruppe wird nur einmal als Badge hinzugefügt')
assert.equal(optionAlpha.hidden, true, 'Gewählte Option wird ausgeblendet')
const badge = added[0]
const hiddenInput = badge.children.find((c) => c.name === 'groups[]')
const removeButton = badge.children.find((c) => c.dataset.action === 'group-remove')
assert.equal(hiddenInput.value, 'alpha')
assert.equal(hiddenInput.name, 'groups[]')

// Badge entfernen: Remove-Button löscht Badge und gibt die Option wieder frei.
removeButton._listeners.click()
assert.equal(badge.removed, true, 'Badge wird entfernt')
assert.equal(optionAlpha.hidden, false, 'Option ist nach Entfernen wieder sichtbar')

// Bestehender Badge (gamma) ist entfernbar.
removeGamma._listeners.click()
assert.equal(badgeGamma.removed, true)

// Gruppe erneut hinzufügen und absenden: POST enthält beide Gruppen.
optionAlpha._button._listeners.click()
let prevented = false
await listeners.get('flz-dpa-case-groups-form:submit')({ preventDefault: () => { prevented = true } })
assert.equal(prevented, true, 'Default-Submit wird unterdrückt')
assert.equal(requests[0].url, '/nextcloud/apps/flz_dpa/api/admin/case-groups')
assert.equal(requests[0].options.method, 'POST')
assert.equal(requests[0].options.headers.requesttoken, 'admin-csrf-token')
assert.deepEqual(JSON.parse(requests[0].options.body), { groups: ['alpha'] })
assert.match(notice.textContent, /gespeichert/)

globalThis.fetch = async () => ({ ok: false, json: async () => ({ error: 'Keine Berechtigung.' }) })
await listeners.get('flz-dpa-case-groups-form:submit')({ preventDefault: () => {} })
assert.equal(notice.textContent, 'Keine Berechtigung.')

console.log('admin-case-groups-smoke: OK')
