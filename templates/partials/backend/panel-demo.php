<?php

declare(strict_types=1);

/**
 * DC-01 Demo-Pack: Admin-Sektion mit Statusanzeige und Install-/Cleanup-Buttons.
 * Wird aus templates/admin.php via Template-Variable $_['demoActive'] eingebunden.
 */

$demoActive = (bool)($_['demoActive'] ?? false);
?>
<section class="flz-dpa-demo-panel" aria-labelledby="flz-dpa-demo-heading">
    <h3 id="flz-dpa-demo-heading"><?php p($l->t('Demo-Pack')); ?></h3>
    <p><?php p($l->t('Das Pack legt zwei synthetische Demo-DPA-Fälle des Demokontos flz-demo-dpa-br an und provisioniert die Demokonten flz-demo-dpa-br und flz-demo-dpa-gf in der Demo-Gruppe flz-demo-dpa. Alle Demo-Daten sind synthetisch und als solche erkennbar; es werden keine realen Personendaten verarbeitet. Es wird ausschließlich nach dieser Bestätigung installiert.')); ?></p>
    <p><?php p($l->t('Fremde Konten, Gruppen und Fälle werden vor der ersten Änderung abgewiesen und beim Aufräumen nicht berührt.')); ?></p>
    <p id="flz-dpa-demo-status" class="flz-dpa-demo-status" role="status" aria-live="polite"><?php p($demoActive ? $l->t('Demo-Pack ist aktiv.') : $l->t('Demo-Pack ist nicht aktiv.')); ?></p>
    <p id="flz-dpa-demo-notice" class="flz-dpa-demo-notice" role="status" aria-live="polite" hidden></p>
    <p>
        <label for="flz-dpa-demo-confirm"><input id="flz-dpa-demo-confirm" type="checkbox"> <?php p($l->t('Ich bestätige die Installation synthetischer Demodaten.')); ?></label>
    </p>
    <p>
        <button id="flz-dpa-demo-install" type="button" class="primary" disabled><?php p($l->t('DPA-Demo-Pack installieren')); ?></button>
    </p>
    <p>
        <label for="flz-dpa-demo-cleanup-confirm"><input id="flz-dpa-demo-cleanup-confirm" type="checkbox"> <?php p($l->t('Ich bestätige die Entfernung der synthetischen Demodaten.')); ?></label>
    </p>
    <p>
        <button id="flz-dpa-demo-cleanup" type="button" disabled><?php p($l->t('DPA-Demo-Pack entfernen')); ?></button>
    </p>
</section>
