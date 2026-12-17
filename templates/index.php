<?php
script('flz_dpa','shared/l10n');
script('flz_dpa','app');
style('flz_dpa','app');
?>
<main id="flz-dpa-app" aria-labelledby="flz-dpa-title">
  <div class="orgsuite-host" data-orgsuite data-suite="flz" data-current-app="flz_dpa"></div>
  <header>
    <h1 id="flz-dpa-title"><?php p($l->t('DPA-Fallsteuerung')); ?></h1>
    <p id="flz-dpa-status" role="status"><?php p($l->t('Pilot – noch keine fachlichen Funktionen.')); ?></p>
  </header>
  <section aria-labelledby="flz-dpa-pilot-title">
    <h2 id="flz-dpa-pilot-title"><?php p($l->t('Pilot (ZM-02)')); ?></h2>
    <p><?php p($l->t('Diese App ist ein Pilot für die Vormerkung ZM-02 im systemweiten Zukunftsplan. Fachliche Funktionen werden erst nach den offenen Entscheidungen in ROADMAP.md umgesetzt.')); ?></p>
  </section>
</main>
