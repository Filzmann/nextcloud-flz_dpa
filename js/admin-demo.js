const translate = (text) => (window.FlzDpa?.l10n?.t ? window.FlzDpa.l10n.t(text) : text)
document.addEventListener('DOMContentLoaded', () => {
    const confirmation = document.getElementById('flz-dpa-demo-confirm')
    const button = document.getElementById('flz-dpa-demo-install')
    const cleanupConfirmation = document.getElementById('flz-dpa-demo-cleanup-confirm')
    const cleanupButton = document.getElementById('flz-dpa-demo-cleanup')
    const notice = document.getElementById('flz-dpa-demo-notice')
    const status = document.getElementById('flz-dpa-demo-status')
    if (!confirmation || !button || !cleanupConfirmation || !cleanupButton || !notice || !status) return

    function setStatus(text) {
        status.textContent = text
    }

    function wireAction(confirmBox, actionButton, path, pendingText, successText, failureText, onSuccess) {
        confirmBox.addEventListener('change', () => { actionButton.disabled = !confirmBox.checked })
        actionButton.addEventListener('click', async () => {
            if (!confirmBox.checked || actionButton.disabled) return
            actionButton.disabled = true
            notice.hidden = false
            notice.textContent = pendingText
            try {
                const response = await fetch(OC.generateUrl(`/apps/flz_dpa${path}`), {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        requesttoken: OC.requestToken,
                    },
                    body: '{"confirmed":true}',
                })
                const result = await response.json()
                if (!response.ok) throw new Error(result.error || failureText)
                notice.textContent = successText(result)
                confirmBox.checked = false
                if (onSuccess) onSuccess(result)
            } catch (error) {
                notice.textContent = error instanceof Error && error.message ? error.message : failureText
                actionButton.disabled = false
            }
        })
    }

    wireAction(
        confirmation,
        button,
        '/api/admin/demo-pack/install',
        translate('Demo-Pack wird installiert …'),
        (result) => `${result.result.cases.length} ${translate('synthetische Demo-DPA-Fälle wurden installiert.')}`,
        translate('Das Demo-Pack konnte nicht installiert werden.'),
        () => setStatus(translate('Demo-Pack ist aktiv.'))
    )
    wireAction(
        cleanupConfirmation,
        cleanupButton,
        '/api/admin/demo-pack/cleanup',
        translate('Demo-Pack wird entfernt …'),
        (result) => `${result.result.deletedCases} ${translate('synthetische Demo-DPA-Fälle wurden entfernt.')}`,
        translate('Das Demo-Pack konnte nicht entfernt werden.'),
        () => setStatus(translate('Demo-Pack ist nicht aktiv.'))
    )
})
