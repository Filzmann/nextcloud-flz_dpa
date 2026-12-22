<?php

declare(strict_types=1);

/**
 * ZM-02 Fallbereich der Einstiegsseite: Liste, Fall-Eröffnung (nur BR) und
 * Detailansicht mit Aktionen. Wird aus templates/index.php via
 * Template-Variable $_['party'] eingebunden; Rechte werden serverseitig in
 * der API geprüft, die Partei steuert nur die sichtbaren Formulare.
 */

$party = is_string($_['party'] ?? null) ? $_['party'] : '';
$comparisonMonths = is_int($_['comparisonMonths'] ?? null) ? $_['comparisonMonths'] : 6;
?>
<section id="flz-dpa-cases" class="flz-dpa-cases" aria-labelledby="flz-dpa-cases-title" data-party="<?php p($party); ?>" data-comparison-months="<?php p((string)$comparisonMonths); ?>">
    <h2 id="flz-dpa-cases-title"><?php p($l->t('DPA-Fälle')); ?></h2>
    <p id="flz-dpa-cases-notice" role="status" aria-live="polite" hidden></p>

    <?php if ($party === 'br'): ?>
    <p><button id="flz-dpa-case-open-trigger" type="button" class="primary" aria-haspopup="dialog"><?php p($l->t('Fall eröffnen')); ?></button></p>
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
    <p id="flz-dpa-case-more" hidden><button id="flz-dpa-case-more-button" type="button"><?php p($l->t('Weitere laden')); ?></button></p>
    <p id="flz-dpa-case-empty" hidden><?php p($l->t('Keine Fälle sichtbar.')); ?></p>

    <?php require __DIR__ . '/case-detail-overlay.php'; ?>

    <?php if ($party === 'br'): ?>
    <?php require __DIR__ . '/case-open-overlay.php'; ?>
    <?php endif; ?>
</section>
