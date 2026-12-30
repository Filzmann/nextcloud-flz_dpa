<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';

use OCA\FlzDpa\Domain\DpaActor;
use OCA\FlzDpa\Domain\DpaParty;
use OCA\FlzDpa\Permission\DpaCapability;
use OCA\FlzDpa\Permission\DpaCapabilityService;
use OCA\FlzDpa\Service\DpaCaseService;
use OCA\FlzDpa\Tests\Support\DpaTestContext;

/*
 * Invariante: Jede in der Berechtigungsmatrix projizierte Capability wird
 * serverseitig gegen Fallpartei und objektbezogenen Fallbezug geprüft
 * (deny by default; unbekannte Capability = false). Objektbezogene Prüfungen
 * nutzen einen real über DpaCaseService eröffneten Fall.
 */
function assertCap(bool $expected, bool $actual, string $message): void
{
    if ($expected !== $actual)
    {
        throw new RuntimeException($message);
    }
}

$context = new DpaTestContext();
$caps = new DpaCapabilityService();
$br = new DpaActor('br-user', DpaParty::BR);
$gf = new DpaActor('gf-user', DpaParty::GF);
$eb = new DpaActor('eb-demo', DpaParty::EB);
$other = new DpaActor('employee-demo', DpaParty::OTHER);
$foreignEb = new DpaActor('eb-other', DpaParty::EB);

$service = new DpaCaseService($context->resolver(), $context->timezone(), $context->clock);
$case = $service->openCase('employee-demo', 'assistenten-demo', 'eb-demo', new DateTimeImmutable('2026-12-01T09:00:00+00:00'));

// Parteibasierte Capabilities.
foreach ([DpaCapability::CASE_LIST, DpaCapability::CASE_CREATE, DpaCapability::CASE_MANAGE_WRITE, DpaCapability::CASE_MANAGE_EXECUTE, DpaCapability::CASE_MANAGE_DELETE, DpaCapability::RECORD_BR_HOURS] as $key)
{
    assertCap(true, $caps->can($key, $br), 'BR muss ' . $key . ' besitzen.');
    assertCap(false, $caps->can($key, $gf), 'GF darf ' . $key . ' nicht besitzen.');
    assertCap(false, $caps->can($key, $eb), 'EB darf ' . $key . ' nicht besitzen.');
    assertCap(false, $caps->can($key, $other), 'OTHER darf ' . $key . ' nicht besitzen.');
}
assertCap(true, $caps->can(DpaCapability::RECORD_GF_HOURS, $gf), 'GF muss GF-Stunden erfassen dürfen.');
assertCap(true, $caps->can(DpaCapability::RECORD_GF_HOURS, $br), 'BR muss GF-Stunden erfassen dürfen (Entscheidungspartei).');
assertCap(false, $caps->can(DpaCapability::RECORD_GF_HOURS, $eb), 'EB darf keine GF-Stunden erfassen.');
foreach ([$br, $gf, $eb, $other] as $actor)
{
    assertCap(true, $caps->can(DpaCapability::CASE_READ, $actor), 'Jeder DPA-Akteur muss Fälle lesen dürfen: ' . $actor->uid);
}
assertCap(true, $caps->can(DpaCapability::CONTRIBUTE_EXECUTE, $br), 'BR muss Abschluss mitbestätigen dürfen.');
assertCap(true, $caps->can(DpaCapability::CONTRIBUTE_EXECUTE, $gf), 'GF muss Wiedereröffnung mitbestätigen dürfen.');
assertCap(false, $caps->can(DpaCapability::CONTRIBUTE_EXECUTE, $other), 'OTHER darf nicht mitbestätigen.');

// Objektbezogene Capabilities: eigener Fall / zugeordnete EB.
assertCap(true, $caps->can(DpaCapability::CONTRIBUTE_WRITE, $other, $case), 'DPA-Mitglied muss Beiträge zum eigenen Fall erfassen dürfen.');
assertCap(true, $caps->can(DpaCapability::CONTRIBUTE_WRITE, $br, $case), 'BR darf Beiträge verwalten.');
assertCap(true, $caps->can(DpaCapability::EB_STATEMENT, $eb, $case), 'Die zugeordnete EB muss die Stellungnahme abgeben dürfen.');
assertCap(false, $caps->can(DpaCapability::EB_STATEMENT, $foreignEb, $case), 'Eine nicht zugeordnete EB darf keine Stellungnahme abgeben.');
assertCap(false, $caps->can(DpaCapability::EB_STATEMENT, $eb, null), 'Ohne Fallbezug darf keine EB-Stellungnahme möglich sein.');
assertCap(false, $caps->can(DpaCapability::CONTRIBUTE_WRITE, $other, null), 'Ohne Fallbezug darf kein objektbezogener Beitrag möglich sein.');

// Deny by default: unbekannte Capability.
assertCap(false, $caps->can('flz_dpa.unknown', $br), 'Unbekannte Capability muss verweigert werden.');

// assert() wirft DomainException bei fehlender Capability.
try
{
    $caps->assert(DpaCapability::CASE_MANAGE_EXECUTE, $gf, $case);
    throw new RuntimeException('assert() muss bei fehlender Capability eine DomainException werfen.');
}
catch (DomainException)
{
}
$caps->assert(DpaCapability::CASE_MANAGE_EXECUTE, $br, $case);

echo "DpaCapabilityServiceTest: OK\n";
