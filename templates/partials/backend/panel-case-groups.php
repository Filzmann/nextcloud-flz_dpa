<?php

declare(strict_types=1);

/**
 * ZM-02 Fallgruppen-Whitelist (AppConfig case_groups):
 * nur diese nativen Gruppen dürfen als Fall geführt werden. Administence durch
 * den DSB; Fallback auf den Nextcloud-Admin, wenn kein DSB benannt ist.
 * Wird aus templates/admin.php via Template-Variablen eingebunden.
 * Die Eingabe erfolgt als Tag-Feld (Combobox + Badges), kein Freitext.
 */

$caseGroups = is_array($_['caseGroups'] ?? null) ? $_['caseGroups'] : [];
$allGroups = is_array($_['allGroups'] ?? null) ? $_['allGroups'] : $caseGroups;
?>
<section class="flz-dpa-case-groups-panel" aria-labelledby="flz-dpa-case-groups-heading">
    <h3 id="flz-dpa-case-groups-heading"><?php p($l->t('Fallgruppen (Whitelist)')); ?></h3>
    <p><?php p($l->t('Nur Mitglieder dieser nativen Gruppen dürfen als Fall geführt werden. Der Datenschutzbeauftragte administriert die Liste; ist kein DSB benannt, greift der Fallback auf den Nextcloud-Admin. Nicht existierende Gruppen werden abgewiesen.')); ?></p>
    <form id="flz-dpa-case-groups-form" novalidate>
        <fieldset class="flz-dpa-case-groups">
            <legend><?php p($l->t('Fallgruppen')); ?></legend>
            <div class="flz-dpa-case-groups-tags">
                <div id="flz-dpa-case-groups-field" class="flz-dpa-case-groups-field">
                    <div id="flz-dpa-case-groups-badges" class="flz-dpa-case-groups-badges">
                        <?php foreach ($caseGroups as $caseGroup): ?>
                        <span class="flz-dpa-case-group-badge" data-group="<?php p($caseGroup); ?>">
                            <span><?php p($caseGroup); ?></span>
                            <button type="button" data-action="group-remove" aria-label="<?php p($l->t('Fallgruppe entfernen')); ?>">×</button>
                            <input type="hidden" name="groups[]" value="<?php p($caseGroup); ?>">
                        </span>
                        <?php endforeach; ?>
                    </div>
                    <input id="flz-dpa-case-groups-search" name="groups_search" type="search" autocomplete="off" role="combobox" aria-expanded="false" aria-controls="flz-dpa-case-groups-listbox" aria-label="<?php p($l->t('Gruppe suchen …')); ?>" placeholder="<?php p($l->t('Gruppe suchen …')); ?>">
                </div>
                <ul id="flz-dpa-case-groups-listbox" role="listbox" hidden>
                    <?php foreach ($allGroups as $group): ?>
                    <li role="option" data-group="<?php p($group); ?>"<?php if (in_array($group, $caseGroups, true)): ?> hidden<?php endif; ?>><button type="button"><?php p($group); ?></button></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </fieldset>
        <p>
            <button id="flz-dpa-case-groups-save" type="submit" class="primary"><?php p($l->t('Fallgruppen speichern')); ?></button>
        </p>
    </form>
    <p id="flz-dpa-case-groups-notice" class="flz-dpa-case-groups-notice" role="status" aria-live="polite" hidden></p>
</section>
