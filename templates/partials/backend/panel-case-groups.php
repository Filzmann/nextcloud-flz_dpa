<?php

declare(strict_types=1);

/**
 * ZM-02 Fallgruppen-Whitelist (AppConfig case_groups, komma-separiert):
 * nur diese nativen Gruppen dürfen als Fall geführt werden. Administence durch
 * den DSB; Fallback auf den Nextcloud-Admin, wenn kein DSB benannt ist.
 * Wird aus templates/admin.php via Template-Variable $_['caseGroups'] eingebunden.
 */

$caseGroups = is_array($_['caseGroups'] ?? null) ? $_['caseGroups'] : [];
?>
<section class="flz-dpa-case-groups-panel" aria-labelledby="flz-dpa-case-groups-heading">
    <h3 id="flz-dpa-case-groups-heading"><?php p($l->t('Fallgruppen (Whitelist)')); ?></h3>
    <p><?php p($l->t('Nur Mitglieder dieser nativen Gruppen dürfen als Fall geführt werden. Der Datenschutzbeauftragte administriert die Liste; ist kein DSB benannt, greift der Fallback auf den Nextcloud-Admin. Nicht existierende Gruppen werden abgewiesen.')); ?></p>
    <form id="flz-dpa-case-groups-form" novalidate>
        <p>
            <label for="flz-dpa-case-groups-input"><?php p($l->t('Fallgruppen (komma-separierte Gruppen-IDs)')); ?></label>
            <input id="flz-dpa-case-groups-input" name="groups" type="text" value="<?php p(implode(',', $caseGroups)); ?>" autocomplete="off">
        </p>
        <p>
            <button id="flz-dpa-case-groups-save" type="submit" class="primary"><?php p($l->t('Fallgruppen speichern')); ?></button>
        </p>
    </form>
    <p id="flz-dpa-case-groups-notice" class="flz-dpa-case-groups-notice" role="status" aria-live="polite" hidden></p>
</section>
