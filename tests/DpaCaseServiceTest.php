<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

use OCA\FlzDpa\Domain\CaseField;
use OCA\FlzDpa\Domain\CaseFile;
use OCA\FlzDpa\Domain\DpaActor;
use OCA\FlzDpa\Domain\DpaParty;
use OCA\FlzDpa\Service\DpaCaseService;
use OCA\FlzDpa\Tests\Support\DpaTestContext;

/*
 * Invariante: Änderungen nutzen den Session-Akteur; interne Argumentation
 * und fremde unveröffentlichte Beiträge bleiben geschützt. Gemeinsame
 * Bestätigungen gelten nur für denselben Fallstand. Dieser integrierte
 * In-Memory-Test führt Service, native Gruppenadapter und Domainmodelle aus.
 * Er beweist weder echte Nextcloud-DI, CSRF, DB-Atomizität noch HTTP-Verhalten.
 */
function assertCaseServiceSame(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual)
    {
        throw new RuntimeException($message);
    }
}

function expectCaseServiceRejection(callable $operation): void
{
    try
    {
        $operation();
    }
    catch (DomainException | InvalidArgumentException)
    {
        return;
    }
    throw new RuntimeException('Die verbotene oder ungültige Falloperation wurde akzeptiert.');
}

$context = new DpaTestContext();
$service = new DpaCaseService($context->resolver(), $context->timezone(), $context->clock);
$reportedAt = new DateTimeImmutable('2026-12-01T09:00:00+00:00');
$closedAt = new DateTimeImmutable('2026-12-04T10:00:00+01:00');
$case = $service->openCase('employee-demo', 'assistenten-demo', $reportedAt);
assertCaseServiceSame('employee-demo', $service->view($case)['employee'] ?? null, 'Der BR muss den auf Wunsch eröffneten Fall sehen.');
assertCaseServiceSame('active', $service->view($case)['status'], 'Ein neuer Fall muss aktiv sein.');
assertCaseServiceSame('2026-12-01T10:00:00+01:00', $service->view($case)['reported_at'], 'Die Fallansicht muss die Instanz-Zeitzone anwenden.');

$service->recordBrHours($case, $case->revision(), '2026-12', 12345);
$service->recordGfHours($case, $case->revision(), '2026-11', 10000);
$argumentId = $service->addContribution($case, $case->revision(), CaseField::ARGUMENTATION, 'Interner synthetischer Argumentationshinweis');
$service->setDocumentationRequired($case, $case->revision(), true);
assertCaseServiceSame(true, $service->view($case)['documentation_required'], 'Der binäre Dokumentationsschalter muss seinen gesetzten Wert behalten.');
$service->pauseCase($case, $case->revision());
assertCaseServiceSame('paused', $service->view($case)['status'], 'Der BR muss einen laufenden Fall ohne Gesundheitsangaben pausieren können.');
$service->resumeCase($case, $case->revision());
assertCaseServiceSame('active', $service->view($case)['status'], 'Der BR muss einen pausierten Fall fortsetzen können.');

$context->user->uid = 'gf-user';
assertCaseServiceSame(['revision' => $case->revision()], $service->view($case), 'Die GF darf ohne ausdrückliche Freigabe keine fremden Fallangaben sehen.');
$gfNoteId = $service->addContribution($case, $case->revision(), CaseField::NEGOTIATION, 'Synthetische GF-Position');
$gfView = $service->view($case);
assertCaseServiceSame('Synthetische GF-Position', $gfView['negotiation'][0]['text'], 'Eigene Angaben müssen für die erfassende Person sichtbar bleiben.');
assertCaseServiceSame(false, isset($gfView['negotiation'][0]['entered_by']), 'Fremde technische Benutzerkennungen dürfen nicht beiläufig ausgegeben werden.');
$service->reviseContribution($case, $case->revision(), $gfNoteId, 'Überarbeitete synthetische GF-Position');
assertCaseServiceSame('Überarbeitete synthetische GF-Position', $service->view($case)['negotiation'][0]['text'], 'Eigene Beiträge müssen korrigiert werden können.');
$service->recordGfHours($case, $case->revision(), '2026-12', 11000);
assertCaseServiceSame(
    ['2026-12' => ['gf_hundredths' => 11000]],
    $service->view($case)['months'],
    'Die GF sieht ihren eigenen Stundenwert, ohne den nicht freigegebenen BR-Wert zu erhalten.',
);
$snapshot = serialize($case);
expectCaseServiceRejection(fn () => $service->openCase('another-demo', 'assistenten-demo', $reportedAt));
expectCaseServiceRejection(fn () => $service->recordBrHours($case, $case->revision(), '2026-12', 999));
expectCaseServiceRejection(fn () => $service->addContribution($case, $case->revision(), CaseField::ARGUMENTATION, 'Manipulation'));
expectCaseServiceRejection(fn () => $service->reviseContribution($case, $case->revision(), $argumentId, 'Manipulation'));
expectCaseServiceRejection(fn () => $service->releaseField($case, $case->revision(), CaseField::EMPLOYEE));
expectCaseServiceRejection(fn () => $service->pauseCase($case, $case->revision()));
assertCaseServiceSame($snapshot, serialize($case), 'Verweigerte GF-Operationen dürfen den Fall nicht verändern.');

$context->user->uid = 'other-user';
assertCaseServiceSame(['revision' => $case->revision()], $service->view($case), 'Andere Nicht-BR-Mitglieder sehen auch fremde GF-Eingaben nicht automatisch.');
$snapshot = serialize($case);
expectCaseServiceRejection(fn () => $service->reviseContribution($case, $case->revision(), $gfNoteId, 'Manipulation'));
expectCaseServiceRejection(fn () => $service->confirmClosure($case, $case->revision(), 'agreement'));
expectCaseServiceRejection(fn () => $service->addContribution($case, $case->revision(), CaseField::EB_STATEMENT, 'Unbestätigte EB-Identität'));
assertCaseServiceSame($snapshot, serialize($case), 'Fremde Beiträge und gemeinsame Abschlussrechte bleiben geschützt.');
$service->addContribution($case, $case->revision(), CaseField::NEGOTIATION, 'Eigener synthetischer Beitrag');

$context->user->uid = 'br-user';
$ebNoteId = $service->addContribution($case, $case->revision(), CaseField::EB_STATEMENT, 'Synthetisch erfasste Stellungnahme');
$service->releaseField($case, $case->revision(), CaseField::EMPLOYEE);
$service->releaseField($case, $case->revision(), CaseField::BR_HOURS);
$service->releaseField($case, $case->revision(), CaseField::EB_STATEMENT);
$service->releaseField($case, $case->revision(), CaseField::STATUS);
$snapshot = serialize($case);
expectCaseServiceRejection(fn () => $service->releaseField($case, $case->revision(), CaseField::ARGUMENTATION));
expectCaseServiceRejection(fn () => $service->recordBrHours($case, $case->revision(), '2026-13', 100));
expectCaseServiceRejection(fn () => $service->recordGfHours($case, $case->revision(), '2026-12', -1));
expectCaseServiceRejection(fn () => $service->addContribution($case, $case->revision(), CaseField::EMPLOYEE, 'Unzulässiges Textfeld'));
expectCaseServiceRejection(fn () => $service->addContribution($case, $case->revision(), CaseField::NEGOTIATION, '   '));
expectCaseServiceRejection(fn () => $service->reviseContribution($case, $case->revision(), 999, 'Unbekannter Beitrag'));
assertCaseServiceSame($snapshot, serialize($case), 'Validierungsfehler müssen ohne Änderungen bleiben.');

$context->user->uid = 'gf-user';
$gfView = $service->view($case);
assertCaseServiceSame('employee-demo', $gfView['employee'], 'Die explizite Mitarbeiterfreigabe muss wirken.');
assertCaseServiceSame(12345, $gfView['months']['2026-12']['br_hundredths'], 'Nur ausdrücklich freigegebene BR-Stunden dürfen sichtbar sein.');
assertCaseServiceSame(false, isset($gfView['argumentation']), 'Argumentation muss auch in der verbundenen Projektion fehlen.');
assertCaseServiceSame('Synthetisch erfasste Stellungnahme', $gfView['eb_statement'][0]['text'], 'Eine ausdrücklich freigegebene Stellungnahme muss sichtbar sein.');
$context->user->uid = 'br-user';
$service->reviseContribution($case, $case->revision(), $ebNoteId, 'Überarbeitete synthetische Stellungnahme');
$context->user->uid = 'gf-user';
assertCaseServiceSame(false, isset($service->view($case)['eb_statement']), 'Eine Inhaltsänderung darf nicht stillschweigend mit der alten Freigabe veröffentlicht werden.');

$context->user->uid = 'br-user';
$staleRevision = $case->revision();
$service->recordBrHours($case, $case->revision(), '2027-01', 12000);
$snapshot = serialize($case);
expectCaseServiceRejection(fn () => $service->setDocumentationRequired($case, $staleRevision, false));
assertCaseServiceSame($snapshot, serialize($case), 'Veraltete Versionsangaben dürfen neuere Daten nicht überschreiben.');

$service->confirmClosure($case, $case->revision(), 'agreement');
assertCaseServiceSame('active', $service->view($case)['status'], 'Eine BR-Bestätigung allein schließt nicht ab.');
$service->setDocumentationRequired($case, $case->revision(), false);
$context->user->uid = 'gf-user';
$service->confirmClosure($case, $case->revision(), 'agreement');
$context->user->uid = 'br-user';
assertCaseServiceSame('active', $service->view($case)['status'], 'Eine zwischenzeitliche Inhaltsänderung muss die frühere Bestätigung entwerten.');
$snapshot = serialize($case);
expectCaseServiceRejection(fn () => $service->confirmClosure($case, $case->revision(), 'departure'));
assertCaseServiceSame($snapshot, serialize($case), 'Unterschiedliche Abschlussgründe dürfen keine gemeinsame Entscheidung bilden.');
$service->confirmClosure($case, $case->revision(), 'agreement');
assertCaseServiceSame('closed', $service->view($case)['status'], 'Zwei aktuelle Bestätigungen desselben Stands müssen abschließen.');
assertCaseServiceSame($closedAt->format(DATE_ATOM), $service->view($case)['closed_at'], 'Die Bestätigungszeit muss aus der nativen Serverzeit stammen.');
$snapshot = serialize($case);
expectCaseServiceRejection(fn () => $service->recordBrHours($case, $case->revision(), '2027-01', 999));
expectCaseServiceRejection(fn () => $service->addContribution($case, $case->revision(), CaseField::NEGOTIATION, 'Nachträgliche Änderung'));
assertCaseServiceSame($snapshot, serialize($case), 'Abgeschlossene Fälle dürfen nicht ohne gemeinsame Wiederöffnung bearbeitet werden.');

$service->confirmReopening($case, $case->revision());
assertCaseServiceSame('closed', $service->view($case)['status'], 'Eine BR-Bestätigung allein darf nicht wieder öffnen.');
$context->user->uid = 'gf-user';
$service->confirmReopening($case, $case->revision());
$context->user->uid = 'br-user';
assertCaseServiceSame('active', $service->view($case)['status'], 'Die gemeinsame Wiederöffnung muss den aktiven Zustand wiederherstellen.');
$service->confirmClosure($case, $case->revision(), 'departure');
$context->user->uid = 'gf-user';
$service->confirmClosure($case, $case->revision(), 'departure');
$context->user->uid = 'br-user';
assertCaseServiceSame('departure', $service->view($case)['closure_reason'], 'Auch der Abschluss wegen Ausscheidens benötigt und behält die gemeinsame Entscheidung.');

$snapshot = serialize($case);
foreach (['privacy-user', 'admin-user', 'outsider', 'ambiguous-user'] as $uid)
{
    $context->user->uid = $uid;
    expectCaseServiceRejection(fn () => $service->view($case));
    expectCaseServiceRejection(fn () => $service->openCase('another-demo', 'assistenten-demo', $reportedAt));
    expectCaseServiceRejection(fn () => $service->setDocumentationRequired($case, $case->revision(), true));
    assertCaseServiceSame($snapshot, serialize($case), 'Unberechtigte Rollen dürfen weder lesen noch ändern.');
}

$context->user->uid = 'br-user';
expectCaseServiceRejection(fn () => $service->openCase(' ', 'assistenten-demo', $reportedAt));
$identityCase = $service->openCase('identity-demo', 'assistenten-demo', $reportedAt);
$privateId = $service->addContribution($identityCase, $identityCase->revision(), CaseField::ARGUMENTATION, 'Synthetischer interner Hinweis');
$service->addContribution($identityCase, $identityCase->revision(), CaseField::EB_STATEMENT, 'Synthetisch vom BR erfasste EB-Stellungnahme');
$service->releaseField($identityCase, $identityCase->revision(), CaseField::EMPLOYEE);
$service->revokeField($identityCase, $identityCase->revision(), CaseField::EMPLOYEE);
$context->user->uid = 'gf-user';
assertCaseServiceSame(['revision' => $identityCase->revision()], $service->view($identityCase), 'Die zurückgenommene Feldfreigabe muss auch durch den Service sofort wirksam werden.');
$context->user->uid = 'br-user';
$service->confirmClosure($identityCase, $identityCase->revision(), 'agreement');
$snapshot = serialize($identityCase);
$service->confirmClosure($identityCase, $identityCase->revision(), 'agreement');
assertCaseServiceSame($snapshot, serialize($identityCase), 'Eine wiederholte Parteibestätigung darf weder Version noch Stimmenzahl ändern.');
$context->groups->memberships['br-user'] = ['dpa-members', 'gf-members'];
assertCaseServiceSame(false, isset($service->view($identityCase)['argumentation']), 'Ein Rollenwechsel darf eigene alte BR-Argumentation nicht sichtbar halten.');
assertCaseServiceSame(false, isset($service->view($identityCase)['eb_statement']), 'Ein Rollenwechsel darf eigene alte, nicht freigegebene BR-erfasste EB-Stellungnahmen nicht sichtbar halten.');
expectCaseServiceRejection(fn () => $service->confirmClosure($identityCase, $identityCase->revision(), 'agreement'));
expectCaseServiceRejection(fn () => $service->reviseContribution($identityCase, $identityCase->revision(), $privateId, 'Manipulation'));
assertCaseServiceSame($snapshot, serialize($identityCase), 'Auch bei einem Rollenwechsel darf eine Person nicht beide Parteien bestätigen oder private BR-Texte bearbeiten.');
$context->groups->memberships['br-user'] = ['dpa-members', 'br-members'];
$snapshot = serialize($identityCase);
expectCaseServiceRejection(fn () => $service->confirmClosure($identityCase, $identityCase->revision(), 'unknown'));
expectCaseServiceRejection(fn () => $service->reviseContribution($identityCase, $identityCase->revision(), $privateId, "\xC3\x28"));
assertCaseServiceSame($snapshot, serialize($identityCase), 'Ungültige Abschlussgründe und Texte müssen ohne Nebenwirkung bleiben.');

$roleHoursCase = $service->openCase('hours-role-demo', 'assistenten-demo', $reportedAt);
$service->recordBrHours($roleHoursCase, $roleHoursCase->revision(), '2026-12', 12345);
$context->groups->memberships['br-user'] = ['dpa-members', 'gf-members'];
assertCaseServiceSame(false, isset($service->view($roleHoursCase)['months']), 'Ein BR-zu-GF-Rollenwechsel darf eigene alte, nicht freigegebene BR-Stunden nicht sichtbar halten.');
$context->groups->memberships['br-user'] = ['dpa-members', 'br-members'];

$context->user->uid = 'gf-user';
$service->recordGfHours($roleHoursCase, $roleHoursCase->revision(), '2026-12', 11000);
$context->groups->memberships['second-gf-user'] = ['dpa-members', 'gf-members'];
$context->user->uid = 'second-gf-user';
assertCaseServiceSame(['revision' => $roleHoursCase->revision()], $service->view($roleHoursCase), 'Ein zweiter GF-Akteur darf fremde unveröffentlichte Stunden nicht sehen.');
$snapshot = serialize($roleHoursCase);
expectCaseServiceRejection(fn () => $service->recordGfHours($roleHoursCase, $roleHoursCase->revision(), '2026-12', 999));
assertCaseServiceSame($snapshot, serialize($roleHoursCase), 'Ein zweiter GF-Akteur darf weder fremde Stunden überschreiben noch deren Urheberschaft übernehmen.');

$actor = new DpaActor('br-user', DpaParty::BR);
$timeCase = new CaseFile('time-demo', $reportedAt, $actor, [], 'assistenten-demo');
$snapshot = serialize($timeCase);
expectCaseServiceRejection(fn () => $timeCase->confirmClosure($actor, $timeCase->revision(), 'agreement', new DateTimeImmutable('2020-01-01T00:00:00Z')));
assertCaseServiceSame($snapshot, serialize($timeCase), 'Eine Bestätigung vor dem Beschwerdezeitpunkt darf keinen Fallzustand verändern.');
$context->user->uid = 'br-user';
expectCaseServiceRejection(fn () => $service->openCase('future-demo', 'assistenten-demo', new DateTimeImmutable('2099-01-01T00:00:00Z')));


// Deny: Falleröffnung ohne Assistenzgruppe wird abgewiesen.
expectCaseServiceRejection(fn () => $service->openCase('no-group-demo', '', $reportedAt));
expectCaseServiceRejection(fn () => $service->openCase('no-group-demo', ' ', $reportedAt));
echo "DpaCaseServiceTest: OK\n";
