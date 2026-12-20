const translate = (text) => (window.FlzDpa?.l10n?.t ? window.FlzDpa.l10n.t(text) : text)
document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('flz-dpa-statuses-form')
    const input = document.getElementById('flz-dpa-statuses-input')
    const notice = document.getElementById('flz-dpa-statuses-notice')
    if (!form || !input || !notice) return

    form.addEventListener('submit', async (event) => {
        event.preventDefault()
        const statuses = input.value.split(',').map(s => s.trim()).filter(s => s !== '')
        notice.hidden = false
        notice.textContent = translate('Zusatzstatus werden gespeichert …')
        try {
            const response = await fetch(OC.generateUrl('/apps/flz_dpa/api/admin/additional-statuses'), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    requesttoken: OC.requestToken,
                },
                body: JSON.stringify({statuses}),
            })
            const result = await response.json()
            if (!response.ok) throw new Error(result.error || translate('Die Zusatzstatus konnten nicht gespeichert werden.'))
            notice.textContent = translate('Zusatzstatus gespeichert.')
        } catch (error) {
            notice.textContent = error instanceof Error && error.message ? error.message : translate('Die Zusatzstatus konnten nicht gespeichert werden.')
        }
    })
})
