const translate = (text) => (window.FlzDpa?.l10n?.t ? window.FlzDpa.l10n.t(text) : text)
document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('flz-dpa-case-groups-form')
    const notice = document.getElementById('flz-dpa-case-groups-notice')
    const input = document.getElementById('flz-dpa-case-groups-input')
    if (!form || !notice || !input) return

    form.addEventListener('submit', async (event) => {
        event.preventDefault()
        const groups = input.value.split(',').map((entry) => entry.trim()).filter((entry) => entry !== '')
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
