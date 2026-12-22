<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

use OCA\FlzDpa\Domain\CaseDisclosure;
use OCA\FlzDpa\Domain\CaseField;
use OCA\FlzDpa\Domain\CaseFile;
use OCA\FlzDpa\Domain\CaseLifecycle;
use OCA\FlzDpa\Domain\CaseMonthlyHours;
use OCA\FlzDpa\Domain\DpaParty;
use OCA\FlzDpa\Service\DpaCaseService;
use OCA\FlzDpa\Tests\Support\DpaTestContext;

/* Invariante: Persistenzzustand erhält Werte und Schutzgrenzen; ungültige
 * Zustände werden explizit abgewiesen. Dieser Roundtrip prüft echte Domain-
 * Hydration, noch keine Datenbank oder öffentliche Import-Schnittstelle. */
function assertPersistenceSame(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual)
    {
        throw new RuntimeException($message);
    }
}

function expectPersistenceRejection(callable $operation): void
{
    try
    {
        $operation();
    }
    catch (InvalidArgumentException)
    {
        return;
    }
    throw new RuntimeException('Ein ungültiger Persistenzzustand wurde akzeptiert.');
}

$first = new DateTimeImmutable('2026-12-01T10:00:00.123456+01:00');
$second = new DateTimeImmutable('2026-12-04T10:00:00.654321+01:00');
$lifecycle = new CaseLifecycle();
$lifecycle->confirmClosure('br', $first);
$lifecycle->confirmClosure('gf', $second);
$restored = CaseLifecycle::fromSnapshot($lifecycle->snapshot());
assertPersistenceSame('closed', $restored->status(), 'Der geschlossene Zustand muss den Persistenz-Roundtrip überstehen.');
assertPersistenceSame($second->format('c.u'), $restored->closedAt()?->format('c.u'), 'Zeitpunkt und Präzision müssen erhalten bleiben.');
$restored->confirmReopening('gf');
$restored = CaseLifecycle::fromSnapshot($restored->snapshot());
$restored->confirmReopening('br');
assertPersistenceSame('active', $restored->status(), 'Offene gemeinsame Bestätigungen müssen nach Hydration weiterhin genau einmal zählen.');
$restored->pause();
$restored->confirmClosure('gf', $first);
$pending = $restored->snapshot();
$restored = CaseLifecycle::fromSnapshot($pending);
$restored->confirmClosure('br', $second);
assertPersistenceSame('closed', $restored->status(), 'Eine gültige offene Bestätigung eines pausierten Falls muss fortsetzbar bleiben.');
foreach ([
    array_replace($pending, ['status' => 'unknown']),
    array_replace($pending, ['closed_at' => $second->format('Y-m-d\TH:i:s.uP')]),
    array_replace($pending, ['pending_parties' => ['br', 'gf']]),
    array_replace($pending, ['pending_parties' => ['other']]),
    array_replace($pending, ['first_confirmation_at' => null]),
    array_replace($pending, ['first_confirmation_at' => '2026-02-30T00:00:00.000000+00:00']),
    $pending + ['unknown' => true],
] as $invalid)
{
    expectPersistenceRejection(fn () => CaseLifecycle::fromSnapshot($invalid));
}

$hours = new CaseMonthlyHours();
$hours->recordBrHours('2026-12', 12345);
$hours->recordGfHours('2027-01', 0);
$restoredHours = CaseMonthlyHours::fromSnapshot($hours->snapshot());
assertPersistenceSame($hours->forMonth('2026-12'), $restoredHours->forMonth('2026-12'), 'BR-Werte und unbekannte GF-Werte müssen erhalten bleiben.');
assertPersistenceSame($hours->forMonth('2027-01'), $restoredHours->forMonth('2027-01'), 'Null Stunden dürfen beim Roundtrip nicht zu unbekannten Werten werden.');
foreach ([
    ['2026-13' => ['br_hundredths' => 100, 'gf_hundredths' => null]],
    ['2026-12' => ['br_hundredths' => -1, 'gf_hundredths' => null]],
    ['2026-12' => ['br_hundredths' => '12345', 'gf_hundredths' => null]],
    ['2026-12' => ['br_hundredths' => null, 'gf_hundredths' => null]],
    ['2026-12' => ['br_hundredths' => 100, 'gf_hundredths' => null, 'extra' => 1]],
] as $invalid)
{
    expectPersistenceRejection(fn () => CaseMonthlyHours::fromSnapshot($invalid));
}

$disclosure = new CaseDisclosure();
$disclosure->release(CaseField::EMPLOYEE, DpaParty::BR);
$restoredDisclosure = CaseDisclosure::fromSnapshot($disclosure->snapshot());
assertPersistenceSame(true, $restoredDisclosure->canRead(CaseField::EMPLOYEE, DpaParty::GF), 'Eine ausdrückliche Freigabe muss erhalten bleiben.');
assertPersistenceSame(false, $restoredDisclosure->canRead(CaseField::ARGUMENTATION, DpaParty::GF), 'Hydration darf private Argumentation nicht veröffentlichen.');
foreach ([['argumentation'], ['unknown'], ['employee', 'employee'], ['key' => 'employee']] as $invalid)
{
    expectPersistenceRejection(fn () => CaseDisclosure::fromSnapshot($invalid));
}

$context = new DpaTestContext();
$service = new DpaCaseService($context->resolver(), $context->timezone(), $context->clock);
$file = $service->openCase('employee-snapshot-demo', 'assistenten-demo', 'eb-demo', $first);
$service->recordBrHours($file, $file->revision(), '2026-12', 12345);
$service->addContribution($file, $file->revision(), CaseField::ARGUMENTATION, 'Synthetische private Argumentation');
$service->addContribution($file, $file->revision(), CaseField::EB_STATEMENT, 'Synthetisch erfasste EB-Stellungnahme');
$service->setDocumentationRequired($file, $file->revision(), true);
$service->releaseField($file, $file->revision(), CaseField::EMPLOYEE);
$service->confirmClosure($file, $file->revision(), 'agreement');
$state = $file->snapshot();
assertPersistenceSame('employee-snapshot-demo', $state['employee_uid'] ?? null, 'Die persistente Repräsentation muss den tatsächlichen Fall erhalten.');
// Aufnahme-Kernfelder: Alt-Snapshots ohne Schlüssel bleiben gültig; neue Felder überleben den Roundtrip.
$intakeFile = $service->openCase('intake-snapshot-demo', 'assistenten-demo', 'eb-demo', $first, false, ['complaint_about' => ['daily_length'], 'problem_kind' => 'folgeproblem', 'keywords' => 'Synthetisch', 'recorded_by' => 'br-user', 'continuation_of' => 5]);
$intakeState = $intakeFile->snapshot();
$legacyState = $state;
unset($legacyState['intake']);
unset($legacyState['d_marked_at']);
$legacyRestored = CaseFile::fromSnapshot($legacyState);
assertPersistenceSame(['complaint_about' => [], 'problem_kind' => null, 'keywords' => null, 'recorded_by' => null, 'continuation_of' => null], $legacyRestored->snapshot()['intake'] ?? null, 'Alt-Snapshots ohne Intake-Schlüssel müssen mit leerer Intake-Struktur hydratisieren.');
assertPersistenceSame(null, $legacyRestored->snapshot()['d_marked_at'] ?? null, 'Alt-Snapshots ohne d_marked_at müssen mit null hydratisieren.');
// D-Merkmal-Zeitstempel: wird beim Setzen dokumentiert und überlebt den Roundtrip.
$dFile = $service->openCase('dmark-snapshot-demo', 'assistenten-demo', 'eb-demo', $first, true);
$dState = $dFile->snapshot();
assertPersistenceSame((new DateTimeImmutable('@' . $context->clock->getTime()))->format('Y-m-d\TH:i:s.uP'), $dState['d_marked_at'] ?? null, 'Der D-Erhalt-Zeitstempel muss persistiert werden.');
$dRoundtrip = CaseFile::fromSnapshot(json_decode(json_encode($dState, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR));
assertPersistenceSame($dState, $dRoundtrip->snapshot(), 'Der D-Erhalt-Zeitstempel muss den JSON-Roundtrip überstehen.');
$intakeRoundtrip = CaseFile::fromSnapshot(json_decode(json_encode($intakeState, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR));
assertPersistenceSame($intakeState, $intakeRoundtrip->snapshot(), 'Die Aufnahme-Kernfelder müssen den JSON-Roundtrip überstehen.');
// Mehrere AS-Teams: employee_groups-Liste überlebt den Roundtrip; Alt-Snapshots hydratisieren aus dem Legacy-String.
$groupsFile = $service->openCase('groups-snapshot-demo', ['assistenten-demo', 'assistenten-zwei'], 'eb-demo', $first);
$groupsState = $groupsFile->snapshot();
assertPersistenceSame(['assistenten-demo', 'assistenten-zwei'], $groupsState['employee_groups'] ?? null, 'Die AS-Team-Liste muss persistiert werden.');
assertPersistenceSame('assistenten-demo, assistenten-zwei', $groupsState['employee_group'] ?? null, 'Der Legacy-Schlüssel employee_group muss kommagetrennt befüllt bleiben.');
$groupsRestored = CaseFile::fromSnapshot(json_decode(json_encode($groupsState, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR));
assertPersistenceSame($groupsState, $groupsRestored->snapshot(), 'Die AS-Team-Liste muss den JSON-Roundtrip überstehen.');
$legacyGroups = $state;
unset($legacyGroups['employee_groups']);
$legacyGroupsRestored = CaseFile::fromSnapshot($legacyGroups);
assertPersistenceSame(['assistenten-demo'], $legacyGroupsRestored->snapshot()['employee_groups'] ?? null, 'Alt-Snapshots ohne employee_groups müssen aus employee_group als Einzelliste hydratisieren.');
$jsonRoundtrip = json_decode(json_encode($state, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
$rehydrated = CaseFile::fromSnapshot($jsonRoundtrip);
assertPersistenceSame($service->view($file), $service->view($rehydrated), 'Der vollständige BR-Fallstand muss den JSON-Roundtrip überstehen.');
$context->groups->memberships['br-user'] = ['dpa-members', 'gf-members'];
$view = $service->view($rehydrated);
assertPersistenceSame(false, isset($view['argumentation']), 'Hydration darf den BR-Argumentationsschutz nach Rollenwechsel nicht umgehen.');
assertPersistenceSame(false, isset($view['eb_statement']), 'Hydration darf alte BR-erfasste EB-Stellungnahmen nicht offenlegen.');
assertPersistenceSame(false, isset($view['months']), 'Hydration darf eigene alte BR-Stunden nicht offenlegen.');
$snapshot = serialize($rehydrated);
try
{
    $service->confirmClosure($rehydrated, $rehydrated->revision(), 'agreement');
    throw new RuntimeException('Hydration hat die Bindung der ersten Bestätigung an ihre Benutzerkennung verloren.');
}
catch (DomainException)
{
    assertPersistenceSame($snapshot, serialize($rehydrated), 'Eine zweite Partei derselben Person darf auch nach Hydration nichts verändern.');
}
$context->groups->memberships['br-user'] = ['dpa-members', 'br-members'];
$context->user->uid = 'gf-user';
$service->confirmClosure($rehydrated, $rehydrated->revision(), 'agreement');
$context->user->uid = 'br-user';
assertPersistenceSame('closed', $service->view($rehydrated)['status'], 'Eine echte zweite Partei muss eine gespeicherte Bestätigung fortsetzen können.');
$closedState = $rehydrated->snapshot();
$rehydrated = CaseFile::fromSnapshot($closedState);
$service->confirmReopening($rehydrated, $rehydrated->revision());
$rehydrated = CaseFile::fromSnapshot($rehydrated->snapshot());
$context->user->uid = 'gf-user';
$service->confirmReopening($rehydrated, $rehydrated->revision());
$service->recordGfHours($rehydrated, $rehydrated->revision(), '2026-12', 11000);
$rehydrated = CaseFile::fromSnapshot($rehydrated->snapshot());
$context->groups->memberships['second-gf-user'] = ['dpa-members', 'gf-members'];
$context->user->uid = 'second-gf-user';
$snapshot = serialize($rehydrated);
try
{
    $service->recordGfHours($rehydrated, $rehydrated->revision(), '2026-12', 999);
    throw new RuntimeException('Hydration hat den Besitz des fremden GF-Werts verloren.');
}
catch (DomainException)
{
    assertPersistenceSame($snapshot, serialize($rehydrated), 'Fremde GF-Werte bleiben nach Hydration unverändert.');
}

$invalidStates = [];
$invalidStates[] = array_replace($state, ['schema_version' => 999]);
$invalidStates[] = array_replace($state, ['revision' => 0]);
$invalidStates[] = array_replace($state, ['documentation_required' => 1]);
$invalidStates[] = array_replace($state, ['pending_actor_ids' => ['br' => '']]);
$invalidStates[] = array_replace($state, ['pending_actor_ids' => []]);
$invalidStates[] = array_replace($state, ['hours_authors' => []]);
$invalidStates[] = array_replace($state, ['closure_reason' => 'agreement']);
$invalidStates[] = array_replace($state, ['pending_closure_reason' => null]);
$invalidStates[] = array_replace($state, ['released_fields' => ['argumentation']]);
$invalidStates[] = $state + ['unknown' => true];
$invalid = $closedState;
$invalid['lifecycle']['closed_at'] = '2020-01-01T00:00:00.000000+00:00';
$invalidStates[] = $invalid;
$invalid = $state;
$invalid['contributions'][0]['id'] = 999;
$invalidStates[] = $invalid;
foreach ($invalidStates as $invalid)
{
    expectPersistenceRejection(fn () => CaseFile::fromSnapshot($invalid));
}


// Positiv: Die zuständige EB liest ihre eigenen Stellungnahmen zum Fall (und nicht die BR-erfassten).
$context->groups->memberships['br-user'] = ['dpa-members', 'br-members'];
$context->user->uid = 'br-user';
$ebCase = $service->openCase('employee-ebview-demo', 'assistenten-demo', 'eb-demo', $first);
$service->addContribution($ebCase, $ebCase->revision(), CaseField::EB_STATEMENT, 'BR-erfasste Stellungnahme');
$context->user->uid = 'eb-demo';
$service->addContribution($ebCase, $ebCase->revision(), CaseField::EB_STATEMENT, 'Eigene EB-Stellungnahme');
$ebView = $service->view($ebCase);
assertPersistenceSame(true, isset($ebView['eb_statement']), 'Die zuständige EB muss ihre eigenen Stellungnahmen sehen.');
assertPersistenceSame(['Eigene EB-Stellungnahme'], array_column($ebView['eb_statement'], 'text'), 'Die EB sieht nur ihre eigene Stellungnahme, nicht die BR-erfasste.');
$context->user->uid = 'br-user';

echo "CasePersistenceStateTest: OK\n";
