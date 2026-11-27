const root = document.getElementById('flz-dpa-app')
if (root) {
  const status = document.getElementById('flz-dpa-status')
  if (status) {
    status.textContent = window.FlzDpa.l10n.t('Pilot ZM-02 – DPA-Fallsteuerung: Seite betriebsbereit, fachliche Funktionen folgen.')
  }
}
