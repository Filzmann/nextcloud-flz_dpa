<?php

declare(strict_types=1);

namespace OCP\BackgroundJob {
    /** Test-only subset of the native Nextcloud TimedJob. */
    abstract class TimedJob
    {
        public int $interval = 0;
        public function __construct(protected $time) {}
        public function setInterval(int $interval): void { $this->interval = $interval; }
        public function execute($argument): void { $this->run($argument); }
        abstract protected function run($argument): void;
    }
}

namespace Psr\Log {
    interface LoggerInterface
    {
        public function info(string $message, array $context = []): void;
        public function error(string $message, array $context = []): void;
    }
}

namespace {
    require_once dirname(__DIR__) . '/bootstrap.php';

    use OCA\FlzDpa\BackgroundJob\DpaRetentionJob;
    use OCA\FlzDpa\Db\CaseRepository;
    use OCA\FlzDpa\Domain\CaseFile;
    use OCA\FlzDpa\Domain\DpaActor;
    use OCA\FlzDpa\Domain\DpaParty;
    use OCA\FlzDpa\Service\DpaRetentionService;
    use OCA\FlzDpa\Tests\Support\DpaTestContext;
    use OCA\FlzDpa\Tests\Support\SqliteTestConnection;
    use Psr\Log\LoggerInterface;

    /*
     * Invariante: Der tägliche Job ruft den Retention-Service auf; ein überfälliger
     * abgeschlossener Fall wird samt Audit gelöscht, ein aktiver Fall bleibt.
     */
    if (!extension_loaded('FFI'))
    {
        fwrite(STDERR, "DpaRetentionJobTest: nicht vollständig verifiziert (PHP-FFI fehlt).\n");
        exit(2);
    }

    final class JobFakeLogger implements LoggerInterface
    {
        public function info(string $message, array $context = []): void {}
        public function error(string $message, array $context = []): void {}
    }

    $context = new DpaTestContext();
    $filename = tempnam(sys_get_temp_dir(), 'flz_dpa_job_') . '.sqlite';
    $db = new SqliteTestConnection($filename);
    $db->execute('CREATE TABLE flz_dpa_cases (id INTEGER PRIMARY KEY AUTOINCREMENT, employee_uid TEXT NOT NULL, revision INTEGER NOT NULL, state TEXT NOT NULL, closed_at INTEGER NULL, payload TEXT NOT NULL)');
    $db->execute('CREATE TABLE flz_dpa_audit (id INTEGER PRIMARY KEY AUTOINCREMENT, case_id INTEGER NOT NULL, actor_uid TEXT NOT NULL, actor_party TEXT NOT NULL, action TEXT NOT NULL, occurred_at INTEGER NOT NULL, from_revision INTEGER NOT NULL, to_revision INTEGER NOT NULL, from_state TEXT NULL, to_state TEXT NOT NULL, closure_reason TEXT NULL)');
    $db->execute('CREATE TABLE flz_dpa_case_log (id INTEGER PRIMARY KEY AUTOINCREMENT, case_id INTEGER NOT NULL, kind TEXT NOT NULL, occurred_at TEXT NULL, result TEXT NULL, note TEXT NULL, actor_uid TEXT NOT NULL, created_at INTEGER NOT NULL)');
    $repository = new CaseRepository($db);
    $actor = new DpaActor('br-user', DpaParty::BR);
    $now = new DateTimeImmutable('@' . $context->clock->getTime());

    $old = $repository->create(new CaseFile('emp-alt', $now, $actor, [], ['assistenten-demo'], 'eb-demo'), $actor, $now)->id;
    $active = $repository->create(new CaseFile('emp-aktiv', $now, $actor, [], ['assistenten-demo'], 'eb-demo'), $actor, $now)->id;
    $db->execute(
        'UPDATE flz_dpa_cases SET state = :state, closed_at = :closed WHERE id = :id',
        [':state' => 'closed', ':closed' => (new DateTimeImmutable('2026-04-01T00:00:00+00:00'))->getTimestamp(), ':id' => $old]
    );

    $job = new DpaRetentionJob($context->clock, new DpaRetentionService($repository, $context->clock, new JobFakeLogger()));
    if ($job->interval !== 86400)
    {
        throw new RuntimeException('Der Retention-Job muss täglich laufen.');
    }
    $job->execute(null);

    $remaining = array_map(static fn (array $row) => (int)$row['id'], $db->rows('SELECT id FROM flz_dpa_cases ORDER BY id'));
    if ($remaining !== [$active])
    {
        throw new RuntimeException('Der Job muss genau den überfälligen Fall löschen; erhalten: ' . json_encode($remaining));
    }
    $audit = $db->rows('SELECT COUNT(*) AS c FROM flz_dpa_audit WHERE case_id = :id', [':id' => $old]);
    if ((int)($audit[0]['c'] ?? -1) !== 0)
    {
        throw new RuntimeException('Das Audit des gelöschten Falls muss entfernt sein.');
    }

    echo "DpaRetentionJobTest: OK\n";
}
