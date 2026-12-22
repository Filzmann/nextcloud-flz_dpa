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
            [translate('Merkmal „D“'), view.d_marked === undefined ? undefined : (view.d_marked ? translate('ja') : translate('nein'))],
            [translate('Absicherung'), view.security === undefined || view.security === null ? translate('keine') : securityText(view.security)],
            [translate('Abgeschlossen am'), view.closed_at],
            [translate('Abschlussgrund'), view.closure_reason],
            [translate('Dokumentation erforderlich'), view.documentation_required === undefined ? undefined : (view.documentation_required ? translate('ja') : translate('nein'))],
            [translate('Aufnahme (Beschwerdeformular)'), intakeText(view)],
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

        loadLog(id)
        detail.appendChild(hoursForm(id, view.revision, party === 'br' ? 'br-hours' : 'gf-hours', party === 'br' ? translate('BR-Stunden erfassen') : translate('GF-Stunden erfassen')))
        detail.appendChild(contributionForm(id, view.revision))
        detail.appendChild(withdrawForm(id, view.revision))
        if (party === 'br') {
            detail.appendChild(documentationForm(id, view.revision, view.documentation_required === true))
            detail.appendChild(dMarkForm(id, view.revision, view.d_marked === true))
            detail.appendChild(securityForm(id, view.revision, view.security))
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

    const LOG_KINDS = ['offer', 'presentation', 'result']
    const LOG_RESULTS = ['team', 'vertretung', 'plus_minus_zero', 'ausschluss']

    function logKindText(kind) {
        return kind === 'offer' ? translate('Einsatz angeboten') : kind === 'presentation' ? translate('Vorstellung erfolgt am') : translate('Ergebnis')
    }

    function logResultText(result) {
        return result === 'team' ? translate('Team') : result === 'vertretung' ? translate('Vertretung') : result === 'plus_minus_zero' ? translate('+-0') : translate('Ausschluss')
    }

    async function loadLog(id) {
        const section = document.createElement('section')
        section.appendChild(Object.assign(document.createElement('h4'), { textContent: translate('Dokumentation (EB)') }))
        const list = document.createElement('ul')
        try {
            const data = await api(`/${id}/log`)
            const entries = data.entries || []
            if (entries.length === 0) {
                const empty = document.createElement('li')
                empty.textContent = translate('Keine Dokumentationseinträge vorhanden.')
                list.appendChild(empty)
            }
            for (const entry of entries) {
                const item = document.createElement('li')
                const parts = [logKindText(entry.kind)]
                if (entry.occurred_at) parts.push(`${translate('Zeitpunkt')}: ${entry.occurred_at}`)
                if (entry.result) parts.push(`${translate('Ergebnis')}: ${logResultText(entry.result)}`)
                if (entry.note) parts.push(entry.note)
                parts.push(`(${entry.actor_uid})`)
                item.textContent = parts.join(' — ')
                list.appendChild(item)
            }
        } catch (error) {
            const item = document.createElement('li')
            item.textContent = error.message
            list.appendChild(item)
        }
        section.appendChild(list)
        if (party === 'eb') section.appendChild(logForm(id))
        detail.appendChild(section)
    }

    function logForm(id) {
        const form = document.createElement('form')
        const kindLabel = document.createElement('label')
        kindLabel.textContent = translate('Dokumentationseintrag')
        const kind = document.createElement('select')
        kind.name = 'kind'
        for (const value of LOG_KINDS) {
            const option = document.createElement('option')
            option.value = value
            option.textContent = logKindText(value)
            kind.appendChild(option)
        }
        kindLabel.appendChild(kind)
        const dateLabel = document.createElement('label')
        dateLabel.textContent = translate('Zeitpunkt')
        const occurredAt = document.createElement('input')
        occurredAt.type = 'date'
        occurredAt.name = 'occurredAt'
        dateLabel.appendChild(occurredAt)
        const resultLabel = document.createElement('label')
        resultLabel.textContent = translate('Ergebnis')
        const result = document.createElement('select')
        result.name = 'result'
        const emptyResult = document.createElement('option')
        emptyResult.value = ''
        emptyResult.textContent = '—'
        result.appendChild(emptyResult)
        for (const value of LOG_RESULTS) {
            const option = document.createElement('option')
            option.value = value
            option.textContent = logResultText(value)
            result.appendChild(option)
        }
        resultLabel.appendChild(result)
        const noteLabel = document.createElement('label')
        noteLabel.textContent = translate('Notiz')
        const note = document.createElement('input')
        note.type = 'text'
        note.name = 'note'
        noteLabel.appendChild(note)
        const submit = document.createElement('button')
        submit.type = 'submit'
        submit.textContent = translate('Eintrag speichern')
        form.append(kindLabel, dateLabel, resultLabel, noteLabel, submit)
        form.addEventListener('submit', async (event) => {
            event.preventDefault()
            try {
                await api(`/${id}/log`, { kind: kind.value, occurredAt: occurredAt.value === '' ? null : occurredAt.value, result: result.value === '' ? null : result.value, note: note.value === '' ? null : note.value })
                showNotice(translate('Eintrag gespeichert.'))
                loadDetail(id)
            } catch (error) {
                showNotice(error.message)
            }
        })
        return form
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

    function securityText(security) {
        const hours = security.hours_hundredths !== null && security.hours_hundredths !== undefined ? (security.hours_hundredths / 100).toFixed(2) + ' h' : null
        const gross = security.gross_cents !== null && security.gross_cents !== undefined ? (security.gross_cents / 100).toFixed(2) + ' €' : null
        const capacity = (security.capacity_hundredths / 100).toFixed(2) + ' h ' + translate('Kapazität')
        return [security.type === 'hours' ? translate('Stunden-Absicherung') : translate('Bruttolohn-Absicherung'), hours, gross, capacity].filter(v => v !== null).join(', ')
    }

    function dMarkForm(id, revision, marked) {
        const { form, fields } = mutationForm(id, revision, '/d-mark', (f) => ({
            marked: f.querySelector('[name=marked]').checked,
        }), marked ? translate('Merkmal „D“ entfernen') : translate('Merkmal „D“ setzen'))
        const p = document.createElement('p')
        const labelEl = document.createElement('label')
        labelEl.textContent = translate('DPA-AS mit Merkmal „D“')
        const input = document.createElement('input')
        input.type = 'checkbox'
        input.name = 'marked'
        input.checked = !marked
        labelEl.appendChild(input)
        p.appendChild(labelEl)
        fields.appendChild(p)
        return form
    }

    function securityForm(id, revision, security) {
        const { form, fields } = mutationForm(id, revision, '/security', (f) => {
            const type = f.querySelector('[name=type]').value
            if (type === '') return { type: null }
            const num = (name) => {
                const raw = f.querySelector(`[name=${name}]`).value.trim()
                return raw === '' ? null : Number(raw)
            }
            return { type, hoursHundredths: num('hoursHundredths'), grossCents: num('grossCents'), capacityHundredths: num('capacityHundredths'), vacationDayHundredths: num('vacationDayHundredths') }
        }, translate('Absicherung erfassen'))
        const typeP = document.createElement('p')
        const typeLabel = document.createElement('label')
        typeLabel.textContent = translate('Absicherungsart')
        const select = document.createElement('select')
        select.name = 'type'
        for (const [value, label] of [['', translate('Absicherung entfernen')], ['hours', translate('Stunden-Absicherung')], ['gross', translate('Bruttolohn-Absicherung')]]) {
            const option = document.createElement('option')
            option.value = value
            option.textContent = label
            if (security && security.type === value) option.selected = true
            select.appendChild(option)
        }
        typeLabel.appendChild(select)
        typeP.appendChild(typeLabel)
        fields.appendChild(typeP)
        inputField(fields, 'hoursHundredths', translate('Absicherung in Stunden (Hundertstel)'), 'number', security && security.hours_hundredths != null ? String(security.hours_hundredths) : undefined)
        inputField(fields, 'grossCents', translate('Bruttolohn (Cent)'), 'number', security && security.gross_cents != null ? String(security.gross_cents) : undefined)
        inputField(fields, 'capacityHundredths', translate('Kapazitätshöhe in Stunden (Hundertstel)'), 'number', security ? String(security.capacity_hundredths) : undefined)
        inputField(fields, 'vacationDayHundredths', translate('Urlaubstag in Stunden (Hundertstel, optional — Default: Kapazität ÷ 30)'), 'number', security && security.vacation_day_hundredths != null ? String(security.vacation_day_hundredths) : undefined)
        return form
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

    const COMPLAINT_ABOUT_LABELS = {
        monthly_volume: 'Monatliche Arbeitszeit (Arbeitsvolumen)',
        lage_monthly: 'Lage der Arbeitszeit – monatlich',
        lage_weekly: 'Lage der Arbeitszeit – wöchentlich',
        lage_daily: 'Lage der Arbeitszeit – täglich',
        daily_length: 'Länge der täglichen Arbeitszeit',
        daily_distribution: 'Verteilung der täglichen Arbeitszeit',
        other: 'Sonstiges',
    }
    const PROBLEM_KIND_LABELS = { erstproblem: 'Erstproblem', folgeproblem: 'Folgeproblem', dauerproblem: 'Dauerproblem' }

    function intakeText(view) {
        const intake = view.intake
        if (!intake) return null
        const parts = []
        if (Array.isArray(intake.complaint_about) && intake.complaint_about.length > 0) {
            parts.push(intake.complaint_about.map((k) => translate(COMPLAINT_ABOUT_LABELS[k] || k)).join(', '))
        }
        if (intake.problem_kind) parts.push(translate(PROBLEM_KIND_LABELS[intake.problem_kind] || intake.problem_kind))
        if (intake.keywords) parts.push(intake.keywords)
        if (intake.recorded_by) parts.push(`${translate('Beschwerde aufgenommen von')}: ${intake.recorded_by}`)
        return parts.length > 0 ? parts.join(' — ') : null
    }

    if (openForm) {
        openForm.addEventListener('submit', async (event) => {
            event.preventDefault()
            const employeeUid = document.getElementById('flz-dpa-case-employee').value.trim()
            const employeeGroup = document.getElementById('flz-dpa-case-group').value.trim()
            const ebUid = document.getElementById('flz-dpa-case-eb').value.trim()
            const dMarked = document.getElementById('flz-dpa-case-d-marked').checked
            const reportedAt = document.getElementById('flz-dpa-case-reported').value.trim()
            const complaintAbout = Array.from(openForm.querySelectorAll('[name="complaintAbout[]"]:checked')).map((box) => box.value)
            const problemKind = document.getElementById('flz-dpa-case-problem-kind').value
            const keywords = document.getElementById('flz-dpa-case-keywords').value.trim()
            const recordedBy = document.getElementById('flz-dpa-case-recorded-by').value.trim()
            try {
                await api('', {
                    employeeUid,
                    employeeGroup,
                    ebUid,
                    dMarked,
                    reportedAt: reportedAt === '' ? null : reportedAt,
                    complaintAbout,
                    problemKind: problemKind === '' ? null : problemKind,
                    keywords: keywords === '' ? null : keywords,
                    recordedBy: recordedBy === '' ? null : recordedBy,
                })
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
