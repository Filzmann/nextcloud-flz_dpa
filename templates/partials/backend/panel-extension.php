<?php

declare(strict_types=1);

/**
 * ZM-02 Admin-Konfiguration des Stichtags für DPA-Verlängerungen (AppConfig
 * extension_cutoff_day, Default 15): bis Stichtag gilt die Verlängerung für
 * den aktuellen Monat, danach für den Folgemonat. Wird aus templates/admin.php
 * via Template-Variable $_['extensionCutoffDay'] eingebunden.
 */

$extensionCutoffDay = is_int($_['extensionCutoffDay'] ?? null) ? $_['extensionCutoffDay'] : 15;
$comparisonMonths = is_int($_['comparisonMonths'] ?? null) ? $_['comparisonMonths'] : 6;
?>
<section class="flz-dpa-extension-panel" aria-labelledby="flz-dpa-extension-heading">
    <h3 id="flz-dpa-extension-heading"><?php p($l->t('Stichtag für DPA-Verlängerungen')); ?></h3>
    <p><?php p($l->t('Bis zu diesem Tag des Monats (1–28, Standard 15) gilt eine DPA-Verlängerung für den aktuellen Monat, danach für den Folgemonat.')); ?></p>
    <form id="flz-dpa-extension-form" novalidate>
        <p>
            <label for="flz-dpa-extension-input"><?php p($l->t('Stichtag (Tag des Monats, 1–28)')); ?></label>
            <input id="flz-dpa-extension-input" name="cutoffDay" type="number" min="1" max="28" step="1" value="<?php p((string)$extensionCutoffDay); ?>" autocomplete="off">
        </p>
        <p>
            <button id="flz-dpa-extension-save" type="submit" class="primary"><?php p($l->t('Stichtag speichern')); ?></button>
        </p>
    </form>
    <p id="flz-dpa-extension-notice" class="flz-dpa-extension-notice" role="status" aria-live="polite" hidden></p>
</section>
<section class="flz-dpa-comparison-panel" aria-labelledby="flz-dpa-comparison-heading">
    <h3 id="flz-dpa-comparison-heading"><?php p($l->t('Vergleichszeitraum für weitergeführte Fälle')); ?></h3>
    <p><?php p($l->t('Bei einem weitergeführten Fall wird die Absicherung mit den durchschnittlich tatsächlich gearbeiteten Stunden über die letzten n Monate verglichen (Standard 6).')); ?></p>
    <form id="flz-dpa-comparison-form" novalidate>
        <p>
            <label for="flz-dpa-comparison-input"><?php p($l->t('Anzahl der Monate (1–24)')); ?></label>
            <input id="flz-dpa-comparison-input" name="months" type="number" min="1" max="24" step="1" value="<?php p((string)$comparisonMonths); ?>" autocomplete="off">
        </p>
        <p>
            <button id="flz-dpa-comparison-save" type="submit" class="primary"><?php p($l->t('Monatsanzahl speichern')); ?></button>
        </p>
    </form>
    <p id="flz-dpa-comparison-notice" class="flz-dpa-extension-notice" role="status" aria-live="polite" hidden></p>
</section>
