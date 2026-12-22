<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';

use OCA\FlzDpa\Db\CaseAuditAction;
use OCA\FlzDpa\Db\CaseRepository;
use OCA\FlzDpa\Domain\DpaActor;
use OCA\FlzDpa\Domain\DpaParty;
use OCA\FlzDpa\Service\DpaCaseService;
use OCA\FlzDpa\Service\DpaCaseStoreService;
use OCA\FlzDpa\Tests\Support\DpaTestContext;
use OCA\FlzDpa\Tests\Support\SqliteTestConnection;
use OCP\IUser;
use OCP\IUserManager;

/*
 * Invariante: Ein aktiver Fall ohne DPA-Verlängerung für den laufenden Monat wird
 * automatisch im Folgemonat nach dem Beschwerdezeitpunkt pausiert (Systemaktion,
 * Audit-Akteur „system“). Eine Verlängerung mit Geltungsmonat >= laufendem Monat
 * hält den Fall aktiv; der Monat des Beschwerdezeitpunkts selbst bleibt unberührt.
 * Der Lauf ist idempotent und pausiert bereits pausierte oder abgeschlossene Fälle nicht.
 * Testet Persistenz und Audit auf echter SQLite-Transaktion (FFI), nicht HTTP/CSRF.
 */
if (!extension_loaded('FFI'))
{
    fwrite(STDERR, "DpaAutoPauseTest: nicht vollständig verifiziert (PHP-FFI fehlt).\n");
    exit(2);
}

final class AutoPauseFakeUser implements IUser
{
    public function __construct(public string $uid, public bool $enabled = true) {}
    public function getUID() { return $this->uid; }
    public function getDisplayName() { return $this->uid; }
    public function isEnabled() { return $this->enabled; }
}

final class AutoPauseFakeUserManager implements IUserManager
{
    /** @var array<string, AutoPauseFakeUser> */
    public array $users = [];
    public function get(string $userId): ?IUser { return $this->users[$userId] ?? null; }
    public function userExists(string $userId): bool { return isset($this->users[$userId]); }
    public function search(string $pattern, ?int $limit = null, ?int $offset = null): array
    {
        return array_values($this->users);
    }
}

function autoPauseAssertSame(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual)
    {
        throw new RuntimeException($message . ' Erwartet: ' . var_export($expected, true) . '; erhalten: ' . var_export($actual, true));
    }
}

// Testuhr steht auf 2026-12-04 (laufender Monat 2026-12).
$context = new DpaTestContext();
$filename = tempnam(sys_get_temp_dir(), 'flz_dpa_autopause_') . '.sqlite';
$db = new SqliteTestConnection($filename);
$db->execute('CREATE TABLE flz_dpa_cases (id INTEGER PRIMARY KEY AUTOINCREMENT, employee_uid TEXT NOT NULL, revision INTEGER NOT NULL, state TEXT NOT NULL, closed_at INTEGER NULL, payload TEXT NOT NULL)');
$db->execute('CREATE TABLE flz_dpa_audit (id INTEGER PRIMARY KEY AUTOINCREMENT, case_id INTEGER NOT NULL, actor_uid TEXT NOT NULL, actor_party TEXT NOT NULL, action TEXT NOT NULL, occurred_at INTEGER NOT NULL, from_revision INTEGER NOT NULL, to_revision INTEGER NOT NULL, from_state TEXT NULL, to_state TEXT NOT NULL, closure_reason TEXT NULL)');
$db->execute('CREATE TABLE flz_dpa_case_log (id INTEGER PRIMARY KEY AUTOINCREMENT, case_id INTEGER NOT NULL, kind TEXT NOT NULL, occurred_at TEXT NULL, result TEXT NULL, note TEXT NULL, actor_uid TEXT NOT NULL, created_at INTEGER NOT NULL)');
$repository = new CaseRepository($db);

$users = new AutoPauseFakeUserManager();
$users->users['employee-demo'] = new AutoPauseFakeUser('employee-demo');
$users->users['eb-demo'] = new AutoPauseFakeUser('eb-demo');

$service = new DpaCaseService($context->resolver(), $context->timezone(), $context->clock);
$store = new DpaCaseStoreService($service, $repository, $context->resolver(), $users, $context->groups, $context->clock, ['assistenten-demo'], 'eb-members');

// Fall A: Beschwerdezeitpunkt im Vormonat, keine Verlängerung.
$caseA = $store->openCase('employee-demo', 'assistenten-demo', 'eb-demo', new DateTimeImmutable('2026-11-10T09:00:00+00:00'));
// Fall B: Vormonat, Verlängerung mit Geltungsmonat laufender Monat (Stichtag 15., jetzt 04.12. => 2026-12).
$caseB = $store->openCase('employee-demo', 'assistenten-demo', 'eb-demo', new DateTimeImmutable('2026-11-05T09:00:00+00:00'));
$store->addExtension($caseB->id, $caseB->revision, 'AS hat sich in der Sprechstunde gemeldet');
// Fall C: Beschwerdezeitpunkt im laufenden Monat.
$caseC = $store->openCase('employee-demo', 'assistenten-demo', 'eb-demo', new DateTimeImmutable('2026-12-01T09:00:00+00:00'));
// Fall D: Vormonat, nur eine abgelaufene Verlängerung (Geltungsmonat 2026-11).
$caseD = $store->openCase('employee-demo', 'assistenten-demo', 'eb-demo', new DateTimeImmutable('2026-11-20T09:00:00+00:00'));
$loadedD = $store->load($caseD->id);
$brActor = new DpaActor('br-user', DpaParty::BR);
$loadedD->case->addExtension($brActor, $loadedD->revision, 'Abgelaufene Verlängerung', '2026-11');
$repository->save($loadedD, $brActor, CaseAuditAction::UPDATE, new DateTimeImmutable('@' . $context->clock->getTime()));
// Fall E: bereits pausiert (BR-Pause).
$caseE = $store->openCase('employee-demo', 'assistenten-demo', 'eb-demo', new DateTimeImmutable('2026-11-11T09:00:00+00:00'));
$store->pauseCase($caseE->id, $store->load($caseE->id)->revision);
$revisionEBefore = $store->load($caseE->id)->revision;

$paused = $store->autoPauseDueCases();
autoPauseAssertSame(2, $paused, 'Genau die aktiven Fälle A und D ohne gültige Verlängerung müssen pausiert werden.');

autoPauseAssertSame('paused', $store->load($caseA->id)->case->snapshot()['lifecycle']['status'], 'Fall A (Vormonat, keine Verlängerung) muss pausiert sein.');
autoPauseAssertSame('active', $store->load($caseB->id)->case->snapshot()['lifecycle']['status'], 'Fall B (Verlängerung für den laufenden Monat) muss aktiv bleiben.');
autoPauseAssertSame('active', $store->load($caseC->id)->case->snapshot()['lifecycle']['status'], 'Fall C (Beschwerdezeitpunkt im laufenden Monat) muss aktiv bleiben.');
autoPauseAssertSame('paused', $store->load($caseD->id)->case->snapshot()['lifecycle']['status'], 'Fall D (nur abgelaufene Verlängerung) muss pausiert sein.');
autoPauseAssertSame($revisionEBefore, $store->load($caseE->id)->revision, 'Ein bereits pausierter Fall darf nicht erneut verändert werden.');

// Audit: Die automatische Pausierung muss als Systemaktion protokolliert sein.
$pauseAudits = $db->rows('SELECT case_id, actor_uid, actor_party, action, from_state, to_state FROM flz_dpa_audit WHERE action = \'pause\' AND case_id IN (' . (int)$caseA->id . ',' . (int)$caseD->id . ') ORDER BY case_id');
autoPauseAssertSame(2, count($pauseAudits), 'Für A und D muss je ein Pause-Audit existieren.');
foreach ($pauseAudits as $row)
{
    autoPauseAssertSame('system', $row['actor_uid'], 'Die automatische Pausierung muss den System-Akteur protokollieren.');
    autoPauseAssertSame('system', $row['actor_party'], 'Die automatische Pausierung muss die System-Partei protokollieren.');
    autoPauseAssertSame('active', $row['from_state'], 'Die automatische Pausierung geht von active aus.');
    autoPauseAssertSame('paused', $row['to_state'], 'Die automatische Pausierung endet in paused.');
}

// Idempotenz: Ein zweiter Lauf pausiert nichts mehr und verändert keine Revision.
$revisionsBefore = [];
foreach ([$caseA, $caseB, $caseC, $caseD, $caseE] as $c)
{
    $revisionsBefore[$c->id] = $store->load($c->id)->revision;
}
$pausedAgain = $store->autoPauseDueCases();
autoPauseAssertSame(0, $pausedAgain, 'Ein wiederholter Lauf muss idempotent sein und nichts pausieren.');
foreach ([$caseA, $caseB, $caseC, $caseD, $caseE] as $c)
{
    autoPauseAssertSame($revisionsBefore[$c->id], $store->load($c->id)->revision, 'Ein wiederholter Lauf darf keine Revision verändern (Fall #' . $c->id . ').');
}

echo "DpaAutoPauseTest: OK\n";
