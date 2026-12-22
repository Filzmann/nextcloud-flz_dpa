<?php

declare(strict_types=1);

namespace Psr\Log {
    interface LoggerInterface
    {
        public function info(string $message, array $context = []): void;
        public function error(string $message, array $context = []): void;
    }
}

namespace {
    require_once dirname(__DIR__) . '/bootstrap.php';

    use OCA\FlzDpa\Db\CaseRepository;
    use OCA\FlzDpa\Domain\CaseFile;
    use OCA\FlzDpa\Domain\DpaActor;
    use OCA\FlzDpa\Domain\DpaParty;
    use OCA\FlzDpa\Service\DpaRetentionService;
    use OCA\FlzDpa\Tests\Support\DpaTestContext;
    use OCA\FlzDpa\Tests\Support\SqliteTestConnection;
    use Psr\Log\LoggerInterface;

    /*
     * Invariante: Abgeschlossene Fälle werden samt fallbezogenem Audit sechs Monate
     * nach dem endgültigen Abschluss gelöscht; aktive und pausierte Fälle sowie
     * jüngere Abschlüsse bleiben unberührt. Der Lauf ist idempotent und damit nach
     * einem Restore erneut ausführbar (abgelaufene Löschungen werden erneut bestimmt).
     * Persistenz läuft auf echter SQLite-Transaktion (FFI).
     */
    if (!extension_loaded('FFI'))
    {
        fwrite(STDERR, "DpaRetentionServiceTest: nicht vollständig verifiziert (PHP-FFI fehlt).\n");
        exit(2);
    }

    final class RetentionFakeLogger implements LoggerInterface
    {
        public function info(string $message, array $context = []): void {}
        public function error(string $message, array $context = []): void {}
    }

    function retentionAssertSame(mixed $expected, mixed $actual, string $message): void
    {
        if ($expected !== $actual)
        {
            throw new \RuntimeException($message . ' Erwartet: ' . var_export($expected, true) . '; erhalten: ' . var_export($actual, true));
        }
    }

    $context = new DpaTestContext();
    $filename = tempnam(sys_get_temp_dir(), 'flz_dpa_retention_') . '.sqlite';
    $db = new SqliteTestConnection($filename);
    $db->execute('CREATE TABLE flz_dpa_cases (id INTEGER PRIMARY KEY AUTOINCREMENT, employee_uid TEXT NOT NULL, revision INTEGER NOT NULL, state TEXT NOT NULL, closed_at INTEGER NULL, payload TEXT NOT NULL)');
    $db->execute('CREATE TABLE flz_dpa_audit (id INTEGER PRIMARY KEY AUTOINCREMENT, case_id INTEGER NOT NULL, actor_uid TEXT NOT NULL, actor_party TEXT NOT NULL, action TEXT NOT NULL, occurred_at INTEGER NOT NULL, from_revision INTEGER NOT NULL, to_revision INTEGER NOT NULL, from_state TEXT NULL, to_state TEXT NOT NULL, closure_reason TEXT NULL)');
    $db->execute('CREATE TABLE flz_dpa_case_log (id INTEGER PRIMARY KEY AUTOINCREMENT, case_id INTEGER NOT NULL, kind TEXT NOT NULL, occurred_at TEXT NULL, result TEXT NULL, note TEXT NULL, actor_uid TEXT NOT NULL, created_at INTEGER NOT NULL)');
    $repository = new CaseRepository($db);
    $actor = new DpaActor('br-user', DpaParty::BR);
    $now = new DateTimeImmutable('@' . $context->clock->getTime());
    $service = new DpaRetentionService($repository, $context->clock, new RetentionFakeLogger());

    $mkCase = static function (string $employee) use ($repository, $actor, $now): int {
        $case = new CaseFile($employee, $now, $actor, [], ['assistenten-demo'], 'eb-demo');
        return $repository->create($case, $actor, $now)->id;
    };

    // Drei abgeschlossene Fälle (7 Monate, 5 Monate, knapp unter 6 Monate alt) plus aktiv und pausiert.
    $oldClosed = $mkCase('emp-alt');
    $recentClosed = $mkCase('emp-neu');
    $borderlineClosed = $mkCase('emp-grenz');
    $active = $mkCase('emp-aktiv');
    $paused = $mkCase('emp-pausiert');
    $ts = static fn (string $date): int => (new DateTimeImmutable($date))->getTimestamp();
    $db->execute('UPDATE flz_dpa_cases SET state = :state, closed_at = :closed WHERE id = :id', [':state' => 'closed', ':closed' => $ts('2026-05-01T00:00:00+00:00'), ':id' => $oldClosed]);
    $db->execute('UPDATE flz_dpa_cases SET state = :state, closed_at = :closed WHERE id = :id', [':state' => 'closed', ':closed' => $ts('2026-08-01T00:00:00+00:00'), ':id' => $recentClosed]);
    $db->execute('UPDATE flz_dpa_cases SET state = :state, closed_at = :closed WHERE id = :id', [':state' => 'closed', ':closed' => $ts('2026-06-21T00:00:00+00:00'), ':id' => $borderlineClosed]);
    $db->execute('UPDATE flz_dpa_cases SET state = :state WHERE id = :id', [':state' => 'paused', ':id' => $paused]);

    // Allow: Nur der überfällige Abschluss (älter als sechs Monate) wird samt Audit gelöscht.
    $deleted = $service->deleteExpiredCases();
    retentionAssertSame(1, $deleted, 'Genau der überfällige Fall muss gelöscht werden.');
    $remaining = array_map(static fn (array $row) => (int)$row['id'], $db->rows('SELECT id FROM flz_dpa_cases ORDER BY id'));
    retentionAssertSame([$recentClosed, $borderlineClosed, $active, $paused], $remaining, 'Nicht überfällige und offene Fälle müssen erhalten bleiben.');
    $auditCases = array_map(static fn (array $row) => (int)$row['case_id'], $db->rows('SELECT DISTINCT case_id FROM flz_dpa_audit ORDER BY case_id'));
    retentionAssertSame([$recentClosed, $borderlineClosed, $active, $paused], $auditCases, 'Das Audit des gelöschten Falls muss entfernt sein, fremdes Audit bleibt.');

    // Idempotenz / Restore-Verhalten: erneuter Lauf löscht nichts mehr.
    retentionAssertSame(0, $service->deleteExpiredCases(), 'Ein erneuter Lauf muss idempotent sein.');

    echo "DpaRetentionServiceTest: OK\n";
}
