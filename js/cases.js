const translate = (text) => (window.FlzDpa?.l10n?.t ? window.FlzDpa.l10n.t(text) : text)

const CASE_FIELDS = ['employee', 'status', 'br_hours', 'gf_hours', 'eb_statement', 'argumentation', 'negotiation', 'documentation_required']

document.addEventListener('DOMContentLoaded', () => {
    const root = document.getElementById('flz-dpa-cases')
    if (!root) return
    const party = root.dataset.party || ''
    const notice = document.getElementById('flz-dpa-cases-notice')
    const listBody = document.getElementById('flz-dpa-case-list')
    const emptyNote = document.getElementById('flz-dpa-case-empty')
    const detailContent = document.getElementById('flz-dpa-case-detail-content')
    const openForm = document.getElementById('flz-dpa-case-open')

    function showNotice(text) {
        notice.hidden = false
        notice.textContent = text
    }

    async function api(path, body, query) {
        const options = { headers: { requesttoken: OC.requestToken } }
        if (body !== undefined) {
            options.method = 'POST'
            options.headers['Content-Type'] = 'application/json'
            options.body = JSON.stringify(body)
        }
        let url = OC.generateUrl(`/apps/flz_dpa/api/cases${path}`)
        if (query) url += (url.includes('?') ? '&' : '?') + new URLSearchParams(query).toString()
        const response = await fetch(url, options)
        const result = await response.json()
        if (!response.ok) throw new Error(result.error || translate('Die Anfrage konnte nicht verarbeitet werden.'))
        return result
    }

    // Paginiertes Nachladen der Fallliste (Slideshow ueber ggf. >100 Faelle).
    const PAGE_SIZE = 50
    let listOffset = 0
    let listTotal = 0
    const listIds = []
    const moreWrap = document.getElementById('flz-dpa-case-more')
    const moreButton = document.getElementById('flz-dpa-case-more-button')

    async function reloadList() {
        listOffset = 0
        listTotal = 0
        listIds.length = 0
        listBody.replaceChildren()
        await loadListPage()
    }

    async function loadListPage() {
        const data = await api('', undefined, { limit: PAGE_SIZE, offset: listOffset })
        const cases = data.cases || []
        listTotal = typeof data.total === 'number' ? data.total : listOffset + cases.length
        for (const item of cases) {
            if (listIds.includes(item.id)) continue
            listIds.push(item.id)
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
        listOffset += cases.length
        emptyNote.hidden = listIds.length > 0
        if (moreWrap) moreWrap.hidden = listOffset >= listTotal
    }

    if (moreButton) {
        moreButton.addEventListener('click', () => {
            loadListPage().catch((error) => {
                showNotice(error instanceof Error && error.message ? error.message : translate('Die Fallliste konnte nicht geladen werden.'))
            })
        })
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
        if (!detailContent) return
        detailContent.textContent = ''

        // Überschrift: Fallnummer - Name - Revision; D-Icon oben rechts, falls gesetzt.
        const headingWrap = document.createElement('div')
        headingWrap.className = 'flz-dpa-case-heading'
        const heading = document.createElement('h3')
        const employeeName = view.employee_display_name || view.employee || ''
        heading.textContent = `${translate('Fall')} #${id} - ${employeeName} - ${translate('Revision')} ${view.revision}`
        headingWrap.appendChild(heading)
        if (view.d_marked === true) {
            const dBadge = document.createElement('span')
            dBadge.className = 'flz-dpa-d-badge'
            dBadge.textContent = 'D'
            dBadge.title = translate('Merkmal „D“')
            dBadge.setAttribute('aria-label', translate('Merkmal „D“'))
            headingWrap.appendChild(dBadge)
        }
        detailContent.appendChild(headingWrap)

        // Slideshow: Vorheriger/Nächster Fall; am Ende der geladenen Seiten wird nachgeladen.
        if (listIds.length > 1) {
            const navWrap = document.createElement('div')
            navWrap.className = 'flz-dpa-case-nav'
            const navIndex = listIds.indexOf(id)
            const prevButton = document.createElement('button')
            prevButton.type = 'button'
            prevButton.textContent = translate('Vorheriger Fall')
            prevButton.disabled = navIndex <= 0
            prevButton.addEventListener('click', () => {
                const i = listIds.indexOf(id)
                if (i > 0) loadDetail(listIds[i - 1])
            })
            const nextButton = document.createElement('button')
            nextButton.type = 'button'
            nextButton.textContent = translate('Nächster Fall')
            nextButton.disabled = navIndex < 0 || (navIndex >= listIds.length - 1 && listOffset >= listTotal)
            nextButton.addEventListener('click', async () => {
                let i = listIds.indexOf(id)
                if (i < 0) return
                if (i + 1 >= listIds.length && listOffset < listTotal) {
                    await loadListPage()
                    i = listIds.indexOf(id)
                }
                if (i + 1 < listIds.length) await loadDetail(listIds[i + 1])
            })
            navWrap.appendChild(prevButton)
            navWrap.appendChild(nextButton)
            detailContent.appendChild(navWrap)
        }

        // Hardfacts oben: AS-Teams, EB, DPA seit, Status.
        const dataSection = document.createElement('section')
        dataSection.className = 'flz-dpa-case-data'
        const dl = document.createElement('dl')
        for (const [label, value] of [
            [translate('AS-Teams'), Array.isArray(view.employee_groups) && view.employee_groups.length > 0 ? view.employee_groups.join(', ') : view.employee_group],
            [translate('Zuständige Einsatzbegleitung (EB)'), view.eb_display_name || view.eb_uid],
            [translate('DPA seit'), view.reported_at],
            [translate('Status'), view.status],
        ]) {
            for (const node of fieldRow(label, value)) dl.appendChild(node)
        }
        dataSection.appendChild(dl)

        const intakeSection = intakeBlock(view.intake)
        if (intakeSection) dataSection.appendChild(intakeSection)

        // Erfasste Daten: ein Stift pro Sektion schaltet alle Bearbeitungszeilen frei.
        const rows = []
        const hoursTitle = party === 'br' ? translate('Stundenermittlung HyCare') : translate('Stundenermittlung HyCare (GF)')
        rows.push({ group: hoursTitle })
        rows.push({ label: hoursTitle, viewText: hoursViewText(view.months, party), form: hoursForm(id, view.revision, party === 'br' ? '/br-hours' : '/gf-hours', party === 'br' ? translate('Stundenermittlung HyCare erfassen') : translate('Stundenermittlung HyCare (GF) erfassen')) })
        // Verhandlungsvorbereitung: Status, Dokumentationsänderung und Absicherung
        // sind in der editierbaren Tabelle nicht nötig — nur Stundenermittlung + Abschluss.
        rows.push({ group: translate('Abschluss') })
        rows.push({ label: translate('Abschluss bestätigen'), viewText: view.closed_at ? `${view.closed_at}` : '—', form: closureForm(id, view.revision) })
        dataSection.appendChild(editableRows(translate('Erfasste Daten'), rows))
        detailContent.appendChild(dataSection)

        // Weitergeführter Fall: Absicherung vs. Ø geleistete Stunden der letzten n Monate.
        if (view.intake && view.intake.continuation_of) {
            detailContent.appendChild(comparisonCard(view, Number(root.dataset.comparisonMonths) || 6))
        }

        // Berichte / Verlauf mit je einem Ablaufbericht für BR und GF.
        const historySection = document.createElement('section')
        historySection.className = 'flz-dpa-case-history'
        const historyHeading = document.createElement('h4')
        historyHeading.textContent = translate('Berichte / Verlauf')
        historySection.appendChild(historyHeading)
        detailContent.appendChild(historySection)

        if (Array.isArray(view.report_br)) {
            historySection.appendChild(reportSection(translate('Ablaufbericht (BR)'), 'report_br', view.report_br, party === 'br', id, view.revision))
        }
        if (Array.isArray(view.report_gf)) {
            historySection.appendChild(reportSection(translate('Ablaufbericht (GF)'), 'report_gf', view.report_gf, party === 'gf', id, view.revision))
        }
        // EB sieht die eigenen Stellungnahmen zum Fall und ergänzt per Plus-Icon.
        if (party === 'eb' && Array.isArray(view.eb_statement)) {
            historySection.appendChild(reportSection(translate('EB-Stellungnahmen'), 'eb_statement', view.eb_statement, true, id, view.revision))
        }
        for (const field of CASE_FIELDS) {
            if (party === 'eb' && field === 'eb_statement') continue
            const entries = view[field]
            if (!Array.isArray(entries) || entries.length === 0) continue
            const fieldHeading = document.createElement('h5')
            fieldHeading.textContent = translate(`Feld: ${field}`)
            historySection.appendChild(fieldHeading)
            const list = document.createElement('ul')
            list.className = 'flz-dpa-case-scrolllist'
            for (const entry of entries) {
                const item = document.createElement('li')
                item.textContent = entry.text
                list.appendChild(item)
            }
            historySection.appendChild(list)
        }
        // Beitrag hinzufügen als RTE mit parteifixem Zielfeld:
        // BR ergänzt den Ablaufbericht (BR), GF den der GF, EB die Stellungnahme.
        const contributionField = party === 'br' ? 'report_br' : party === 'gf' ? 'report_gf' : party === 'eb' ? 'eb_statement' : null
        const contributionTitle = party === 'br' ? translate('Ablaufbericht (BR) ergänzen') : party === 'gf' ? translate('Ablaufbericht (GF) ergänzen') : party === 'eb' ? translate('Stellungnahme ergänzen') : translate('Beitrag hinzufügen')
        historySection.appendChild(editableField(contributionTitle, contributionsText(view), contributionForm(id, view.revision, contributionField), 'icon-add'))
        // Verlängerungen (DPA-Verlängerung) im Verlauf listen.
        if (Array.isArray(view.extensions) && view.extensions.length > 0) {
            const extHeading = document.createElement('h5')
            extHeading.textContent = translate('DPA-Verlängerung')
            historySection.appendChild(extHeading)
            const extList = document.createElement('ul')
            extList.className = 'flz-dpa-case-scrolllist'
            for (const ext of view.extensions) {
                const item = document.createElement('li')
                item.textContent = `${ext.applies_month}: ${ext.note} (${ext.actor_uid}, ${ext.created_at})`
                extList.appendChild(item)
            }
            historySection.appendChild(extList)
        }
        loadLog(id, historySection)

        // Aktions-Buttons: D-Merkmal als Button (setzen/entfernen), Bestätigung zurücknehmen,
        // DPA-Verlängerung direkt im Fall auslösbar (ohne Sprechstundenbuch).
        const actions = document.createElement('div')
        actions.className = 'flz-dpa-case-actions'
        if (party === 'br') {
            actions.appendChild(actionForm(id, view.revision, '/d-mark', { marked: !(view.d_marked === true) }, view.d_marked === true ? translate('Merkmal „D“ entfernen') : translate('Merkmal „D“ setzen')))
            actions.appendChild(extensionBlock(id, view.revision))
        }
        actions.appendChild(withdrawForm(id, view.revision))
        detailContent.appendChild(actions)
        if (detailOverlay) detailOverlay.open()
    }

    // Eine Sektion mit mehreren Bearbeitungszeilen: ein Stift in der Überschrift
    // schaltet alle Zeilen der Sektion zwischen Textansicht und Formular um
    // (wie die Abschnitte der Einzelfälle im Sprechstundenbuch).
    function editableRows(title, rows) {
        const section = document.createElement('section')
        section.className = 'flz-dpa-case-editable'
        const heading = document.createElement('h4')
        heading.textContent = title
        const editLabel = `${title} ${translate('bearbeiten')}`
        const editButton = document.createElement('button')
        editButton.type = 'button'
        editButton.className = 'flz-dpa-case-field-edit icon-rename'
        editButton.setAttribute('aria-label', editLabel)
        editButton.title = editLabel
        const sr = document.createElement('span')
        sr.className = 'hidden-visually'
        sr.textContent = editLabel
        editButton.appendChild(sr)
        heading.appendChild(editButton)
        section.appendChild(heading)
        const table = document.createElement('table')
        table.className = 'flz-dpa-case-table'
        const rowEls = []
        for (const row of rows) {
            if (row.group) {
                const groupEl = document.createElement('tr')
                groupEl.className = 'flz-dpa-case-group-row'
                const groupTh = document.createElement('th')
                groupTh.className = 'flz-dpa-case-group-label'
                groupTh.colSpan = 2
                groupTh.textContent = row.group
                groupEl.appendChild(groupTh)
                table.appendChild(groupEl)
                continue
            }
            const rowEl = document.createElement('tr')
            rowEl.className = 'flz-dpa-case-row'
            const labelEl = document.createElement('th')
            labelEl.className = 'flz-dpa-case-row-label'
            labelEl.textContent = row.label
            labelEl.scope = 'row'
            const cell = document.createElement('td')
            const viewEl = document.createElement('span')
            viewEl.className = 'flz-dpa-case-field-view'
            viewEl.textContent = row.viewText
            const formWrap = document.createElement('div')
            formWrap.className = 'flz-dpa-case-field-form'
            formWrap.hidden = true
            formWrap.appendChild(row.form)
            cell.appendChild(viewEl)
            cell.appendChild(formWrap)
            rowEl.appendChild(labelEl)
            rowEl.appendChild(cell)
            table.appendChild(rowEl)
            rowEls.push({ viewEl, formWrap })
        }
        section.appendChild(table)
        let editing = false
        editButton.addEventListener('click', () => {
            editing = !editing
            for (const r of rowEls) {
                r.viewEl.hidden = editing
                r.formWrap.hidden = !editing
            }
            const firstRow = rows.find(r => r.form)
            if (editing && firstRow) {
                const first = firstRow.form.querySelector('input, select, textarea')
                if (first && typeof first.focus === 'function') first.focus()
            }
        })
        return section
    }

    // Ablaufbericht einer Partei: alte Einträge bleiben unveränderlich und tragen
    // ihr Datum; nur Ergänzen ist über den Stift möglich.
    function reportSection(title, field, entries, canAppend, id, revision) {
        const section = document.createElement('section')
        section.className = 'flz-dpa-case-report'
        const heading = document.createElement('h4')
        heading.textContent = title
        section.appendChild(heading)
        const list = document.createElement('ul')
        list.className = 'flz-dpa-case-scrolllist'
        if (entries.length === 0) {
            const empty = document.createElement('li')
            empty.textContent = translate('Keine Einträge vorhanden.')
            list.appendChild(empty)
        }
        for (const entry of entries) {
            const item = document.createElement('li')
            item.textContent = (entry.created_at ? `${formatDateTime(entry.created_at)} — ` : '') + entry.text
            list.appendChild(item)
        }
        section.appendChild(list)
        if (canAppend) {
            const { form, fields } = mutationForm(id, revision, '/contributions', (f) => ({
                field,
                text: f.querySelector('[name=text]').value,
            }), translate('Eintrag ergänzen'))
            rteField(fields, 'text', translate('Text'))
            const formWrap = document.createElement('div')
            formWrap.className = 'flz-dpa-case-field-form'
            formWrap.hidden = true
            formWrap.appendChild(form)
            const editLabel = `${title} ${translate('ergänzen')}`
            const editButton = document.createElement('button')
            editButton.type = 'button'
            editButton.className = 'flz-dpa-case-field-edit icon-add'
            editButton.setAttribute('aria-label', editLabel)
            editButton.title = editLabel
            const sr = document.createElement('span')
            sr.className = 'hidden-visually'
            sr.textContent = editLabel
            editButton.appendChild(sr)
            heading.appendChild(editButton)
            editButton.addEventListener('click', () => {
                formWrap.hidden = !formWrap.hidden
                if (!formWrap.hidden) {
                    const first = form.querySelector('.flz-dpa-rte') || form.querySelector('input, select, textarea')
                    if (first && typeof first.focus === 'function') first.focus()
                }
            })
            section.appendChild(formWrap)
        }
        return section
    }

    // Weitergeführter Fall: Absicherung vs. durchschnittlich tatsächlich gearbeitete
    // Stunden (BR+GF) über die letzten n Monate — in Zahlen und als Balken.
    function comparisonCard(view, months) {
        const section = document.createElement('section')
        section.className = 'flz-dpa-case-comparison'
        const heading = document.createElement('h4')
        heading.textContent = translate('Absicherung vs. geleistete Stunden')
        section.appendChild(heading)
        const securityHours = view.security && view.security.hours_hundredths != null ? view.security.hours_hundredths / 100 : null
        const monthKeys = Object.keys(view.months || {}).sort().reverse().slice(0, Math.max(1, months))
        let sum = 0
        let count = 0
        for (const m of monthKeys) {
            const v = view.months[m] || {}
            if (v.br_hundredths != null || v.gf_hundredths != null) {
                sum += (v.br_hundredths || 0) + (v.gf_hundredths || 0)
                count++
            }
        }
        const avg = count > 0 ? sum / count / 100 : null
        const numbers = document.createElement('p')
        numbers.className = 'flz-dpa-case-comparison-numbers'
        numbers.textContent = `${translate('Absicherung')}: ${securityHours !== null ? securityHours.toFixed(2) + ' h' : '—'} · ${translate('Ø geleistete Stunden pro Monat')} (${translate('letzte')} ${months} ${translate('Monate')}): ${avg !== null ? avg.toFixed(2) + ' h' : '—'}`
        section.appendChild(numbers)
        if (securityHours !== null && avg !== null && securityHours + avg > 0) {
            const max = Math.max(securityHours, avg)
            for (const [label, value, cls] of [
                [translate('Absicherung'), securityHours, 'flz-dpa-bar-security'],
                [translate('Ø geleistete Stunden'), avg, 'flz-dpa-bar-hours'],
            ]) {
                const row = document.createElement('div')
                row.className = 'flz-dpa-case-comparison-bar'
                const bar = document.createElement('div')
                bar.className = 'flz-dpa-bar ' + cls
                if (bar.style) bar.style.width = `${Math.round((value / max) * 100)}%`
                bar.setAttribute('role', 'img')
                bar.setAttribute('aria-label', `${label}: ${value.toFixed(2)} h`)
                const labelEl = document.createElement('span')
                labelEl.textContent = `${label}: ${value.toFixed(2)} h`
                row.appendChild(bar)
                row.appendChild(labelEl)
                section.appendChild(row)
            }
        }
        return section
    }

    // Verlängerung (weitere Absicherung) direkt im Fall auslösen: Button schaltet ein
    // kurzes Notiz-Formular frei, das an POST /api/cases/{id}/extension postet.
    function extensionBlock(id, revision) {
        const wrap = document.createElement('div')
        wrap.className = 'flz-dpa-case-ext'
        const toggle = document.createElement('button')
        toggle.type = 'button'
        toggle.textContent = translate('DPA-Verlängerung')
        const formWrap = document.createElement('div')
        formWrap.className = 'flz-dpa-case-ext-form'
        formWrap.hidden = true
        const { form, fields } = mutationForm(id, revision, '/extension', (f) => ({
            note: f.querySelector('[name=note]').value,
        }), translate('Verlängerung erfassen'))
        const p = document.createElement('p')
        const labelEl = document.createElement('label')
        labelEl.textContent = translate('Notiz zur Verlängerung')
        const note = document.createElement('textarea')
        note.name = 'note'
        labelEl.appendChild(note)
        p.appendChild(labelEl)
        fields.appendChild(p)
        formWrap.appendChild(form)
        toggle.addEventListener('click', () => {
            formWrap.hidden = !formWrap.hidden
            if (!formWrap.hidden && typeof note.focus === 'function') note.focus()
        })
        wrap.appendChild(toggle)
        wrap.appendChild(formWrap)
        return wrap
    }

    // Reiner Aktions-Button ohne Eingabefelder (z. B. D-Merkmal setzen/entfernen).
    function actionForm(id, revision, path, body, label) {
        const form = document.createElement('form')
        form.className = 'flz-dpa-case-action'
        const button = document.createElement('button')
        button.type = 'submit'
        button.textContent = label
        form.appendChild(button)
        form.addEventListener('submit', async (event) => {
            event.preventDefault()
            try {
                await api(`/${id}${path}`, Object.assign({ revision }, body))
                await loadDetail(id)
            } catch (error) {
                showNotice(error instanceof Error && error.message ? error.message : translate('Die Änderung wurde nicht übernommen.'))
            }
        })
        return form
    }

    // Dezimalstunden in Hundertstel, in 0,25er-Schritten gerundet und auf 999,99 h gedeckelt.
    function hoursToHundredths(raw) {
        const value = Number(String(raw).replace(',', '.').trim())
        if (!Number.isFinite(value) || value < 0) return null
        return Math.min(99999, Math.round(value * 100 / 25) * 25)
    }
    // Vormonat als YYYY-MM (Default-Bezugsmonat der Stundenermittlung).
    function previousMonth() {
        const d = new Date()
        const prev = new Date(d.getFullYear(), d.getMonth() - 1, 1)
        const pad = (n) => String(n).padStart(2, '0')
        return `${prev.getFullYear()}-${pad(prev.getMonth() + 1)}`
    }
    // ISO-8601 (z. B. 2026-12-22T06:30:00+01:00) -> "DD.MM.YYYY HH:mm"
    function formatDateTime(iso) {
        if (!iso || typeof iso !== 'string') return ''
        const m = /^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})/.exec(iso)
        if (!m) return iso
        return `${m[3]}.${m[2]}.${m[1]} ${m[4]}:${m[5]}`
    }
    // datetime-local-Wert (lokale Zeit) fuer "jetzt"
    function nowLocalDateTime() {
        const d = new Date()
        const pad = (n) => String(n).padStart(2, '0')
        return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`
    }

    // Stunden-Übersicht als Text: eigene Partei pro Monat, chronologisch sortiert.
    function hoursViewText(months, party) {
        if (!months) return '—'
        const key = party === 'br' ? 'br_hundredths' : 'gf_hundredths'
        const detKey = party === 'br' ? 'br_determined_at' : 'gf_determined_at'
        const parts = Object.entries(months).sort(([a], [b]) => a.localeCompare(b)).map(([month, values]) => {
            const hours = values[key] !== undefined ? (values[key] / 100).toFixed(2) + ' h' : '—'
            const det = values[detKey] ? ` (${translate('ermittelt')} ${formatDateTime(values[detKey])})` : ''
            return `${month}: ${hours}${det}`
        })
        return parts.length > 0 ? parts.join(', ') : '—'
    }

    function contributionsText(view) {
        let count = 0
        for (const field of CASE_FIELDS) {
            if (Array.isArray(view[field])) count += view[field].length
        }
        return count > 0 ? `${count} ${translate('Beiträge')}` : '—'
    }

    // Feldweise Bearbeitung wie die Einzelfälle im Sprechstundenbuch: Die Übersicht zeigt
    // den aktuellen Wert als Text; erst das Bearbeiten-Icon schaltet das Formular frei.
    function editableField(title, viewText, form, iconClass = 'icon-rename') {
        const section = document.createElement('section')
        section.className = 'flz-dpa-case-field'
        const heading = document.createElement('h4')
        heading.textContent = title
        const editLabel = `${title} ${translate('bearbeiten')}`
        const editButton = document.createElement('button')
        editButton.type = 'button'
        editButton.className = `flz-dpa-case-field-edit ${iconClass}`
        editButton.setAttribute('aria-label', editLabel)
        editButton.title = editLabel
        const sr = document.createElement('span')
        sr.className = 'hidden-visually'
        sr.textContent = editLabel
        editButton.appendChild(sr)
        heading.appendChild(editButton)
        section.appendChild(heading)
        const viewEl = document.createElement('p')
        viewEl.className = 'flz-dpa-case-field-view'
        viewEl.textContent = viewText
        section.appendChild(viewEl)
        const formWrap = document.createElement('div')
        formWrap.className = 'flz-dpa-case-field-form'
        formWrap.hidden = true
        formWrap.appendChild(form)
        section.appendChild(formWrap)
        editButton.addEventListener('click', () => {
            viewEl.hidden = true
            formWrap.hidden = false
            const firstInput = form.querySelector('input, select, textarea')
            if (firstInput && typeof firstInput.focus === 'function') firstInput.focus()
        })
        return section
    }

    const LOG_KINDS = ['offer', 'presentation', 'result']
    const LOG_RESULTS = ['team', 'vertretung', 'plus_minus_zero', 'ausschluss']

    function logKindText(kind) {
        return kind === 'offer' ? translate('Einsatz angeboten') : kind === 'presentation' ? translate('Vorstellung erfolgt am') : translate('Ergebnis')
    }

    function logResultText(result) {
        return result === 'team' ? translate('Team') : result === 'vertretung' ? translate('Vertretung') : result === 'plus_minus_zero' ? translate('+-0') : translate('Ausschluss')
    }

    async function loadLog(id, parent) {
        const section = document.createElement('section')
        section.appendChild(Object.assign(document.createElement('h4'), { textContent: translate('Dokumentation (EB)') }))
        const list = document.createElement('ul')
        list.className = 'flz-dpa-case-scrolllist'
        let entryCount = 0
        try {
            const data = await api(`/${id}/log`)
            const entries = data.entries || []
            entryCount = entries.length
            if (entries.length === 0) {
                const empty = document.createElement('li')
                empty.textContent = translate('Keine Dokumentationseinträge vorhanden.')
                list.appendChild(empty)
            }
            for (const entry of entries) {
                const item = document.createElement('li')
                const parts = []
                if (entry.occurred_at) parts.push(formatDateTime(entry.occurred_at))
                parts.push(logKindText(entry.kind))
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
        if (party === 'eb') section.appendChild(editableField(translate('Dokumentationseintrag'), String(entryCount), logForm(id), 'icon-add'))
        parent.appendChild(section)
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

    // RTE (contenteditable), gespiegelt in ein verstecktes Input mit dem Feldnamen.
    function rteField(parent, name, label) {
        const p = document.createElement('p')
        const labelEl = document.createElement('label')
        labelEl.textContent = label
        const rte = document.createElement('div')
        rte.className = 'flz-dpa-rte'
        rte.contentEditable = 'true'
        const hidden = document.createElement('input')
        hidden.type = 'hidden'
        hidden.name = name
        rte.addEventListener('input', () => { hidden.value = rte.innerHTML })
        labelEl.appendChild(rte)
        p.appendChild(labelEl)
        p.appendChild(hidden)
        parent.appendChild(p)
        return { rte, hidden }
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
            hundredths: hoursToHundredths(f.querySelector('[name=hours]').value),
            determinedAt: f.querySelector('[name=determinedAt]').value || null,
        }), label)
        // Bezugsmonat der Stundenermittlung: default Vormonat, per Monatspicker verstellbar.
        const monthInput = inputField(fields, 'month', translate('Bezugsmonat'), 'month')
        monthInput.value = previousMonth()
        const hoursInput = inputField(fields, 'hours', translate('Stunden'), 'number')
        hoursInput.step = '0.25'
        hoursInput.min = '0'
        hoursInput.max = '999.99'
        const determinedInput = inputField(fields, 'determinedAt', translate('Ermittlungszeitpunkt'), 'datetime-local')
        // Default: Zeitpunkt des Unfokus des Stundenfelds.
        hoursInput.addEventListener('blur', () => {
            if (!determinedInput.value) determinedInput.value = nowLocalDateTime()
        })
        return form
    }

    // Beitrag hinzufügen als RTE; bei parteifixem Zielfeld (BR/GF/EB) ohne Feld-Auswahl.
    function contributionForm(id, revision, fixedField) {
        const { form, fields } = mutationForm(id, revision, '/contributions', (f) => ({
            field: fixedField || f.querySelector('[name=field]').value,
            text: f.querySelector('[name=text]').value,
        }), translate('Beitrag hinzufügen'))
        if (!fixedField) {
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
        }
        rteField(fields, 'text', translate('Text'))
        return form
    }

    function closureForm(id, revision) {
        const { form, fields } = mutationForm(id, revision, '/confirm-closure', (f) => ({
            reason: f.querySelector('[name=reason]').value.trim(),
        }), translate('Abschluss bestätigen'))
        inputField(fields, 'reason', translate('Abschlussgrund'), 'text')
        return form
    }

    function withdrawForm(id, revision) {
        const { form } = mutationForm(id, revision, '/withdraw-confirmation', () => ({}), translate('Offene Bestätigung zurücknehmen'))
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

    // Aufnahme (Beschwerdeformular) formatiert als eigener Abschnitt in der Fallansicht
    function intakeBlock(intake) {
        if (!intake) return null
        const rows = []
        if (Array.isArray(intake.complaint_about) && intake.complaint_about.length > 0) {
            rows.push([translate('Beschwerde über'), intake.complaint_about.map((k) => translate(COMPLAINT_ABOUT_LABELS[k] || k)).join(', ')])
        }
        if (intake.problem_kind) rows.push([translate('Problemart'), translate(PROBLEM_KIND_LABELS[intake.problem_kind] || intake.problem_kind)])
        if (intake.continuation_of) rows.push([translate('Weiterführung von Fall'), `#${intake.continuation_of}`])
        if (intake.keywords) rows.push([translate('Stichworte / Anmerkungen zur Beschwerde'), intake.keywords])
        if (intake.recorded_by) rows.push([translate('Beschwerde aufgenommen von'), intake.recorded_by])
        if (rows.length === 0) return null
        const section = document.createElement('section')
        const heading = document.createElement('h4')
        heading.textContent = translate('Aufnahme (Beschwerdeformular)')
        section.appendChild(heading)
        const dl = document.createElement('dl')
        for (const [label, value] of rows) {
            for (const node of fieldRow(label, value)) dl.appendChild(node)
        }
        section.appendChild(dl)
        return section
    }

    // Aufnahme-Formular liegt im Overlay (flz_shared ui.Overlay); der Auslöser-Button öffnet es
    const Overlay = window.OCA?.FlzDpa?.Shared?.ui?.Overlay || null
    // Bei der Fallaufnahme ist der Beschwerdezeitpunkt default „now" (datetime-local, lokale Zeit).
    function defaultReportedNow() {
        const reported = document.getElementById('flz-dpa-case-reported')
        if (!reported) return
        const now = new Date()
        const pad = (n) => String(n).padStart(2, '0')
        reported.value = `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}T${pad(now.getHours())}:${pad(now.getMinutes())}`
    }
    const openOverlay = Overlay && openForm
        ? new Overlay({
            overlayId: 'flz-dpa-case-open-overlay',
            triggerId: 'flz-dpa-case-open-trigger',
            closeId: 'flz-dpa-case-open-close',
            onOpen: defaultReportedNow,
        })
        : null
    // Fall-Detail geht als Overlay auf (Klick auf einen Fall in der Liste), wie im Sprechstundenbuch.
    const detailOverlay = Overlay && detailContent
        ? new Overlay({
            overlayId: 'flz-dpa-case-detail-overlay',
            closeId: 'flz-dpa-case-detail-close',
        })
        : null

    // Combobox-Personensuche (Assistenzkraft + EB) und AS-Teams-Filter im Aufnahme-Overlay.
    async function searchUsers(query, onlyEb) {
        const response = await fetch(OC.generateUrl(`/apps/flz_dpa/api/users/search?query=${encodeURIComponent(query)}&onlyEb=${onlyEb ? 1 : 0}`))
        const result = await response.json()
        if (!response.ok) throw new Error(result.error || translate('Die Personensuche konnte nicht verarbeitet werden.'))
        return result.users || []
    }

    function wireUserCombobox(searchId, listboxId, hiddenId, onlyEb, onSelect) {
        const search = document.getElementById(searchId)
        const listbox = document.getElementById(listboxId)
        const hidden = document.getElementById(hiddenId)
        if (!search || !listbox || !hidden) return
        const close = () => {
            listbox.hidden = true
            search.setAttribute('aria-expanded', 'false')
        }
        search.addEventListener('input', async () => {
            const query = search.value.trim()
            hidden.value = ''
            if (query === '') {
                listbox.replaceChildren()
                close()
                return
            }
            try {
                const users = await searchUsers(query, onlyEb)
                listbox.replaceChildren()
                for (const user of users) {
                    const option = document.createElement('li')
                    option.setAttribute('role', 'option')
                    const button = document.createElement('button')
                    button.type = 'button'
                    button.textContent = `${user.displayName} (${user.uid})`
                    button.addEventListener('click', () => {
                        hidden.value = user.uid
                        search.value = user.displayName
                        close()
                        if (onSelect) onSelect(user)
                    })
                    option.appendChild(button)
                    listbox.appendChild(option)
                }
                listbox.hidden = false
                search.setAttribute('aria-expanded', 'true')
            } catch (error) {
                close()
                showNotice(error instanceof Error && error.message ? error.message : translate('Die Personensuche konnte nicht verarbeitet werden.'))
            }
        })
        search.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') close()
        })
    }

    // AS-Teams als Tags: Tippen filtert die Listbox, Auswahl erzeugt ein Badge mit
    // verstecktem Input (employeeGroups[]); Badge-Entfernen räumt wieder auf.
    function wireGroupTags() {
        const search = document.getElementById('flz-dpa-case-groups-search')
        const listbox = document.getElementById('flz-dpa-case-groups-listbox')
        const badges = document.getElementById('flz-dpa-case-groups-badges')
        const field = document.getElementById('flz-dpa-case-groups-field')
        if (!search || !listbox || !badges) return
        // Klick irgendwo ins Tag-Feld setzt den Cursor hinter die Badges ins Such-Input.
        if (field) field.addEventListener('click', () => search.focus())
        const options = Array.from(listbox.querySelectorAll('li[role="option"]'))
        const selected = new Set()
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
        search.addEventListener('input', applyFilter)
        search.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') close()
        })
        const addGroup = (group) => {
            if (selected.has(group) || !options.some(o => (o.dataset.group || '') === group)) return
            selected.add(group)
            const option = options.find(o => (o.dataset.group || '') === group)
            const badge = document.createElement('span')
                badge.className = 'flz-dpa-case-group-badge'
                const label = document.createElement('span')
                label.textContent = group
                const remove = document.createElement('button')
                remove.type = 'button'
                remove.dataset.action = 'group-remove'
                remove.setAttribute('aria-label', translate('AS-Team entfernen'))
                remove.textContent = '×'
                remove.addEventListener('click', () => {
                    selected.delete(group)
                    badge.remove()
                    applyFilter()
                })
                const input = document.createElement('input')
                input.type = 'hidden'
                input.name = 'employeeGroups[]'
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
        return { addGroup }
    }

    // RTE für Stichworte/Beschreibung: contenteditable wird ins versteckte Input gespiegelt.
    const keywordsRte = document.getElementById('flz-dpa-case-keywords-rte')
    const keywordsHidden = document.getElementById('flz-dpa-case-keywords')
    if (keywordsRte && keywordsHidden) {
        keywordsRte.addEventListener('input', () => {
            keywordsHidden.value = keywordsRte.innerHTML
        })
    }

    if (openForm) {
        const groupTags = wireGroupTags()
        // AS-Auswahl vorbefüllt ihre AS-Teams als Badges; Ergänzungen bleiben über das Tag-Feld möglich.
        wireUserCombobox('flz-dpa-case-employee-search', 'flz-dpa-case-employee-listbox', 'flz-dpa-case-employee', false, (user) => {
            for (const group of user.groups || []) groupTags.addGroup(group)
        })
        wireUserCombobox('flz-dpa-case-eb-search', 'flz-dpa-case-eb-listbox', 'flz-dpa-case-eb', true)
        openForm.addEventListener('submit', async (event) => {
            event.preventDefault()
            const employeeUid = document.getElementById('flz-dpa-case-employee').value.trim()
            const employeeGroups = Array.from(openForm.querySelectorAll('[name="employeeGroups[]"]')).map((input) => input.value.trim()).filter(Boolean)
            const ebUid = document.getElementById('flz-dpa-case-eb').value.trim()
            // D-Merkmal wird nicht mehr in der Neuaufnahme gesetzt (Button im Fall-Detail).
            const dMarkedEl = document.getElementById('flz-dpa-case-d-marked')
            const hasDMarkedField = !!dMarkedEl && dMarkedEl.type === 'checkbox'
            const reportedAt = document.getElementById('flz-dpa-case-reported').value.trim()
            const complaintAbout = Array.from(openForm.querySelectorAll('[name="complaintAbout[]"]:checked')).map((box) => box.value)
            const keywords = document.getElementById('flz-dpa-case-keywords').value.trim()
            const recordedBy = document.getElementById('flz-dpa-case-recorded-by').value.trim()
            try {
                await api('', {
                    employeeUid,
                    employeeGroups,
                    ebUid,
                    ...(hasDMarkedField ? { dMarked: dMarkedEl.checked } : {}),
                    reportedAt: reportedAt === '' ? null : reportedAt,
                    complaintAbout,
                    keywords: keywords === '' ? null : keywords,
                    recordedBy: recordedBy === '' ? null : recordedBy,
                })
                openForm.reset()
                if (openOverlay) openOverlay.close()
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
