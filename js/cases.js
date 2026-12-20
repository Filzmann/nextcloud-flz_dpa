const translate = (text) => (window.FlzDpa?.l10n?.t ? window.FlzDpa.l10n.t(text) : text)

const CASE_FIELDS = ['employee', 'status', 'br_hours', 'gf_hours', 'eb_statement', 'argumentation', 'negotiation', 'documentation_required']

document.addEventListener('DOMContentLoaded', () => {
    const root = document.getElementById('flz-dpa-cases')
    if (!root) return
    const party = root.dataset.party || ''
    const notice = document.getElementById('flz-dpa-cases-notice')
    const listBody = document.getElementById('flz-dpa-case-list')
    const emptyNote = document.getElementById('flz-dpa-case-empty')
    const detail = document.getElementById('flz-dpa-case-detail')
    const openForm = document.getElementById('flz-dpa-case-open')

    function showNotice(text) {
        notice.hidden = false
        notice.textContent = text
    }

    async function api(path, body) {
        const options = { headers: { requesttoken: OC.requestToken } }
        if (body !== undefined) {
            options.method = 'POST'
            options.headers['Content-Type'] = 'application/json'
            options.body = JSON.stringify(body)
        }
        const response = await fetch(OC.generateUrl(`/apps/flz_dpa/api/cases${path}`), options)
        const result = await response.json()
        if (!response.ok) throw new Error(result.error || translate('Die Anfrage konnte nicht verarbeitet werden.'))
        return result
    }

    async function reloadList() {
        const data = await api('')
        listBody.textContent = ''
        const cases = data.cases || []
        emptyNote.hidden = cases.length > 0
        for (const item of cases) {
            const row = document.createElement('tr')
            const openButton = document.createElement('button')
            openButton.type = 'button'
            openButton.textContent = `${translate('Fall')} #${item.id}`
            openButton.addEventListener('click', () => loadDetail(item.id))
            const cellCase = document.createElement('td')
            cellCase.appendChild(openButton)
            row.appendChild(cellCase)
            for (const key of ['employee', 'status', 'revision']) {
                const cell = document.createElement('td')
                cell.textContent = String(item[key] ?? '')
                row.appendChild(cell)
            }
            listBody.appendChild(row)
        }
    }

    function fieldRow(label, value) {
        const dt = document.createElement('dt')
        dt.textContent = label
        const dd = document.createElement('dd')
        dd.textContent = value === null || value === undefined ? '—' : String(value)
        return [dt, dd]
    }

    async function loadDetail(id) {
        const view = await api(`/${id}`)
        detail.hidden = false
        detail.textContent = ''
        const heading = document.createElement('h3')
        heading.textContent = `${translate('Fall')} #${id} — ${translate('Revision')} ${view.revision}`
        detail.appendChild(heading)

        const dl = document.createElement('dl')
        for (const [label, value] of [
            [translate('Status'), view.status],
            [translate('Betroffene Person'), view.employee],
            [translate('Beschwerdezeitpunkt'), view.reported_at],
            [translate('Zuständige Einsatzbegleitung (EB)'), view.eb_uid],
            [translate('EB-Stellungnahme ausstehend'), view.eb_statement_pending === undefined ? undefined : (view.eb_statement_pending ? translate('ja') : translate('nein'))],
            [translate('Abgeschlossen am'), view.closed_at],
            [translate('Abschlussgrund'), view.closure_reason],
            [translate('Dokumentation erforderlich'), view.documentation_required === undefined ? undefined : (view.documentation_required ? translate('ja') : translate('nein'))],
        ]) {
            for (const node of fieldRow(label, value)) dl.appendChild(node)
        }
        if (view.months) {
            for (const [month, values] of Object.entries(view.months)) {
                const br = values.br_hundredths !== undefined ? (values.br_hundredths / 100).toFixed(2) : '—'
                const gf = values.gf_hundredths !== undefined ? (values.gf_hundredths / 100).toFixed(2) : '—'
                for (const node of fieldRow(`${translate('Monat')} ${month}`, `BR: ${br} h, GF: ${gf} h`)) dl.appendChild(node)
            }
        }
        detail.appendChild(dl)

        for (const field of CASE_FIELDS) {
            const entries = view[field]
            if (!Array.isArray(entries) || entries.length === 0) continue
            const fieldHeading = document.createElement('h4')
            fieldHeading.textContent = translate(`Feld: ${field}`)
            detail.appendChild(fieldHeading)
            const list = document.createElement('ul')
            for (const entry of entries) {
                const item = document.createElement('li')
                item.textContent = entry.text
                list.appendChild(item)
            }
            detail.appendChild(list)
        }

        detail.appendChild(hoursForm(id, view.revision, party === 'br' ? 'br-hours' : 'gf-hours', party === 'br' ? translate('BR-Stunden erfassen') : translate('GF-Stunden erfassen')))
        detail.appendChild(contributionForm(id, view.revision))
        detail.appendChild(withdrawForm(id, view.revision))
        if (party === 'br') {
            detail.appendChild(documentationForm(id, view.revision, view.documentation_required === true))
            detail.appendChild(releaseForm(id, view.revision, view))
            detail.appendChild(lifecycleForm(id, view.revision, view.status))
            detail.appendChild(statusForm(id, view.revision))
            detail.appendChild(closureForm(id, view.revision))
        } else {
            detail.appendChild(closureForm(id, view.revision))
            detail.appendChild(reopenForm(id, view.revision))
        }
        detail.scrollIntoView({ block: 'start' })
    }

    function mutationForm(id, revision, path, body, submitLabel) {
        const form = document.createElement('form')
        form.noValidate = true
        const fields = document.createElement('div')
        form.appendChild(fields)
        const submit = document.createElement('button')
        submit.type = 'submit'
        submit.className = 'primary'
        submit.textContent = submitLabel
        form.appendChild(submit)
        form.addEventListener('submit', async (event) => {
            event.preventDefault()
            try {
                await api(`/${id}${path}`, Object.assign({ revision }, body(form)))
                await loadDetail(id)
            } catch (error) {
                showNotice(error instanceof Error && error.message ? error.message : translate('Die Änderung wurde nicht übernommen.'))
            }
        })
        return { form, fields }
    }

    function inputField(parent, name, label, type, value) {
        const p = document.createElement('p')
        const labelEl = document.createElement('label')
        labelEl.textContent = label
        const input = document.createElement('input')
        input.name = name
        input.type = type
        if (value !== undefined) input.value = value
        labelEl.appendChild(input)
        p.appendChild(labelEl)
        parent.appendChild(p)
        return input
    }

    function hoursForm(id, revision, path, label) {
        const { form, fields } = mutationForm(id, revision, path, (f) => ({
            month: f.querySelector('[name=month]').value.trim(),
            hundredths: Number(f.querySelector('[name=hundredths]').value),
        }), label)
        inputField(fields, 'month', translate('Monat (YYYY-MM)'), 'text')
        inputField(fields, 'hundredths', translate('Stunden (Hundertstel)'), 'number')
        return form
    }

    function contributionForm(id, revision) {
        const { form, fields } = mutationForm(id, revision, '/contributions', (f) => ({
            field: f.querySelector('[name=field]').value,
            text: f.querySelector('[name=text]').value,
        }), translate('Beitrag hinzufügen'))
        const p = document.createElement('p')
        const labelEl = document.createElement('label')
        labelEl.textContent = translate('Feld')
        const select = document.createElement('select')
        select.name = 'field'
        for (const field of CASE_FIELDS) {
            const option = document.createElement('option')
            option.value = field
            option.textContent = field
            select.appendChild(option)
        }
        labelEl.appendChild(select)
        p.appendChild(labelEl)
        fields.appendChild(p)
        inputField(fields, 'text', translate('Text'), 'text')
        return form
    }

    function documentationForm(id, revision, required) {
        const { form, fields } = mutationForm(id, revision, '/documentation', (f) => ({
            required: f.querySelector('[name=required]').checked,
        }), translate('Dokumentationsmerkmal setzen'))
        const p = document.createElement('p')
        const labelEl = document.createElement('label')
        const checkbox = document.createElement('input')
        checkbox.type = 'checkbox'
        checkbox.name = 'required'
        checkbox.checked = required
        labelEl.appendChild(checkbox)
        labelEl.appendChild(document.createTextNode(' ' + translate('Dokumentation erforderlich')))
        p.appendChild(labelEl)
        fields.appendChild(p)
        return form
    }

    function releaseForm(id, revision, view) {
        const form = document.createElement('form')
        const heading = document.createElement('h4')
        heading.textContent = translate('Feldfreigaben')
        form.appendChild(heading)
        for (const field of CASE_FIELDS) {
            if (field === 'employee' || field === 'status') continue
            const released = Array.isArray(view.released_fields) ? view.released_fields.includes(field) : view.released_fields?.[field] === true
            const p = document.createElement('p')
            const button = document.createElement('button')
            button.type = 'submit'
            button.textContent = `${released ? translate('Freigabe entziehen') : translate('Freigabe erteilen')}: ${field}`
            button.addEventListener('click', async (event) => {
                event.preventDefault()
                try {
                    await api(`/${id}${released ? '/revoke' : '/release'}`, { revision, field })
                    await loadDetail(id)
                } catch (error) {
                    showNotice(error instanceof Error && error.message ? error.message : translate('Die Freigabe wurde nicht geändert.'))
                }
            })
            p.appendChild(button)
            form.appendChild(p)
        }
        return form
    }

    function lifecycleForm(id, revision, status) {
        const form = document.createElement('form')
        const button = document.createElement('button')
        button.type = 'submit'
        const pausing = status === 'active'
        button.textContent = pausing ? translate('Fall pausieren') : translate('Fall fortsetzen')
        form.appendChild(button)
        form.addEventListener('submit', async (event) => {
            event.preventDefault()
            try {
                await api(`/${id}${pausing ? '/pause' : '/resume'}`, { revision })
                await loadDetail(id)
            } catch (error) {
                showNotice(error instanceof Error && error.message ? error.message : translate('Der Status wurde nicht geändert.'))
            }
        })
        return form
    }

    function closureForm(id, revision) {
        const { form, fields } = mutationForm(id, revision, '/confirm-closure', (f) => ({
            reason: f.querySelector('[name=reason]').value.trim(),
        }), translate('Abschluss bestätigen'))
        inputField(fields, 'reason', translate('Abschlussgrund'), 'text')
        return form
    }

    function reopenForm(id, revision) {
        const { form } = mutationForm(id, revision, '/confirm-reopening', () => ({}), translate('Wiederöffnung bestätigen'))
        return form
    }

    function withdrawForm(id, revision) {
        const { form } = mutationForm(id, revision, '/withdraw-confirmation', () => ({}), translate('Offene Bestätigung zurücknehmen'))
        return form
    }

    function statusForm(id, revision) {
        const { form, fields } = mutationForm(id, revision, '/status', (f) => ({
            status: f.querySelector('[name=status]').value.trim(),
        }), translate('Zusatzstatus setzen'))
        inputField(fields, 'status', translate('Zusatzstatus'), 'text')
        return form
    }

    if (openForm) {
        openForm.addEventListener('submit', async (event) => {
            event.preventDefault()
            const employeeUid = document.getElementById('flz-dpa-case-employee').value.trim()
            const employeeGroup = document.getElementById('flz-dpa-case-group').value.trim()
            const ebUid = document.getElementById('flz-dpa-case-eb').value.trim()
            const reportedAt = document.getElementById('flz-dpa-case-reported').value.trim()
            try {
                await api('', { employeeUid, employeeGroup, ebUid, reportedAt: reportedAt === '' ? null : reportedAt })
                openForm.reset()
                await reloadList()
            } catch (error) {
                showNotice(error instanceof Error && error.message ? error.message : translate('Der Fall konnte nicht eröffnet werden.'))
            }
        })
    }

    reloadList().catch((error) => {
        showNotice(error instanceof Error && error.message ? error.message : translate('Die Fallliste konnte nicht geladen werden.'))
    })
})
