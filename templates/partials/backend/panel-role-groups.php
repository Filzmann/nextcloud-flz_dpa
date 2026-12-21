<?php

declare(strict_types=1);

/**
 * ZM-02 Admin-Gruppenkonfiguration: native Gruppen-IDs der Fallrollen
 * (role_group_{dpa,br,gf,dpo}). Wird aus templates/admin.php via
 * Template-Variable $_['roleGroups'] eingebunden; leer = keine Zuordnung,
 * ohne gültige Zuordnung erteilt die App keine Fallrolle (deny by default).
 */

$roleGroups = is_array($_['roleGroups'] ?? null) ? $_['roleGroups'] : ['dpa' => '', 'br' => '', 'gf' => '', 'dpo' => ''];
$roleLabels = [
    'dpa' => 'Dienstplanausschuss (DPA)',
    'br' => 'Betriebsrat (BR)',
    'gf' => 'Geschäftsführung (GF)',
    'dpo' => 'Datenschutzbeauftragte (DSB)',
    'eb' => 'Einsatzbegleitung (EB)',
];
?>
<section class="flz-dpa-role-groups-panel" aria-labelledby="flz-dpa-role-groups-heading">
    <h3 id="flz-dpa-role-groups-heading"><?php p($l->t('Fallrollen – Gruppenzuordnung')); ?></h3>
    <p><?php p($l->t('Ordnen Sie jeder Fallrolle die native Nextcloud-Gruppe zu, deren Mitglieder die Rolle erhalten. Leer bedeutet: keine Zuordnung, die App erteilt dann keine Fallrolle. Nicht existierende Gruppen werden abgewiesen.')); ?></p>
    <form id="flz-dpa-role-groups-form" novalidate>
        <?php foreach ($roleLabels as $role => $label): ?>
        <p>
            <label for="flz-dpa-role-group-<?php p($role); ?>"><?php p($l->t($label)); ?></label>
            <input id="flz-dpa-role-group-<?php p($role); ?>" name="<?php p($role); ?>" type="text" value="<?php p($roleGroups[$role] ?? ''); ?>" autocomplete="off">
        </p>
        <?php endforeach; ?>
        <p>
            <button id="flz-dpa-role-groups-save" type="submit" class="primary"><?php p($l->t('Gruppenzuordnung speichern')); ?></button>
        </p>
    </form>
    <p id="flz-dpa-role-groups-notice" class="flz-dpa-role-groups-notice" role="status" aria-live="polite" hidden></p>
</section>
