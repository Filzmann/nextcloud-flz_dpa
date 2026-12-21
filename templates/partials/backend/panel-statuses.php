<?php

declare(strict_types=1);

/**
 * ZM-02 Admin-Konfiguration zusätzlicher Fallstatus (AppConfig
 * additional_statuses, komma-separiert). "active", "paused" und "closed"
 * bleiben Systemstatus. Wird aus templates/admin.php via Template-Variable
 * $_['additionalStatuses'] eingebunden.
 */

$additionalStatuses = is_array($_['additionalStatuses'] ?? null) ? $_['additionalStatuses'] : [];
?>
<section class="flz-dpa-statuses-panel" aria-labelledby="flz-dpa-statuses-heading">
    <h3 id="flz-dpa-statuses-heading"><?php p($l->t('Zusätzliche Fallstatus')); ?></h3>
    <p><?php p($l->t('Zusätzliche Status neben den Systemstatus aktiv, pausiert und abgeschlossen. Komma-separiert, nur Kleinbuchstaben, Ziffern, - und _ (2–32 Zeichen). Der Systemstatus „abgeschlossen“ bleibt unveränderlich.')); ?></p>
    <form id="flz-dpa-statuses-form" novalidate>
        <p>
            <label for="flz-dpa-statuses-input"><?php p($l->t('Zusatzstatus (komma-separiert)')); ?></label>
            <input id="flz-dpa-statuses-input" name="statuses" type="text" value="<?php p(implode(',', $additionalStatuses)); ?>" autocomplete="off">
        </p>
        <p>
            <button id="flz-dpa-statuses-save" type="submit" class="primary"><?php p($l->t('Zusatzstatus speichern')); ?></button>
        </p>
    </form>
    <p id="flz-dpa-statuses-notice" class="flz-dpa-statuses-notice" role="status" aria-live="polite" hidden></p>
</section>
