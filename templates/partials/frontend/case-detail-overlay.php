<?php

declare(strict_types=1);

/**
 * Fall-Detail als Overlay (flz_shared ui.Overlay): Klick auf einen Fall in der
 * Liste öffnet das Overlay mit der sortiert dargestellten Fallansicht.
 */
?>
<div id="flz-dpa-case-detail-overlay" class="flz-shared-overlay" role="dialog" aria-modal="true" aria-labelledby="flz-dpa-case-detail-title" hidden>
    <div class="flz-shared-overlay__panel">
        <div class="flz-shared-overlay__head">
            <h2 id="flz-dpa-case-detail-title"><?php p($l->t('Fall')); ?></h2>
            <button type="button" id="flz-dpa-case-detail-close" class="flz-icon-btn icon icon-close" aria-label="<?php p($l->t('Schließen')); ?>"></button>
        </div>
        <div class="flz-shared-overlay__content">
            <div id="flz-dpa-case-detail-content"></div>
        </div>
    </div>
</div>
