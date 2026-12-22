<?php

declare(strict_types=1);

/**
 * ZM-02 Fallbereich der Einstiegsseite: Liste, Fall-Eröffnung (nur BR) und
 * Detailansicht mit Aktionen. Wird aus templates/index.php via
 * Template-Variable $_['party'] eingebunden; Rechte werden serverseitig in
 * der API geprüft, die Partei steuert nur die sichtbaren Formulare.
 */

$party = is_string($_['party'] ?? null) ? $_['party'] : '';
$caseGroups = is_array($_['caseGroups'] ?? null) ? $_['caseGroups'] : [];
?>
<section id="flz-dpa-cases" class="flz-dpa-cases" aria-labelledby="flz-dpa-cases-title" data-party="<?php p($party); ?>">
    <h2 id="flz-dpa-cases-title"><?php p($l->t('DPA-Fälle')); ?></h2>
    <p id="flz-dpa-cases-notice" role="status" aria-live="polite" hidden></p>

    <?php if ($party === 'br'): ?>
    <form id="flz-dpa-case-open" class="flz-dpa-case-open" novalidate>
        <h3><?php p($l->t('Fall eröffnen')); ?></h3>
        <p>
            <label for="flz-dpa-case-employee"><?php p($l->t('Kennung der betroffenen Assistenzkraft')); ?></label>
            <input id="flz-dpa-case-employee" name="employeeUid" type="text" required autocomplete="off">
        </p>
        <p>
            <label for="flz-dpa-case-group"><?php p($l->t('Assistenzgruppe')); ?></label>
            <select id="flz-dpa-case-group" name="employeeGroup" required>
                <option value=""><?php p($l->t('Bitte Assistenzgruppe wählen')); ?></option>
                <?php foreach ($caseGroups as $caseGroup): ?>
                <option value="<?php p($caseGroup); ?>"><?php p($caseGroup); ?></option>
                <?php endforeach; ?>
            </select>
        </p>
        <p>
            <label for="flz-dpa-case-eb"><?php p($l->t('Zuständige Einsatzbegleitung (EB)')); ?></label>
            <input id="flz-dpa-case-eb" name="ebUid" type="text" required autocomplete="off">
        </p>
        <p>
            <label for="flz-dpa-case-d-marked"><?php p($l->t('DPA-AS mit Merkmal „D“')); ?></label>
            <input id="flz-dpa-case-d-marked" name="dMarked" type="checkbox">
        </p>
        <p>
            <label for="flz-dpa-case-reported"><?php p($l->t('Beschwerdezeitpunkt (optional, ISO 8601)')); ?></label>
            <input id="flz-dpa-case-reported" name="reportedAt" type="text" autocomplete="off" placeholder="2026-12-20T09:00:00+01:00">
        </p>
        <fieldset>
            <legend><?php p($l->t('Beschwerde über')); ?></legend>
            <?php foreach (['monthly_volume' => 'Monatliche Arbeitszeit (Arbeitsvolumen)', 'lage_monthly' => 'Lage der Arbeitszeit – monatlich', 'lage_weekly' => 'Lage der Arbeitszeit – wöchentlich', 'lage_daily' => 'Lage der Arbeitszeit – täglich', 'daily_length' => 'Länge der täglichen Arbeitszeit', 'daily_distribution' => 'Verteilung der täglichen Arbeitszeit', 'other' => 'Sonstiges'] as $key => $label): ?>
            <p>
                <label for="flz-dpa-case-about-<?php p($key); ?>">
                    <input id="flz-dpa-case-about-<?php p($key); ?>" name="complaintAbout[]" type="checkbox" value="<?php p($key); ?>">
                    <?php p($l->t($label)); ?>
                </label>
            </p>
            <?php endforeach; ?>
        </fieldset>
        <p>
            <label for="flz-dpa-case-problem-kind"><?php p($l->t('Problemart')); ?></label>
            <select id="flz-dpa-case-problem-kind" name="problemKind">
                <option value="">—</option>
                <option value="erstproblem"><?php p($l->t('Erstproblem')); ?></option>
                <option value="folgeproblem"><?php p($l->t('Folgeproblem')); ?></option>
                <option value="dauerproblem"><?php p($l->t('Dauerproblem')); ?></option>
            </select>
        </p>
        <p>
            <label for="flz-dpa-case-keywords"><?php p($l->t('Stichworte / Anmerkungen zur Beschwerde')); ?></label>
            <input id="flz-dpa-case-keywords" name="keywords" type="text" autocomplete="off">
        </p>
        <p>
            <label for="flz-dpa-case-recorded-by"><?php p($l->t('Beschwerde aufgenommen von')); ?></label>
            <input id="flz-dpa-case-recorded-by" name="recordedBy" type="text" autocomplete="off">
        </p>
        <p><button id="flz-dpa-case-open-submit" type="submit" class="primary"><?php p($l->t('Fall eröffnen')); ?></button></p>
    </form>
    <?php endif; ?>

    <h3><?php p($l->t('Fälle')); ?></h3>
    <div class="flz-dpa-table-wrapper">
        <table id="flz-dpa-case-table">
            <thead>
                <tr>
                    <th scope="col"><?php p($l->t('Fall')); ?></th>
                    <th scope="col"><?php p($l->t('Betroffene Person')); ?></th>
                    <th scope="col"><?php p($l->t('Status')); ?></th>
                    <th scope="col"><?php p($l->t('Revision')); ?></th>
                </tr>
            </thead>
            <tbody id="flz-dpa-case-list"></tbody>
        </table>
    </div>
    <p id="flz-dpa-case-empty" hidden><?php p($l->t('Keine Fälle sichtbar.')); ?></p>

    <div id="flz-dpa-case-detail" hidden></div>
</section>
