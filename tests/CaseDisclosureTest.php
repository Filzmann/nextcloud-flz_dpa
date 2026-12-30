<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

use OCA\FlzDpa\Domain\CaseDisclosure;
use OCA\FlzDpa\Domain\CaseField;
use OCA\FlzDpa\Domain\DpaParty;

/*
 * Invariante: Nicht-BR-Parteien lesen nur ausdrücklich freigegebene Felder;
 * Argumentation bleibt immer BR-intern. Der Unit-Test beweist diese
 * Freigabepolicy, keine Akteursermittlung oder Endpoint-Autorisierung.
 */
function assertDisclosureSame(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual)
    {
        throw new RuntimeException($message);
    }
}

function expectDisclosureRejection(callable $operation): void
{
    try
    {
        $operation();
    }
    catch (DomainException)
    {
        return;
    }
    throw new RuntimeException('Eine verbotene Freigabe wurde nicht abgewiesen.');
}

$disclosure = new CaseDisclosure();
foreach (CaseField::cases() as $field)
{
    assertDisclosureSame(true, $disclosure->canRead($field, DpaParty::BR), 'BR-Mitglieder dürfen alle Fallfelder lesen.');
    // Der GF-Ablaufbericht ist parteispezifisch für die GF sichtbar; alles andere bleibt ohne Freigabe verborgen.
    assertDisclosureSame($field === CaseField::REPORT_GF, $disclosure->canRead($field, DpaParty::GF), 'Die GF darf ohne Freigabe nur ihren eigenen Ablaufbericht lesen.');
    assertDisclosureSame(false, $disclosure->canRead($field, DpaParty::OTHER), 'Andere Nicht-BR-Mitglieder dürfen ohne Freigabe kein Feld lesen.');
}

foreach (CaseField::cases() as $field)
{
    if ($field === CaseField::ARGUMENTATION || $field === CaseField::REPORT_BR || $field === CaseField::REPORT_GF)
    {
        continue;
    }
    $disclosure->release($field, DpaParty::BR);
    $disclosure->release($field, DpaParty::BR);
    assertDisclosureSame(true, $disclosure->canRead($field, DpaParty::GF), 'Eine ausdrückliche Freigabe muss für die GF wirksam sein.');
    assertDisclosureSame(true, $disclosure->canRead($field, DpaParty::OTHER), 'Eine ausdrückliche Freigabe muss für Nicht-BR-Mitglieder wirksam sein.');
    assertDisclosureSame(false, $disclosure->canRead(CaseField::ARGUMENTATION, DpaParty::GF), 'Die Freigabe eines anderen Felds darf keine Argumentation freigeben.');
    assertDisclosureSame(false, $disclosure->canRead(CaseField::REPORT_BR, DpaParty::GF), 'Die Freigabe eines anderen Felds darf den BR-Ablaufbericht nicht freigeben.');
}

$snapshot = serialize($disclosure);
foreach (DpaParty::cases() as $party)
{
    expectDisclosureRejection(fn () => $disclosure->release(CaseField::ARGUMENTATION, $party));
    expectDisclosureRejection(fn () => $disclosure->release(CaseField::REPORT_BR, $party));
    expectDisclosureRejection(fn () => $disclosure->release(CaseField::REPORT_GF, $party));
    assertDisclosureSame($snapshot, serialize($disclosure), 'Verbotene Freigaben dürfen nichts verändern.');
}
foreach ([DpaParty::GF, DpaParty::OTHER] as $party)
{
    expectDisclosureRejection(fn () => $disclosure->release(CaseField::EMPLOYEE, $party));
    expectDisclosureRejection(fn () => $disclosure->revoke(CaseField::EMPLOYEE, $party));
    assertDisclosureSame($snapshot, serialize($disclosure), 'Nicht-BR-Mitglieder dürfen Freigaben nicht verändern.');
}

$disclosure->revoke(CaseField::EMPLOYEE, DpaParty::BR);
$disclosure->revoke(CaseField::EMPLOYEE, DpaParty::BR);
assertDisclosureSame(false, $disclosure->canRead(CaseField::EMPLOYEE, DpaParty::GF), 'Eine zurückgenommene Freigabe muss wirksam entfallen.');
assertDisclosureSame(false, $disclosure->canRead(CaseField::EMPLOYEE, DpaParty::OTHER), 'Rücknahme betrifft auch andere Nicht-BR-Mitglieder.');
assertDisclosureSame(true, $disclosure->canRead(CaseField::EMPLOYEE, DpaParty::BR), 'Eine Rücknahme entzieht dem BR kein Fallleserecht.');
assertDisclosureSame(true, $disclosure->canRead(CaseField::GF_HOURS, DpaParty::GF), 'Rücknahme eines Feldes darf keine anderen Freigaben verändern.');

echo "CaseDisclosureTest: OK\n";
