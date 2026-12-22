<?php

declare(strict_types=1);

use OCA\FlzDpa\AppInfo\Application;

script(Application::APP_ID, 'admin-demo');
script(Application::APP_ID, 'admin-role-groups');
script(Application::APP_ID, 'admin-statuses');
script(Application::APP_ID, 'admin-extension');
script(Application::APP_ID, 'admin-case-groups');
style(Application::APP_ID, 'admin');

$demoActive = (bool)($_['demoActive'] ?? false);
?>
<section id="flz-dpa-admin" class="section" aria-labelledby="flz-dpa-admin-heading">
    <h2 id="flz-dpa-admin-heading"><?php p($l->t('Filzmann DPA-Fallsteuerung')); ?></h2>
    <?php require __DIR__ . '/partials/backend/panel-role-groups.php'; ?>
    <?php require __DIR__ . '/partials/backend/panel-statuses.php'; ?>
    <?php require __DIR__ . '/partials/backend/panel-extension.php'; ?>
    <?php require __DIR__ . '/partials/backend/panel-case-groups.php'; ?>
    <?php require __DIR__ . '/partials/backend/panel-demo.php'; ?>
</section>
