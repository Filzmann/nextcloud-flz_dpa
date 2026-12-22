const translate = (text) => (window.FlzDpa?.l10n?.t ? window.FlzDpa.l10n.t(text) : text)
document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('flz-dpa-case-groups-form')
    const notice = document.getElementById('flz-dpa-case-groups-notice')
    const search = document.getElementById('flz-dpa-case-groups-search')
    const listbox = document.getElementById('flz-dpa-case-groups-listbox')
    const badges = document.getElementById('flz-dpa-case-groups-badges')
    const field = document.getElementById('flz-dpa-case-groups-field')
    if (!form || !notice || !search || !listbox || !badges) return

    const options = Array.from(listbox.querySelectorAll('li[role="option"]'))
    const selected = new Set(Array.from(badges.querySelectorAll('.flz-dpa-case-group-badge')).map(badge => badge.dataset.group || ''))
    const close = () => {
        listbox.hidden = true
        search.setAttribute('aria-expanded', 'false')
    }
    const applyFilter = () => {
        const needle = search.value.trim().toLowerCase()
        let anyVisible = false
        for (const option of options) {
            const group = option.dataset.group || ''
            option.hidden = selected.has(group) || (needle !== '' && !group.toLowerCase().includes(needle))
            anyVisible = anyVisible || !option.hidden
        }
        listbox.hidden = !anyVisible
        search.setAttribute('aria-expanded', anyVisible ? 'true' : 'false')
    }
    // Klick ins Tag-Feld setzt den Cursor hinter die Badges ins Such-Input.
    if (field) field.addEventListener('click', () => search.focus())
    search.addEventListener('input', applyFilter)
    search.addEventListener('focus', applyFilter)
    search.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') close()
    })
    const addGroup = (group) => {
        if (selected.has(group) || !options.some(o => (o.dataset.group || '') === group)) return
        selected.add(group)
        const option = options.find(o => (o.dataset.group || '') === group)
        if (option) option.hidden = true
        const badge = document.createElement('span')
        badge.className = 'flz-dpa-case-group-badge'
        badge.dataset.group = group
        const label = document.createElement('span')
        label.textContent = group
        const remove = document.createElement('button')
        remove.type = 'button'
        remove.dataset.action = 'group-remove'
        remove.setAttribute('aria-label', translate('Fallgruppe entfernen'))
        remove.textContent = '×'
        remove.addEventListener('click', () => {
            selected.delete(group)
            badge.remove()
            applyFilter()
        })
        const input = document.createElement('input')
        input.type = 'hidden'
        input.name = 'groups[]'
        input.value = group
        badge.appendChild(label)
        badge.appendChild(remove)
        badge.appendChild(input)
        badges.appendChild(badge)
        search.value = ''
        applyFilter()
        close()
    }
    for (const option of options) {
        const button = option.querySelector('button')
        if (!button) continue
        button.addEventListener('click', () => addGroup(option.dataset.group || option.textContent))
    }
    for (const badge of Array.from(badges.querySelectorAll('.flz-dpa-case-group-badge'))) {
        const remove = badge.querySelector('[data-action="group-remove"]')
        if (!remove) continue
        remove.addEventListener('click', () => {
            selected.delete(badge.dataset.group || '')
            badge.remove()
            applyFilter()
        })
    }

    form.addEventListener('submit', async (event) => {
        event.preventDefault()
        const groups = Array.from(badges.querySelectorAll('input[name="groups[]"]')).map((input) => input.value.trim()).filter((entry) => entry !== '')
        notice.hidden = false
        notice.textContent = translate('Fallgruppen werden gespeichert …')
        try {
            const response = await fetch(OC.generateUrl('/apps/flz_dpa/api/admin/case-groups'), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    requesttoken: OC.requestToken,
                },
                body: JSON.stringify({ groups }),
            })
            const result = await response.json()
            if (!response.ok) throw new Error(result.error || translate('Die Fallgruppen konnten nicht gespeichert werden.'))
            notice.textContent = translate('Fallgruppen gespeichert.')
        } catch (error) {
            notice.textContent = error instanceof Error && error.message ? error.message : translate('Die Fallgruppen konnten nicht gespeichert werden.')
        }
    })
})
