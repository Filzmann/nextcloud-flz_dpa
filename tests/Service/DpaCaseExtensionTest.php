<?php
declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';

use OCA\FlzDpa\Db\CaseConflictException;
use OCA\FlzDpa\Db\CaseRepository;
use OCA\FlzDpa\Domain\CaseFile;
use OCA\FlzDpa\Service\DpaCaseService;
use OCA\FlzDpa\Service\DpaCaseStoreService;
use OCA\FlzDpa\Tests\Support\DpaTestContext;
use OCA\FlzDpa\Tests\Support\SqliteTestConnection;

/*
 * Invariante: Eine Verlängerung (DPA-Verlängerung / weitere Absicherung) wird direkt im
 * Fall festgehalten, BR-only, mit CAS-Revision und Audit. Der Geltungsmonat richtet sich
 * nach dem einstellbaren Stichtag (Default 15): bis Stichtag aktueller Monat, danach
 * Folgemonat. Alt-Snapshots ohne extensions-Feld hydratisieren leer.
 */
if (!extension_loaded('FFI'))
{
    fwrite(STDERR, "DpaCaseExtensionTest: nicht vollständig verifiziert (PHP-FFI fehlt).\n");
    exit(2);
}

function extAssertSame(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual)
    {
        throw new RuntimeException($message . ' Erwartet: ' . var_export($expected, true) . '; erhalten: ' . var_export($actual, true));
    }
}

function extMakeStore(DpaTestContext $context, SqliteTestConnection $db, int $cutoffDay = 15): DpaCaseStoreService
{
    $repository = new CaseRepository($db);
    $users = new class implements \OCP\IUserManager
    {
        public array $users = [];
        public function get(string $userId): ?\OCP\IUser { return $this->users[$userId] ?? null; }
        public function userExists(string $userId): bool { return isset($this->users[$userId]); }
        public function search(string $pattern, ?int $limit = null, ?int $offset = null): array { return []; }
    };
    $users->users['employee-demo'] = new class implements \OCP\IUser
    {
        public function getUID() { return 'employee-demo'; }
        public function getDisplayName() { return 'employee-demo'; }
        public function isEnabled() { return true; }
    };
    $users->users['eb-demo'] = new class implements \OCP\IUser
    {
        public function getUID() { return 'eb-demo'; }
        public function getDisplayName() { return 'eb-demo'; }
        public function isEnabled() { return true; }
    };
    return new DpaCaseStoreService(
        new DpaCaseService($context->resolver(), $context->timezone(), $context->clock),
        $repository,
        $context->resolver(),
        $users,
        $context->groups,
        $context->clock,
        ['assistenten-demo'],
        'eb-members',
        $cutoffDay,
    );
}

function extMakeDb(): SqliteTestConnection
{
    $filename = tempnam(sys_get_temp_dir(), 'flz_dpa_ext_') . '.sqlite';
    $db = new SqliteTestConnection($filename);
    $db->execute('CREATE TABLE flz_dpa_cases (id INTEGER PRIMARY KEY AUTOINCREMENT, employee_uid TEXT NOT NULL, revision INTEGER NOT NULL, state TEXT NOT NULL, closed_at INTEGER NULL, payload TEXT NOT NULL)');
    $db->execute('CREATE TABLE flz_dpa_audit (id INTEGER PRIMARY KEY AUTOINCREMENT, case_id INTEGER NOT NULL, actor_uid TEXT NOT NULL, actor_party TEXT NOT NULL, action TEXT NOT NULL, occurred_at INTEGER NOT NULL, from_revision INTEGER NOT NULL, to_revision INTEGER NOT NULL, from_state TEXT NULL, to_state TEXT NOT NULL, closure_reason TEXT NULL)');
    $db->execute('CREATE TABLE flz_dpa_case_log (id INTEGER PRIMARY KEY AUTOINCREMENT, case_id INTEGER NOT NULL, kind TEXT NOT NULL, occurred_at TEXT NULL, result TEXT NULL, note TEXT NULL, actor_uid TEXT NOT NULL, created_at INTEGER NOT NULL)');
    return $db;
}

$context = new DpaTestContext();
$db = extMakeDb();
$store = extMakeStore($context, $db);

// Allow: BR hängt eine Verlängerung an; Testdatum 2026-12-04 (vor Stichtag 15) -> Geltungsmonat 2026-12.
$case = $store->openCase('employee-demo', 'assistenten-demo', 'eb-demo', new DateTimeImmutable('2026-12-01T09:00:00+00:00'));
$id = $case->id;
$stored = $store->addExtension($id, 1, 'Bitte um weitere Absicherung ergänzen');
extAssertSame(2, $stored->revision, 'Die Verlängerung muss die Revision erhöhen.');
$snapshot = $stored->case->snapshot();
extAssertSame(1, count($snapshot['extensions'] ?? []), 'Die Verlängerung muss im Snapshot festgehalten werden.');
extAssertSame('2026-12', $snapshot['extensions'][0]['applies_month'] ?? null, 'Vor dem Stichtag muss der aktuelle Monat gelten.');
extAssertSame('Bitte um weitere Absicherung ergänzen', $snapshot['extensions'][0]['note'] ?? null, 'Die Notiz muss persistiert sein.');
extAssertSame('br-user', $snapshot['extensions'][0]['actor_uid'] ?? null, 'Der handelnde BR-Akteur muss persistiert sein.');

// BR-Ansicht projiziert die Verlängerungen.
$view = $store->view($id);
extAssertSame('2026-12', $view['extensions'][0]['applies_month'] ?? null, 'Die Fallansicht muss den Geltungsmonat zeigen.');

// Stichtag: nach dem 15. gilt der Folgemonat (Umschaltung am Stichtag selbst inklusive).
$context->clock->timestamp = (new DateTimeImmutable('2026-12-16T09:00:00Z'))->getTimestamp();
$storeAfter = extMakeStore($context, $db);
$storedAfter = $storeAfter->addExtension($id, $stored->revision, 'Weitere Absicherung ab Folgemonat');
extAssertSame('2027-01', $storedAfter->case->snapshot()['extensions'][1]['applies_month'] ?? null, 'Nach dem Stichtag muss der Folgemonat gelten.');
// Einstellbarer Stichtag: Stichtag 3, Testdatum 2026-12-04 -> Folgemonat.
$context->clock->timestamp = (new DateTimeImmutable('2026-12-04T09:00:00Z'))->getTimestamp();
$storeCutoff3 = extMakeStore($context, $db, 3);
$storedCutoff3 = $storeCutoff3->addExtension($id, $storedAfter->revision, 'Stichtag 3 greift');
extAssertSame('2027-01', $storedCutoff3->case->snapshot()['extensions'][2]['applies_month'] ?? null, 'Ein kleinerer Stichtag muss den Folgemonat liefern.');
$context->clock->timestamp = (new DateTimeImmutable('2026-12-03T09:00:00Z'))->getTimestamp();
$storeCutoff3b = extMakeStore($context, $db, 3);
$storedCutoff3b = $storeCutoff3b->addExtension($id, $storedCutoff3->revision, 'Am Stichtag noch aktueller Monat');
extAssertSame('2026-12', $storedCutoff3b->case->snapshot()['extensions'][3]['applies_month'] ?? null, 'Am Stichtag selbst muss noch der aktuelle Monat gelten.');

// Deny: leere Notiz, veraltete Revision, Nicht-BR-Akteur — ohne Zustandsänderung.
$rev = $storedCutoff3b->revision;
foreach ([['   ', $rev], ['Notiz', $rev + 50]] as [$note, $r])
{
    try
    {
        $storeCutoff3b->addExtension($id, $r, $note);
        throw new RuntimeException('Ungültige Verlängerung wurde akzeptiert.');
    }
    catch (InvalidArgumentException|CaseConflictException)
    {
    }
}
$context->user->uid = 'gf-user';
try
{
    $storeCutoff3b->addExtension($id, $rev, 'Notiz');
    throw new RuntimeException('GF durfte eine Verlängerung erfassen.');
}
catch (DomainException)
{
}
$context->user->uid = 'br-user';
extAssertSame($rev, $store->load($id)->revision, 'Abgewiesene Verlängerungen dürfen die Revision nicht ändern.');

// addExtensionForEmployee: findet den offenen Fall der AS; kein offener Fall -> InvalidArgumentException.
$byEmployee = $store->addExtensionForEmployee('employee-demo', 'Verlängerung über Sprechstundenbuch');
extAssertSame($id, $byEmployee->id, 'Die Verlängerung muss an den offenen Fall der AS angehängt werden.');
extAssertSame('2026-12', $byEmployee->case->snapshot()['extensions'][4]['applies_month'] ?? null, 'Auch die AS-basierte Verlängerung muss den Geltungsmonat liefern.');
try
{
    $store->addExtensionForEmployee('unbekannt-demo', 'Notiz');
    throw new RuntimeException('Eine Verlängerung ohne offenen Fall wurde akzeptiert.');
}
catch (InvalidArgumentException)
{
}

// Alt-Snapshot ohne extensions hydratisiert leer.
$legacy = $store->load($id)->case->snapshot();
unset($legacy['extensions']);
extAssertSame([], CaseFile::fromSnapshot($legacy)->snapshot()['extensions'] ?? null, 'Alt-Snapshots ohne extensions müssen leer hydratisieren.');

echo "DpaCaseExtensionTest: OK\n";
