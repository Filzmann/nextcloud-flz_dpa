<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

use OCA\FlzDpa\Domain\CaseLifecycle;

/*
 * Invariante: Abschluss und Wiederöffnung benötigen beide DPA-Parteien.
 * Der Unit-Test beweist den Zustandswechsel und ausbleibende Änderungen bei
 * ungültigen Bestätigungen. Gruppenrechte, Persistenz, Monatswerte, Pausen,
 * Audit und Retention gehören nicht zu diesem begrenzten Modellnachweis.
 */
function assertLifecycleSame(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual)
    {
        throw new RuntimeException($message);
    }
}

function expectLifecycleRejection(callable $operation): void
{
    try
    {
        $operation();
    }
    catch (InvalidArgumentException | DomainException)
    {
        return;
    }
    throw new RuntimeException('Die ungültige Bestätigung wurde nicht abgewiesen.');
}

function lifecycleSnapshot(CaseLifecycle $case): array
{
    return [
        $case->status(),
        $case->closedAt(),
        $case->pendingParties(),
    ];
}

$first = new DateTimeImmutable('2026-12-01T10:00:00+01:00');
$second = new DateTimeImmutable('2026-12-02T10:00:00+01:00');

foreach ([['br', 'gf'], ['gf', 'br']] as [$firstParty, $secondParty])
{
    $case = new CaseLifecycle();
    assertLifecycleSame('active', $case->status(), 'Ein neuer Fall muss aktiv sein.');
    assertLifecycleSame(null, $case->closedAt(), 'Ein neuer Fall besitzt kein Abschlussdatum.');
    $case->confirmClosure($firstParty, $first);
    assertLifecycleSame('active', $case->status(), 'Eine Partei allein darf nicht abschließen.');
    assertLifecycleSame(null, $case->closedAt(), 'Eine einzelne Bestätigung darf keine Löschfrist auslösen.');
    assertLifecycleSame([$firstParty], $case->pendingParties(), 'Die erste Partei muss vorgemerkt sein.');

    $snapshot = lifecycleSnapshot($case);
    $case->confirmClosure($firstParty, $second);
    assertLifecycleSame($snapshot, lifecycleSnapshot($case), 'Eine wiederholte Bestätigung ersetzt die andere Partei nicht.');

    $case->confirmClosure($secondParty, $second);
    assertLifecycleSame('closed', $case->status(), 'Erst beide Parteien schließen gemeinsam ab.');
    assertLifecycleSame($second, $case->closedAt(), 'Das Abschlussdatum entsteht bei der zweiten Bestätigung.');
    assertLifecycleSame([], $case->pendingParties(), 'Ein abgeschlossener Wechsel hinterlässt keine offenen Stimmen.');

    $snapshot = lifecycleSnapshot($case);
    expectLifecycleRejection(fn () => $case->confirmClosure($firstParty, $second));
    assertLifecycleSame($snapshot, lifecycleSnapshot($case), 'Eine falsche Ausgangslage darf den Abschluss nicht verändern.');

    $case->confirmReopening($secondParty);
    assertLifecycleSame('closed', $case->status(), 'Eine Partei allein darf nicht wieder öffnen.');
    assertLifecycleSame($second, $case->closedAt(), 'Der Abschluss bleibt bis zur gemeinsamen Wiederöffnung bestehen.');
    $snapshot = lifecycleSnapshot($case);
    $case->confirmReopening($secondParty);
    assertLifecycleSame($snapshot, lifecycleSnapshot($case), 'Eine doppelte Wiederöffnungsbestätigung reicht nicht.');
    $case->confirmReopening($firstParty);
    assertLifecycleSame('active', $case->status(), 'Beide Parteien öffnen den Fall wieder.');
    assertLifecycleSame(null, $case->closedAt(), 'Ein wieder geöffneter Fall ist nicht mehr abgeschlossen.');
    assertLifecycleSame([], $case->pendingParties(), 'Wiederöffnung übernimmt keine alten Bestätigungen.');

    $case->confirmClosure($firstParty, $first);
    assertLifecycleSame('active', $case->status(), 'Alte Bestätigungen dürfen keinen erneuten Abschluss ermöglichen.');
}

$case = new CaseLifecycle();
foreach (['', 'admin', 'BR', 'employee'] as $party)
{
    $snapshot = lifecycleSnapshot($case);
    expectLifecycleRejection(fn () => $case->confirmClosure($party, $first));
    expectLifecycleRejection(fn () => $case->confirmReopening($party));
    assertLifecycleSame($snapshot, lifecycleSnapshot($case), 'Unbekannte Parteien dürfen keinen Zustand ändern.');
}
expectLifecycleRejection(fn () => $case->confirmReopening('br'));
assertLifecycleSame(['active', null, []], lifecycleSnapshot($case), 'Ein aktiver Fall kann nicht erneut geöffnet werden.');

$case->confirmClosure('br', $second);
$snapshot = lifecycleSnapshot($case);
expectLifecycleRejection(fn () => $case->confirmClosure('gf', $first));
assertLifecycleSame($snapshot, lifecycleSnapshot($case), 'Eine rückdatierte Bestätigung darf den Zustand nicht verändern.');
$case->confirmClosure('gf', $second);
$snapshot = lifecycleSnapshot($case);
expectLifecycleRejection(fn () => $case->confirmReopening('admin'));
assertLifecycleSame($snapshot, lifecycleSnapshot($case), 'Eine unbekannte Partei darf auch einen geschlossenen Fall nicht ändern.');

$pausedCase = new CaseLifecycle();
$pausedCase->confirmClosure('br', $first);
$pausedCase->pause();
assertLifecycleSame(['paused', null, []], lifecycleSnapshot($pausedCase), 'Pausierung muss den aktiven Stand und offene Abschlussbestätigungen ablösen.');
$pausedCase->confirmClosure('gf', $second);
assertLifecycleSame('paused', $pausedCase->status(), 'Eine alte Bestätigung darf keinen pausierten Fall abschließen.');
$snapshot = lifecycleSnapshot($pausedCase);
$pausedCase->pause();
assertLifecycleSame($snapshot, lifecycleSnapshot($pausedCase), 'Eine wiederholte unveränderte Pause darf keine neue Bestätigung verwerfen.');
$pausedCase->resume();
assertLifecycleSame(['active', null, []], lifecycleSnapshot($pausedCase), 'Fortsetzung muss einen aktiven Stand ohne alte Bestätigungen herstellen.');
$pausedCase->pause();
$pausedCase->confirmClosure('br', $first);
$pausedCase->confirmClosure('gf', $second);
assertLifecycleSame('closed', $pausedCase->status(), 'Auch ein pausierter Fall darf gemeinsam abgeschlossen werden.');
$snapshot = lifecycleSnapshot($pausedCase);
expectLifecycleRejection(fn () => $pausedCase->pause());
expectLifecycleRejection(fn () => $pausedCase->resume());
assertLifecycleSame($snapshot, lifecycleSnapshot($pausedCase), 'Pause und Fortsetzung dürfen die gemeinsame Wiederöffnung nicht umgehen.');

// Explizite Rücknahme offener Bestätigungen: eine Partei kann ihre eigene offene
// Abschluss- oder Wiedereröffnungsbestätigung zurücknehmen; ohne offene Bestätigung
// bleibt der Zustand unverändert, der Abschluss selbst bleibt unberührt.
$withdraw = new CaseLifecycle();
$withdraw->confirmClosure('br', $first);
assertLifecycleSame(['br'], $withdraw->pendingParties(), 'BR-Bestätigung muss vorgemerkt sein.');
$withdraw->withdrawConfirmation('br');
assertLifecycleSame([], $withdraw->pendingParties(), 'Rücknahme muss die offene Bestätigung entfernen.');
assertLifecycleSame('active', $withdraw->status(), 'Rücknahme darf nicht abschließen.');
$snapshot = lifecycleSnapshot($withdraw);
$withdraw->withdrawConfirmation('br');
assertLifecycleSame($snapshot, lifecycleSnapshot($withdraw), 'Rücknahme ohne offene Bestätigung ist eine No-Op.');
expectLifecycleRejection(fn () => $withdraw->withdrawConfirmation('admin'));
$withdraw->confirmClosure('br', $first);
$withdraw->confirmClosure('gf', $second);
assertLifecycleSame('closed', $withdraw->status(), 'Gemeinsamer Abschluss muss gelingen.');
$snapshot = lifecycleSnapshot($withdraw);
$withdraw->withdrawConfirmation('gf');
assertLifecycleSame($snapshot, lifecycleSnapshot($withdraw), 'Eine geschlossene Bestätigung darf nicht zurückgenommen werden.');
$reopen = new CaseLifecycle();
$reopen->confirmClosure('br', $first);
$reopen->confirmClosure('gf', $second);
$reopen->confirmReopening('br');
assertLifecycleSame(['br'], $reopen->pendingParties(), 'Wiedereröffnungs-Bestätigung muss vorgemerkt sein.');
$reopen->withdrawConfirmation('br');
assertLifecycleSame([], $reopen->pendingParties(), 'Rücknahme muss die Wiedereröffnungs-Bestätigung entfernen.');
assertLifecycleSame('closed', $reopen->status(), 'Rücknahme darf den Abschluss nicht aufheben.');

// Konfigurierbare zusätzliche Status: nur konfigurierte Zusatzstatus sind als
// nicht-abgeschlossener Zustand erlaubt; "closed" bleibt Systemstatus.
$custom = new CaseLifecycle(['langzeit']);
$custom->setAdditionalStatus('langzeit');
assertLifecycleSame('langzeit', $custom->status(), 'Konfigurierter Zusatzstatus muss gesetzt werden.');
expectLifecycleRejection(fn () => $custom->setAdditionalStatus('closed'));
expectLifecycleRejection(fn () => $custom->setAdditionalStatus('unbekannt'));
assertLifecycleSame('langzeit', $custom->status(), 'Unbekannte Status dürfen nicht gesetzt werden.');
$custom->pause();
assertLifecycleSame('paused', $custom->status(), 'Pause muss auch aus einem Zusatzstatus möglich sein.');
$custom->resume();
$custom->setAdditionalStatus('langzeit');
$custom->confirmClosure('br', $first);
$custom->confirmClosure('gf', $second);
assertLifecycleSame('closed', $custom->status(), 'Auch ein Zusatzstatus-Fall darf gemeinsam abgeschlossen werden.');
$restored = CaseLifecycle::fromSnapshot($custom->snapshot(), ['langzeit']);
assertLifecycleSame('closed', $restored->status(), 'Snapshot-Roundtrip muss Zusatzstatus kennen.');
$activeCustom = new CaseLifecycle(['langzeit']);
$activeCustom->setAdditionalStatus('langzeit');
$restoredActive = CaseLifecycle::fromSnapshot($activeCustom->snapshot(), ['langzeit']);
assertLifecycleSame('langzeit', $restoredActive->status(), 'Aktiver Zusatzstatus muss den Roundtrip überleben.');
expectLifecycleRejection(fn () => CaseLifecycle::fromSnapshot($activeCustom->snapshot(), []));
assertLifecycleSame('active', (new CaseLifecycle())->status(), 'Ohne Zusatzstatus bleibt der Systemstatus aktiv.');

echo "CaseLifecycleTest: OK\n";
