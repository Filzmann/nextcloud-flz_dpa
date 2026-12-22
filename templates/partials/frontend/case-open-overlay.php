<?php

declare(strict_types=1);

/**
 * Aufnahme (Beschwerdeformular) als Overlay (flz_shared ui.Overlay) über der
 * Fallliste. Wird aus panel-cases.php nur für die Partei BR eingebunden.
 */

$caseGroups = is_array($_['caseGroups'] ?? null) ? $_['caseGroups'] : [];
?>
<div id="flz-dpa-case-open-overlay" class="flz-shared-overlay" role="dialog" aria-modal="true" aria-labelledby="flz-dpa-case-open-title" hidden>
    <div class="flz-shared-overlay__panel">
        <div class="flz-shared-overlay__head">
            <h2 id="flz-dpa-case-open-title"><?php p($l->t('Fall eröffnen')); ?></h2>
            <button type="button" id="flz-dpa-case-open-close" class="flz-icon-btn icon icon-close" aria-label="<?php p($l->t('Schließen')); ?>"></button>
        </div>
        <div class="flz-shared-overlay__content">
            <form id="flz-dpa-case-open" class="flz-dpa-case-open" novalidate>
                <fieldset>
                    <legend><?php p($l->t('Betroffene Person')); ?></legend>
                    <p>
                        <label for="flz-dpa-case-employee-search"><?php p($l->t('Kennung der betroffenen Assistenzkraft')); ?></label>
                        <input id="flz-dpa-case-employee-search" type="search" autocomplete="off" role="combobox" aria-expanded="false" aria-controls="flz-dpa-case-employee-listbox" placeholder="<?php p($l->t('Assistenzkraft suchen …')); ?>">
                        <ul id="flz-dpa-case-employee-listbox" role="listbox" hidden></ul>
                        <input id="flz-dpa-case-employee" name="employeeUid" type="hidden" required>
                    </p>
                    <fieldset class="flz-dpa-case-groups">
                        <legend><?php p($l->t('AS-Teams')); ?></legend>
                        <div class="flz-dpa-case-groups-tags">
                            <div id="flz-dpa-case-groups-field" class="flz-dpa-case-groups-field">
                                <div id="flz-dpa-case-groups-badges" class="flz-dpa-case-groups-badges"></div>
                                <input id="flz-dpa-case-groups-search" type="search" autocomplete="off" role="combobox" aria-expanded="false" aria-controls="flz-dpa-case-groups-listbox" aria-label="<?php p($l->t('AS-Team suchen …')); ?>" placeholder="<?php p($l->t('AS-Team suchen …')); ?>">
                            </div>
                            <ul id="flz-dpa-case-groups-listbox" role="listbox" hidden>
                                <?php foreach ($caseGroups as $caseGroup): ?>
                                <li role="option" data-group="<?php p($caseGroup); ?>"><button type="button"><?php p($caseGroup); ?></button></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    </fieldset>
                    <p>
                        <label for="flz-dpa-case-eb-search"><?php p($l->t('Zuständige Einsatzbegleitung (EB)')); ?></label>
                        <input id="flz-dpa-case-eb-search" type="search" autocomplete="off" role="combobox" aria-expanded="false" aria-controls="flz-dpa-case-eb-listbox" placeholder="<?php p($l->t('Einsatzbegleitung suchen …')); ?>">
                        <ul id="flz-dpa-case-eb-listbox" role="listbox" hidden></ul>
                        <input id="flz-dpa-case-eb" name="ebUid" type="hidden" required>
                    </p>
                </fieldset>
                <fieldset>
                    <legend><?php p($l->t('Beschwerde')); ?></legend>
                    <p>
                        <label for="flz-dpa-case-reported"><?php p($l->t('Beschwerdezeitpunkt (optional, ISO 8601)')); ?></label>
                        <input id="flz-dpa-case-reported" name="reportedAt" type="text" autocomplete="off" placeholder="2026-12-20T09:00:00+01:00">
                    </p>
                    <fieldset class="flz-dpa-case-about">
                        <legend><?php p($l->t('Beschwerde über')); ?></legend>
                        <div class="flz-dpa-case-about-grid">
                            <?php foreach (['monthly_volume' => 'Monatliche Arbeitszeit (Arbeitsvolumen)', 'lage_monthly' => 'Lage der Arbeitszeit – monatlich', 'lage_weekly' => 'Lage der Arbeitszeit – wöchentlich', 'lage_daily' => 'Lage der Arbeitszeit – täglich', 'daily_length' => 'Länge der täglichen Arbeitszeit', 'daily_distribution' => 'Verteilung der täglichen Arbeitszeit', 'other' => 'Sonstiges'] as $key => $label): ?>
                            <p>
                                <label for="flz-dpa-case-about-<?php p($key); ?>">
                                    <input id="flz-dpa-case-about-<?php p($key); ?>" name="complaintAbout[]" type="checkbox" value="<?php p($key); ?>">
                                    <?php p($l->t($label)); ?>
                                </label>
                            </p>
                            <?php endforeach; ?>
                        </div>
                    </fieldset>
                    <p class="flz-dpa-case-problem-kind">
                        <span id="flz-dpa-case-problem-kind-label"><?php p($l->t('Problemart')); ?></span>
                        <span class="flz-dpa-case-radio-row" role="radiogroup" aria-labelledby="flz-dpa-case-problem-kind-label">
                            <label><input type="radio" name="problemKind" value=""> —</label>
                            <label><input type="radio" name="problemKind" value="erstproblem"> <?php p($l->t('Erstproblem')); ?></label>
                            <label><input type="radio" name="problemKind" value="folgeproblem"> <?php p($l->t('Folgeproblem')); ?></label>
                            <label><input type="radio" name="problemKind" value="dauerproblem"> <?php p($l->t('Dauerproblem')); ?></label>
                        </span>
                    </p>
                    <p>
                        <label for="flz-dpa-case-d-marked"><?php p($l->t('DPA-AS mit Merkmal „D“')); ?></label>
                        <input id="flz-dpa-case-d-marked" name="dMarked" type="checkbox">
                    </p>
                    <p>
                        <label for="flz-dpa-case-continuation"><?php p($l->t('Weiterführung eines Falls (optional)')); ?></label>
                        <select id="flz-dpa-case-continuation" name="continuationOf">
                            <option value="">—</option>
                        </select>
                    </p>
                    <div id="flz-dpa-case-continuation-fixed" class="flz-dpa-case-continuation-fixed" hidden>
                        <strong><?php p($l->t('Bisherige Beschreibung (fixiert, nur Ergänzungen möglich)')); ?></strong>
                        <div id="flz-dpa-case-continuation-text"></div>
                    </div>
                    <p>
                        <label for="flz-dpa-case-recorded-by"><?php p($l->t('Beschwerde aufgenommen von')); ?></label>
                        <span><?php p(is_string($_['currentUserUid'] ?? null) ? $_['currentUserUid'] : ''); ?></span>
                        <input id="flz-dpa-case-recorded-by" name="recordedBy" type="hidden" value="<?php p(is_string($_['currentUserUid'] ?? null) ? $_['currentUserUid'] : ''); ?>">
                    </p>
                    <p class="flz-dpa-case-keywords-row">
                        <label for="flz-dpa-case-keywords-rte"><?php p($l->t('Stichworte / Anmerkungen zur Beschwerde')); ?></label>
                        <span>
                            <div id="flz-dpa-case-keywords-rte" class="flz-dpa-case-rte" contenteditable="true" role="textbox" aria-multiline="true" data-dpa-rte></div>
                            <input id="flz-dpa-case-keywords" name="keywords" type="hidden">
                        </span>
                    </p>
                </fieldset>
                <p><button id="flz-dpa-case-open-submit" type="submit" class="primary"><?php p($l->t('Fall eröffnen')); ?></button></p>
            </form>
        </div>
    </div>
</div>
