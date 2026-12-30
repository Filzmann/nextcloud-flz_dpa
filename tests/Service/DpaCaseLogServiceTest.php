<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';

use OCA\FlzDpa\Db\CaseAuditAction;
use OCA\FlzDpa\Db\CaseLogRepository;
use OCA\FlzDpa\Db\CaseNotFoundException;
use OCA\FlzDpa\Db\CaseRepository;
use OCA\FlzDpa\Domain\CaseFile;
use OCA\FlzDpa\Domain\DpaActor;
use OCA\FlzDpa\Domain\DpaParty;
use OCA\FlzDpa\Service\DpaCaseLogService;
use OCA\FlzDpa\Tests\Support\DpaTestContext;
use OCA\FlzDpa\Tests\Support\SqliteTestConnection;

/*
 * Invariante: Die manuelle Falldokumentation (Merkmal „D“) ist schreibend auf
 * die EB-Rolle beschränkt, lesend auf BR und EB; Einträge werden validiert,
 * persistiert und app-lokal auditiert (log_entry_added ohne Revisionssprung).
 * Unbekannte Fälle liefern CaseNotFoundException; die Retention löscht die
 * Einträge zusammen mit dem Fall. SQLite/FFI-Test auf echter Persistenz.
 */
if (!extension_loaded('FFI'))
{
    fwrite(STDERR, "DpaCaseLogServiceTest: nicht vollständig verifiziert (PHP-FFI fehlt).\n");
    exit(2);
}

function logAssertSame(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual)
    {
        throw new RuntimeException($message . ' Erwartet: ' . var_export($expected, true) . '; erhalten: ' . var_export($actual, true));
    }
}

function logAssertThrows(callable $operation, string $class, string $message): void
{
    try
    {
        $operation();
    }
    catch (Throwable $error)
    {
        if ($error instanceof $class)
        {
            return;
        }
        throw new RuntimeException($message . ' Falsche Exception: ' . get_class($error) . ': ' . $error->getMessage());
    }
    throw new RuntimeException($message . ' Erwartete Exception ' . $class . ' wurde nicht geworfen.');
}

$context = new DpaTestContext();
$filename = tempnam(sys_get_temp_dir(), 'flz_dpa_log_') . '.sqlite';
$db = new SqliteTestConnection($filename);
$db->execute('CREATE TABLE flz_dpa_cases (id INTEGER PRIMARY KEY AUTOINCREMENT, employee_uid TEXT NOT NULL, revision INTEGER NOT NULL, state TEXT NOT NULL, closed_at INTEGER NULL, payload TEXT NOT NULL)');
$db->execute('CREATE TABLE flz_dpa_audit (id INTEGER PRIMARY KEY AUTOINCREMENT, case_id INTEGER NOT NULL, actor_uid TEXT NOT NULL, actor_party TEXT NOT NULL, action TEXT NOT NULL, occurred_at INTEGER NOT NULL, from_revision INTEGER NOT NULL, to_revision INTEGER NOT NULL, from_state TEXT NULL, to_state TEXT NOT NULL, closure_reason TEXT NULL)');
$db->execute('CREATE TABLE flz_dpa_case_log (id INTEGER PRIMARY KEY AUTOINCREMENT, case_id INTEGER NOT NULL, kind TEXT NOT NULL, occurred_at TEXT NULL, result TEXT NULL, note TEXT NULL, actor_uid TEXT NOT NULL, created_at INTEGER NOT NULL)');
$repository = new CaseRepository($db);
$logRepository = new CaseLogRepository($db);
$service = new DpaCaseLogService($repository, $logRepository, $context->resolver(), $context->clock);

$brActor = new DpaActor('br-user', DpaParty::BR);
$at = new DateTimeImmutable('2026-12-20T09:00:00Z');
$case = $repository->create(new CaseFile('employee-demo', $at, $brActor, [], ['assistenten-demo'], 'eb-demo', true, true, null), $brActor, $at);
$caseId = $case->id;

// Allow: EB erfasst die drei Eintragsarten.
$context->user->uid = 'eb-user';
$offer = $service->addEntry($caseId, 'offer', null, null, 'Schicht 1.1. angeboten');
logAssertSame('offer', $offer['kind'], 'Einsatz angeboten muss als offer gespeichert werden.');
logAssertSame('eb-user', $offer['actor_uid'], 'Der EB-Akteur muss im Eintrag stehen.');
logAssertSame((new DateTimeImmutable('@' . $context->clock->getTime()))->format(DATE_ATOM), $offer['occurred_at'], 'Ohne Datum muss die Erfassungszeit gesetzt werden.');
logAssertSame('Schicht 1.1. angeboten', $offer['note'], 'Die Notiz muss gespeichert werden.');

$presentation = $service->addEntry($caseId, 'presentation', '2026-12-22', null, null);
logAssertSame((new DateTimeImmutable('2026-12-22'))->format(DATE_ATOM), $presentation['occurred_at'], 'Das Vorstellungsdatum muss normalisiert werden.');

$result = $service->addEntry($caseId, 'result', '2026-12-23', 'team', null);
logAssertSame('result', $result['kind'], 'Ergebnis-Eintrag muss als result gespeichert werden.');
logAssertSame('team', $result['result'], 'Das Ergebnis muss gespeichert werden.');

$entries = $service->listForCase($caseId);
logAssertSame(3, count($entries), 'Alle drei Einträge müssen lesbar sein.');
logAssertSame(['offer', 'presentation', 'result'], array_column($entries, 'kind'), 'Die Reihenfolge muss der Erfassung entsprechen.');

// Audit: jeder Eintrag erzeugt log_entry_added ohne Revisionssprung.
$auditRows = $db->rows('SELECT action, from_revision, to_revision FROM flz_dpa_audit WHERE action = \'log_entry_added\' ORDER BY id ASC');
logAssertSame(3, count($auditRows), 'Jeder Dokumentationseintrag muss auditiert werden.');
logAssertSame(1, (int)$auditRows[0]['from_revision'], 'Das Audit darf die Fall-Revision nicht erhöhen (from).');
logAssertSame(1, (int)$auditRows[0]['to_revision'], 'Das Audit darf die Fall-Revision nicht erhöhen (to).');

// Allow: BR darf die Dokumentation lesen.
$context->user->uid = 'br-user';
logAssertSame(3, count($service->listForCase($caseId)), 'BR muss die Falldokumentation lesen dürfen.');

// Deny: Schreiben nur für EB; Lesen nicht für GF; niemand ohne Sitzung.
logAssertThrows(fn () => $service->addEntry($caseId, 'offer', null, null, null), DomainException::class, 'BR darf keine Dokumentationseinträge erfassen.');
$context->user->uid = 'gf-user';
logAssertThrows(fn () => $service->addEntry($caseId, 'offer', null, null, null), DomainException::class, 'GF darf keine Dokumentationseinträge erfassen.');
logAssertThrows(fn () => $service->listForCase($caseId), DomainException::class, 'GF darf die Falldokumentation nicht lesen.');
$context->user->uid = 'other-user';
logAssertThrows(fn () => $service->addEntry($caseId, 'offer', null, null, null), DomainException::class, 'DPA-Mitglieder ohne Fallrolle dürfen nicht schreiben.');
$context->session = new class implements \OCP\IUserSession {
    public function getUser() { return null; }
};
$serviceNoSession = new DpaCaseLogService($repository, $logRepository, $context->resolver(), $context->clock);
logAssertThrows(fn () => $serviceNoSession->addEntry($caseId, 'offer', null, null, null), DomainException::class, 'Ohne Sitzung darf nicht geschrieben werden.');
logAssertThrows(fn () => $serviceNoSession->listForCase($caseId), DomainException::class, 'Ohne Sitzung darf nicht gelesen werden.');

// Validation: ungültige Werte werden abgelehnt, bevor persistiert wird.
$context->user->uid = 'eb-user';
logAssertThrows(fn () => $service->addEntry($caseId, 'unbekannt', null, null, null), InvalidArgumentException::class, 'Unbekannte Eintragsart muss abgelehnt werden.');
logAssertThrows(fn () => $service->addEntry($caseId, 'result', null, 'falsch', null), InvalidArgumentException::class, 'Ungültiges Ergebnis muss abgelehnt werden.');
logAssertThrows(fn () => $service->addEntry($caseId, 'presentation', null, null, null), InvalidArgumentException::class, 'Vorstellung ohne Datum muss abgelehnt werden.');
logAssertThrows(fn () => $service->addEntry($caseId, 'offer', 'kein-datum', null, null), InvalidArgumentException::class, 'Ungültiges Datum muss abgelehnt werden.');
logAssertThrows(fn () => $service->addEntry($caseId, 'offer', null, 'team', null), InvalidArgumentException::class, 'Nur Ergebnis-Einträge dürfen ein Ergebnis führen.');
logAssertThrows(fn () => $service->addEntry($caseId, 'offer', null, null, str_repeat('x', 2001)), InvalidArgumentException::class, 'Zu lange Notiz muss abgelehnt werden.');
logAssertThrows(fn () => $service->addEntry(9999, 'offer', null, null, null), CaseNotFoundException::class, 'Unbekannter Fall muss CaseNotFoundException liefern.');
logAssertSame(3, count($logRepository->listForCase($caseId)), 'Abgelehnte Einträge dürfen nicht persistiert werden.');

// Retention: die Einträge werden zusammen mit dem Fall gelöscht.
$closedAt = new DateTimeImmutable('2026-12-21T00:00:00Z');
$gfActor = new DpaActor('gf-user', DpaParty::GF);
$closedCase = $repository->create(new CaseFile('employee-old', $at, $brActor, [], ['assistenten-demo'], 'eb-demo', true, true, null), $brActor, $at);
$stored = $repository->load($closedCase->id, $brActor, $at);
$stored->case->confirmClosure($brActor, $stored->revision, 'agreement', $closedAt);
$stored = $repository->save($stored, $brActor, CaseAuditAction::UPDATE, $at);
$stored = $repository->load($closedCase->id, $gfActor, $at);
$stored->case->confirmClosure($gfActor, $stored->revision, 'agreement', $closedAt);
$repository->save($stored, $gfActor, CaseAuditAction::UPDATE, $at);
$service->addEntry($closedCase->id, 'offer', null, null, null);
logAssertSame(1, count($logRepository->listForCase($closedCase->id)), 'Der geschlossene Fall muss einen Log-Eintrag haben.');
$repository->deleteClosedBefore(new DateTimeImmutable('2026-12-31T00:00:00Z'));
logAssertSame(0, count($logRepository->listForCase($closedCase->id)), 'Retention muss die Dokumentationseinträge zusammen mit dem Fall löschen.');
logAssertSame(3, count($logRepository->listForCase($caseId)), 'Nicht betroffene Fälle dürfen keine Log-Einträge verlieren.');

echo "DpaCaseLogServiceTest: OK\n";
