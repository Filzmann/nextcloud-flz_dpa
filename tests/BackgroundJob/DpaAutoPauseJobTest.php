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

    use OCA\FlzDpa\BackgroundJob\DpaAutoPauseJob;
    use OCA\FlzDpa\Db\CaseRepository;
    use OCA\FlzDpa\Domain\CaseFile;
    use OCA\FlzDpa\Domain\DpaActor;
    use OCA\FlzDpa\Domain\DpaParty;
    use OCA\FlzDpa\Service\DpaCaseService;
    use OCA\FlzDpa\Service\DpaCaseStoreService;
    use OCA\FlzDpa\Tests\Support\DpaTestContext;
    use OCA\FlzDpa\Tests\Support\SqliteTestConnection;
    use OCP\IUser;
    use OCP\IUserManager;
    use Psr\Log\LoggerInterface;

    /*
     * Invariante: Der tägliche Auto-Pause-Job ruft den Store-Service auf; ein aktiver
     * Fall aus dem Vormonat ohne Verlängerung wird pausiert, ein Fall mit Verlängerung
     * für den laufenden Monat bleibt aktiv. Testuhr: 2026-12-04 (laufender Monat 2026-12).
     */
    if (!extension_loaded('FFI'))
    {
        fwrite(STDERR, "DpaAutoPauseJobTest: nicht vollständig verifiziert (PHP-FFI fehlt).\n");
        exit(2);
    }

    final class AutoPauseJobFakeLogger implements LoggerInterface
    {
        public array $infos = [];
        public function info(string $message, array $context = []): void { $this->infos[] = [$message, $context]; }
        public function error(string $message, array $context = []): void {}
    }

    final class AutoPauseJobFakeUser implements IUser
    {
        public function __construct(public string $uid) {}
        public function getUID() { return $this->uid; }
        public function getDisplayName() { return $this->uid; }
        public function isEnabled() { return true; }
    }

    final class AutoPauseJobFakeUserManager implements IUserManager
    {
        public function get(string $userId): ?IUser { return new AutoPauseJobFakeUser($userId); }
        public function userExists(string $userId): bool { return true; }
        public function search(string $pattern, ?int $limit = null, ?int $offset = null): array { return []; }
    }

    $context = new DpaTestContext();
    $filename = tempnam(sys_get_temp_dir(), 'flz_dpa_autopausejob_') . '.sqlite';
    $db = new SqliteTestConnection($filename);
    $db->execute('CREATE TABLE flz_dpa_cases (id INTEGER PRIMARY KEY AUTOINCREMENT, employee_uid TEXT NOT NULL, revision INTEGER NOT NULL, state TEXT NOT NULL, closed_at INTEGER NULL, payload TEXT NOT NULL)');
    $db->execute('CREATE TABLE flz_dpa_audit (id INTEGER PRIMARY KEY AUTOINCREMENT, case_id INTEGER NOT NULL, actor_uid TEXT NOT NULL, actor_party TEXT NOT NULL, action TEXT NOT NULL, occurred_at INTEGER NOT NULL, from_revision INTEGER NOT NULL, to_revision INTEGER NOT NULL, from_state TEXT NULL, to_state TEXT NOT NULL, closure_reason TEXT NULL)');
    $db->execute('CREATE TABLE flz_dpa_case_log (id INTEGER PRIMARY KEY AUTOINCREMENT, case_id INTEGER NOT NULL, kind TEXT NOT NULL, occurred_at TEXT NULL, result TEXT NULL, note TEXT NULL, actor_uid TEXT NOT NULL, created_at INTEGER NOT NULL)');
    $repository = new CaseRepository($db);

    $service = new DpaCaseService($context->resolver(), $context->timezone(), $context->clock);
    $store = new DpaCaseStoreService($service, $repository, $context->resolver(), new AutoPauseJobFakeUserManager(), $context->groups, $context->clock, ['assistenten-demo'], 'eb-members');

    // Vormonat ohne Verlängerung => fällig; laufender Monat => nicht fällig.
    $due = $store->openCase('employee-demo', 'assistenten-demo', 'eb-demo', new DateTimeImmutable('2026-11-10T09:00:00+00:00'));
    $current = $store->openCase('employee-demo', 'assistenten-demo', 'eb-demo', new DateTimeImmutable('2026-12-01T09:00:00+00:00'));

    $logger = new AutoPauseJobFakeLogger();
    $job = new DpaAutoPauseJob($context->clock, $store, $logger);
    if ($job->interval !== 86400)
    {
        throw new RuntimeException('Der Auto-Pause-Job muss täglich laufen.');
    }
    $job->execute(null);

    $status = static fn (int $id): string => $store->load($id)->case->snapshot()['lifecycle']['status'];
    if ($status($due->id) !== 'paused')
    {
        throw new RuntimeException('Der Job muss den aktiven Fall aus dem Vormonat pausieren.');
    }
    if ($status($current->id) !== 'active')
    {
        throw new RuntimeException('Der Job darf einen Fall mit Beschwerdezeitpunkt im laufenden Monat nicht pausieren.');
    }
    if (count($logger->infos) !== 1 || (int)($logger->infos[0][1]['paused'] ?? 0) !== 1)
    {
        throw new RuntimeException('Der Job muss genau einen pausierten Fall loggen.');
    }

    // Idempotenz: zweiter Lauf ohne Log und ohne Änderung.
    $job->execute(null);
    if (count($logger->infos) !== 1)
    {
        throw new RuntimeException('Ein zweiter Joblauf darf nichts mehr pausieren oder loggen.');
    }
    if ($status($due->id) !== 'paused')
    {
        throw new RuntimeException('Der zweite Joblauf darf den Stand nicht verändern.');
    }

    echo "DpaAutoPauseJobTest: OK\n";
}
