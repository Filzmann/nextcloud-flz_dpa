<?php
script('flz_dpa','shared/l10n');
script('flz_dpa','shared/app-shell');
script('flz_dpa','shared/components');
script('flz_dpa','shared/overlay');
script('flz_dpa','app');
script('flz_dpa','cases');
style('flz_dpa','app');
?>
<main id="flz-dpa-app" class="flz-app-shell" aria-labelledby="flz-dpa-title">
<?php require __DIR__ . '/partials/frontend/header.php'; ?>
<?php require __DIR__ . '/partials/frontend/panel-cases.php'; ?>
<?php require __DIR__ . '/partials/frontend/panel-pilot.php'; ?>
</main>
