const translate = (text) => (window.FlzDpa?.l10n?.t ? window.FlzDpa.l10n.t(text) : text)
document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('flz-dpa-extension-form')
    const input = document.getElementById('flz-dpa-extension-input')
    const notice = document.getElementById('flz-dpa-extension-notice')
    if (!form || !input || !notice) return

    form.addEventListener('submit', async (event) => {
        event.preventDefault()
        const day = Number.parseInt(input.value, 10)
        notice.hidden = false
        notice.textContent = translate('Stichtag wird gespeichert …')
        try {
            const response = await fetch(OC.generateUrl('/apps/flz_dpa/api/admin/extension-cutoff-day'), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    requesttoken: OC.requestToken,
                },
                body: JSON.stringify({day}),
            })
            const result = await response.json()
            if (!response.ok) throw new Error(result.error || translate('Der Stichtag konnte nicht gespeichert werden.'))
            input.value = String(result.extensionCutoffDay ?? day)
            notice.textContent = translate('Stichtag gespeichert.')
        } catch (error) {
            notice.textContent = error instanceof Error && error.message ? error.message : translate('Der Stichtag konnte nicht gespeichert werden.')
        }
    })
})

document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('flz-dpa-comparison-form')
    const input = document.getElementById('flz-dpa-comparison-input')
    const notice = document.getElementById('flz-dpa-comparison-notice')
    if (!form || !input || !notice) return

    form.addEventListener('submit', async (event) => {
        event.preventDefault()
        const months = Number.parseInt(input.value, 10)
        notice.hidden = false
        notice.textContent = translate('Monatsanzahl wird gespeichert …')
        try {
            const response = await fetch(OC.generateUrl('/apps/flz_dpa/api/admin/comparison-months'), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    requesttoken: OC.requestToken,
                },
                body: JSON.stringify({months}),
            })
            const result = await response.json()
            if (!response.ok) throw new Error(result.error || translate('Die Monatsanzahl konnte nicht gespeichert werden.'))
            input.value = String(result.comparisonMonths ?? months)
            notice.textContent = translate('Monatsanzahl gespeichert.')
        } catch (error) {
            notice.textContent = error instanceof Error && error.message ? error.message : translate('Die Monatsanzahl konnte nicht gespeichert werden.')
        }
    })
})
