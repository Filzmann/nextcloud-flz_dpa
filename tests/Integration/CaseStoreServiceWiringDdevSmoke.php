<?php

declare(strict_types=1);

if (!defined('OC_CONSOLE')) define('OC_CONSOLE', true);
require dirname(__DIR__, 4) . '/lib/base.php';

use OCA\FlzDpa\Service\DpaCaseStoreService;

/**
 * DI-Wiring-Pruefung: DpaCaseStoreService muss ueber den App-Container
 * konstruierbar sein (registerService in Application.php).
 * Regression: Argument #7 ($caseGroups) bekam fälschlich DpaCapabilityService,
 * wodurch /apps/flz_dpa/api/cases mit 500 antwortete.
 */

$assert = static function (bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
};

\OC_App::loadApp('flz_dpa');

$app = new \OCA\FlzDpa\AppInfo\Application();
$service = $app->getContainer()->get(DpaCaseStoreService::class);
$assert($service instanceof DpaCaseStoreService, 'DpaCaseStoreService wurde nicht aus dem App-Container aufgeloest.');

$ref = new ReflectionProperty(DpaCaseStoreService::class, 'caseGroups');
$groups = $ref->getValue($service);
$assert(is_array($groups), 'caseGroups muss ein Array sein (Argument #7 des Konstruktors).');

echo "CaseStoreServiceWiringDdevSmoke: OK\n";
