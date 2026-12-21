<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/bootstrap.php';

use OCA\FlzDpa\Db\CaseAuditAction;
use OCA\FlzDpa\Db\CaseConflictException;
use OCA\FlzDpa\Db\CaseNotFoundException;
use OCA\FlzDpa\Db\CaseRepository;
use OCA\FlzDpa\Db\CaseRollbackException;
use OCA\FlzDpa\Db\CaseStorageException;
use OCA\FlzDpa\Domain\DpaActor;
use OCA\FlzDpa\Domain\DpaParty;
use OCA\FlzDpa\Service\DpaCaseService;
use OCA\FlzDpa\Tests\Support\DpaTestContext;
use OCA\FlzDpa\Tests\Support\SqliteTestConnection;

/*
 * Invariante: CAS und Audit bilden eine echte Datenbanktransaktion; ein
 * Konflikt oder Auditfehler verändert weder Fall noch Audit. SQLite führt
 * Statements und Bindings tatsächlich aus. Der kleine native API-Testport
 * beweist keine Nextcloud-DI, produktive Migration oder andere DB-Backends.
 * Dieser optionale Einstieg gehört absichtlich nicht zur dependency-light
 * Suite: fehlende FFI/SQLite wird als Nachweislücke mit Exit 2 gemeldet.
 */
function assertRepositorySame(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual)
    {
        throw new RuntimeException($message);
    }
}

function expectRepositoryFailure(callable $operation, string $exceptionClass): Throwable
{
    try
    {
        $operation();
    }
    catch (Throwable $exception)
    {
        if (!$exception instanceof $exceptionClass)
        {
            throw $exception;
        }
        return $exception;
    }
    throw new RuntimeException('Die Datenbankoperation wurde nicht wie erwartet abgewiesen.');
}

function repositoryDatabaseState(SqliteTestConnection $db): array
{
    return [
        $db->rows('SELECT * FROM flz_dpa_cases ORDER BY id'),
        $db->rows('SELECT * FROM flz_dpa_audit ORDER BY id'),
    ];
}

if (!extension_loaded('FFI'))
{
    fwrite(STDERR, "CaseRepositorySqliteSmoke: nicht vollständig verifiziert (PHP-FFI fehlt).\n");
    exit(2);
}
$filename = tempnam(sys_get_temp_dir(), 'flz-dpa-db-');
if ($filename === false)
{
    throw new RuntimeException('Keine synthetische Testdatenbank anlegbar.');
}
try
{
    try
    {
        $db = new SqliteTestConnection($filename);
    }
    catch (FFI\Exception)
    {
        fwrite(STDERR, "CaseRepositorySqliteSmoke: nicht vollständig verifiziert (FFI/SQLite nicht verfügbar).\n");
        unlink($filename);
        exit(2);
    }
    $db->execute('CREATE TABLE flz_dpa_cases (id INTEGER PRIMARY KEY AUTOINCREMENT, employee_uid TEXT NOT NULL, revision INTEGER NOT NULL, state TEXT NOT NULL, closed_at INTEGER NULL, payload TEXT NOT NULL)');
    $db->execute('CREATE TABLE flz_dpa_audit (id INTEGER PRIMARY KEY AUTOINCREMENT, case_id INTEGER NOT NULL, actor_uid TEXT NOT NULL, actor_party TEXT NOT NULL, action TEXT NOT NULL, occurred_at INTEGER NOT NULL, from_revision INTEGER NOT NULL, to_revision INTEGER NOT NULL, from_state TEXT NULL, to_state TEXT NOT NULL, closure_reason TEXT NULL)');
    $db->execute('CREATE TABLE flz_dpa_case_log (id INTEGER PRIMARY KEY AUTOINCREMENT, case_id INTEGER NOT NULL, kind TEXT NOT NULL, occurred_at TEXT NULL, result TEXT NULL, note TEXT NULL, actor_uid TEXT NOT NULL, created_at INTEGER NOT NULL)');
    $context = new DpaTestContext();
    $service = new DpaCaseService($context->resolver(), $context->timezone(), $context->clock);
    $actor = new DpaActor('br-user', DpaParty::BR);
    $at = new DateTimeImmutable('@' . $context->clock->getTime());
    $repository = new CaseRepository($db);
    $case = $service->openCase('employee-db-demo', 'assistenten-demo', 'eb-demo');
    $stored = $repository->create($case, $actor, $at);
    $rows = $db->rows('SELECT * FROM flz_dpa_cases');
    assertRepositorySame(1, count($rows), 'Der neue Fall muss tatsächlich in der Datenbank gespeichert werden.');
    assertRepositorySame($case->snapshot(), json_decode($rows[0]['payload'], true, 512, JSON_THROW_ON_ERROR), 'Gespeicherte Nutzdaten müssen dem validierten Domainzustand entsprechen.');
    assertRepositorySame(1, count($db->rows('SELECT * FROM flz_dpa_audit')), 'Die Fallanlage muss im selben Commit einen Audit-Eintrag erzeugen.');

    $loaded = $repository->load($stored->id, $actor, $at);
    assertRepositorySame($service->view($case), $service->view($loaded->case), 'Der gespeicherte Fall muss vollständig wieder geladen werden.');
    assertRepositorySame(2, count($db->rows('SELECT * FROM flz_dpa_audit')), 'Ein erfolgreiches Lesen muss vor Rückgabe protokolliert sein.');
    $service->recordBrHours($loaded->case, $loaded->case->revision(), '2026-12', 12345);
    $stored = $repository->save($loaded, $actor, CaseAuditAction::UPDATE, $at);
    assertRepositorySame($loaded->case->revision(), $stored->revision, 'Der erfolgreiche Commit muss die neue gespeicherte Revision zurückgeben.');

    $otherDb = new SqliteTestConnection($filename);
    $otherRepository = new CaseRepository($otherDb);
    $first = $repository->load($stored->id, $actor, $at);
    $second = $otherRepository->load($stored->id, $actor, $at);
    $service->recordBrHours($first->case, $first->case->revision(), '2026-12', 13000);
    $repository->save($first, $actor, CaseAuditAction::UPDATE, $at);
    $before = repositoryDatabaseState($db);
    $service->recordBrHours($second->case, $second->case->revision(), '2026-12', 14000);
    expectRepositoryFailure(fn () => $otherRepository->save($second, $actor, CaseAuditAction::UPDATE, $at), CaseConflictException::class);
    assertRepositorySame($before, repositoryDatabaseState($db), 'Ein veralteter Stand aus einer zweiten Verbindung darf weder Fall noch Audit verändern.');

    $candidate = $repository->load($stored->id, $actor, $at);
    $before = repositoryDatabaseState($db);
    expectRepositoryFailure(fn () => $repository->save($candidate, $actor, CaseAuditAction::UPDATE, $at), InvalidArgumentException::class);
    assertRepositorySame($before, repositoryDatabaseState($db), 'Ein nicht fortgeschriebener Stand darf nicht als neue Fassung gespeichert werden.');
    $service->recordBrHours($candidate->case, $candidate->case->revision(), '2026-12', 15000);
    expectRepositoryFailure(fn () => $repository->save($candidate, $actor, CaseAuditAction::READ, $at), InvalidArgumentException::class);
    assertRepositorySame($before, repositoryDatabaseState($db), 'Ein falscher Audit-Aktionstyp darf keine Änderung persistieren.');

    $db->execute("CREATE TRIGGER reject_dpa_audit BEFORE INSERT ON flz_dpa_audit BEGIN SELECT RAISE(FAIL, 'synthetic audit failure'); END");
    expectRepositoryFailure(fn () => $repository->save($candidate, $actor, CaseAuditAction::UPDATE, $at), RuntimeException::class);
    assertRepositorySame($before, repositoryDatabaseState($db), 'Ein Auditfehler muss die bereits ausgeführte Falländerung zurückrollen.');
    $result = null;
    expectRepositoryFailure(function () use ($repository, $stored, $actor, $at, &$result): void
    {
        $result = $repository->load($stored->id, $actor, $at);
    }, RuntimeException::class);
    assertRepositorySame(null, $result, 'Bei fehlgeschlagenem Leseaudit darf kein Fall zurückgegeben werden.');
    expectRepositoryFailure(fn () => $repository->create($service->openCase('rollback-demo', 'assistenten-demo', 'eb-demo'), $actor, $at), RuntimeException::class);
    assertRepositorySame($before, repositoryDatabaseState($db), 'Ein Auditfehler muss auch eine Fallanlage vollständig zurückrollen.');
    $db->failRollback = true;
    $failure = expectRepositoryFailure(fn () => $repository->save($candidate, $actor, CaseAuditAction::UPDATE, $at), CaseRollbackException::class);
    assertRepositorySame('synthetic audit failure', $failure->getPrevious()?->getMessage(), 'Die ursprüngliche Fehlerursache muss bei einem Rückbaufehler erhalten bleiben.');
    assertRepositorySame('synthetic rollback unavailable', $failure->rollbackFailure->getMessage(), 'Auch die Rückbauursache muss diagnostizierbar bleiben.');
    assertRepositorySame(true, $db->inTransaction(), 'Ein nicht bestätigter Rückbau darf nicht als erfolgreicher Commit erscheinen.');
    $db->failRollback = false;
    $db->rollBack();
    assertRepositorySame($before, repositoryDatabaseState($db), 'Nach dem expliziten Test-Rückbau bleibt der ursprüngliche Datenstand erhalten.');
    $db->execute('DROP TRIGGER reject_dpa_audit');

    $injection = "demo'; DELETE FROM flz_dpa_cases; --";
    $repository->create($service->openCase($injection, 'assistenten-demo', 'eb-demo'), $actor, $at);
    assertRepositorySame(2, count($db->rows('SELECT * FROM flz_dpa_cases')), 'Gebundene Werte dürfen keine SQL-Anweisung ausführen.');
    assertRepositorySame($injection, $db->rows('SELECT employee_uid FROM flz_dpa_cases WHERE id <> :id', [':id' => $stored->id])[0]['employee_uid'], 'Die synthetische SQL-Zeichenfolge muss als unveränderter Wert gespeichert sein.');

    $db->beginTransaction();
    expectRepositoryFailure(fn () => $repository->load($stored->id, $actor, $at), CaseStorageException::class);
    assertRepositorySame(true, $db->inTransaction(), 'Der Adapter darf eine fremde äußere Transaktion weder übernehmen noch beenden.');
    $db->rollBack();

    $before = repositoryDatabaseState($db);
    expectRepositoryFailure(fn () => $repository->load(0, $actor, $at), InvalidArgumentException::class);
    expectRepositoryFailure(fn () => $repository->load(99999, $actor, $at), CaseNotFoundException::class);
    assertRepositorySame($before, repositoryDatabaseState($db), 'Ungültige oder unbekannte Kennungen dürfen keine Daten verändern.');
    $db->execute('UPDATE flz_dpa_cases SET revision = revision + 1 WHERE id = :id', [':id' => $stored->id]);
    $auditBefore = $db->rows('SELECT * FROM flz_dpa_audit ORDER BY id');
    expectRepositoryFailure(fn () => $repository->load($stored->id, $actor, $at), CaseStorageException::class);
    assertRepositorySame($auditBefore, $db->rows('SELECT * FROM flz_dpa_audit ORDER BY id'), 'Widersprüchliche Indexprojektionen dürfen nicht als erfolgreicher Zugriff protokolliert werden.');
    $db->execute('UPDATE flz_dpa_cases SET payload = :payload WHERE id = :id', [':payload' => '{invalid-json', ':id' => $stored->id]);
    expectRepositoryFailure(fn () => $repository->load($stored->id, $actor, $at), CaseStorageException::class);
    assertRepositorySame($auditBefore, $db->rows('SELECT * FROM flz_dpa_audit ORDER BY id'), 'Ein ungültiger JSON-Zustand darf weder ausgegeben noch als erfolgreicher Zugriff protokolliert werden.');
    foreach ($auditBefore as $entry)
    {
        assertRepositorySame(false, array_key_exists('payload', $entry), 'Audit darf keine zweite Kopie des Fallinhalts speichern.');
        assertRepositorySame('br-user', $entry['actor_uid'], 'Audit muss den übergebenen vertrauenswürdigen Akteur zuordnen.');
    }
    echo "CaseRepositorySqliteSmoke: OK (real SQLite transactions/bindings; Nextcloud adapter integration remains open)\n";
}
finally
{
    unset($repository, $otherRepository, $otherDb, $db);
    if (is_file($filename))
    {
        unlink($filename);
    }
}
