const translate = (text) => (window.FlzDpa?.l10n?.t ? window.FlzDpa.l10n.t(text) : text)
document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('flz-dpa-role-groups-form')
    const notice = document.getElementById('flz-dpa-role-groups-notice')
    if (!form || !notice) return

    form.addEventListener('submit', async (event) => {
        event.preventDefault()
        const roles = ['dpa', 'br', 'gf', 'dpo', 'eb']
        const groups = {}
        for (const role of roles) {
            const input = document.getElementById(`flz-dpa-role-group-${role}`)
            if (!input) return
            groups[role] = input.value.trim()
        }
        notice.hidden = false
        notice.textContent = translate('Gruppenzuordnung wird gespeichert …')
        try {
            const response = await fetch(OC.generateUrl('/apps/flz_dpa/api/admin/role-groups'), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    requesttoken: OC.requestToken,
                },
                body: JSON.stringify({groups}),
            })
            const result = await response.json()
            if (!response.ok) throw new Error(result.error || translate('Die Gruppenzuordnung konnte nicht gespeichert werden.'))
            notice.textContent = translate('Gruppenzuordnung gespeichert.')
        } catch (error) {
            notice.textContent = error instanceof Error && error.message ? error.message : translate('Die Gruppenzuordnung konnte nicht gespeichert werden.')
        }
    })
})
