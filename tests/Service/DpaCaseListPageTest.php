<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';

use OCA\FlzDpa\Db\CaseRepository;
use OCA\FlzDpa\Service\DpaCaseService;
use OCA\FlzDpa\Service\DpaCaseStoreService;
use OCA\FlzDpa\Tests\Support\DpaTestContext;
use OCA\FlzDpa\Tests\Support\SqliteTestConnection;

/*
 * Invariante: Die paginierte Fallliste liefert lückenlos aufeinanderfolgende
 * Seiten ohne Dubletten, meldet die stabile Gesamtzahl unabhängig von der
 * Seitengröße und deckelt das Limit. list() bleibt als ungepaginierte
 * Rückgabe erhalten. Nicht-BR sieht weder Fälle noch eine Gesamtzahl.
 */
if (!extension_loaded('FFI'))
{
    fwrite(STDERR, "DpaCaseListPageTest: nicht vollständig verifiziert (PHP-FFI fehlt).\n");
    exit(2);
}

function pageAssertSame(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual)
    {
        throw new RuntimeException($message . ' Erwartet: ' . var_export($expected, true) . '; erhalten: ' . var_export($actual, true));
    }
}

function pageMakeDb(): SqliteTestConnection
{
    $filename = tempnam(sys_get_temp_dir(), 'flz_dpa_page_') . '.sqlite';
    $db = new SqliteTestConnection($filename);
    $db->execute('CREATE TABLE flz_dpa_cases (id INTEGER PRIMARY KEY AUTOINCREMENT, employee_uid TEXT NOT NULL, revision INTEGER NOT NULL, state TEXT NOT NULL, closed_at INTEGER NULL, payload TEXT NOT NULL)');
    $db->execute('CREATE TABLE flz_dpa_audit (id INTEGER PRIMARY KEY AUTOINCREMENT, case_id INTEGER NOT NULL, actor_uid TEXT NOT NULL, actor_party TEXT NOT NULL, action TEXT NOT NULL, occurred_at INTEGER NOT NULL, from_revision INTEGER NOT NULL, to_revision INTEGER NOT NULL, from_state TEXT NULL, to_state TEXT NOT NULL, closure_reason TEXT NULL)');
    $db->execute('CREATE TABLE flz_dpa_case_log (id INTEGER PRIMARY KEY AUTOINCREMENT, case_id INTEGER NOT NULL, kind TEXT NOT NULL, occurred_at TEXT NULL, result TEXT NULL, note TEXT NULL, actor_uid TEXT NOT NULL, created_at INTEGER NOT NULL)');
    return $db;
}

function pageMakeStore(DpaTestContext $context, SqliteTestConnection $db): DpaCaseStoreService
{
    $users = new class implements \OCP\IUserManager
    {
        public array $users = [];
        public function get(string $userId): ?\OCP\IUser { return $this->users[$userId] ?? null; }
        public function userExists(string $userId): bool { return isset($this->users[$userId]); }
        public function search(string $pattern, ?int $limit = null, ?int $offset = null): array { return []; }
    };
    $users->users['eb-demo'] = new class implements \OCP\IUser
    {
        public function getUID() { return 'eb-demo'; }
        public function getDisplayName() { return 'eb-demo'; }
        public function isEnabled() { return true; }
    };
    foreach (['employee-1', 'employee-2', 'employee-3'] as $uid)
    {
        $users->users[$uid] = new class($uid) implements \OCP\IUser
        {
            public function __construct(private string $uid) {}
            public function getUID() { return $this->uid; }
            public function getDisplayName() { return 'Name ' . $this->uid; }
            public function isEnabled() { return true; }
        };
    }
    return new DpaCaseStoreService(
        new DpaCaseService($context->resolver(), $context->timezone(), $context->clock),
        new CaseRepository($db),
        $context->resolver(),
        $users,
        $context->groups,
        $context->clock,
        ['assistenten-demo'],
        'eb-members',
    );
}

$context = new DpaTestContext();
$db = pageMakeDb();
$store = pageMakeStore($context, $db);

$ids = [];
foreach (['employee-1', 'employee-2', 'employee-3'] as $employee)
{
    $ids[] = $store->openCase($employee, 'assistenten-demo', 'eb-demo', new DateTimeImmutable('2026-12-01T09:00:00+00:00'))->id;
}

// Seite 1: Limit 2 liefert die ersten beiden Fälle mit stabiler Gesamtzahl.
$page1 = $store->listPage(2, 0);
pageAssertSame(3, $page1['total'], 'Die Gesamtzahl muss alle Fälle melden.');
pageAssertSame(2, $page1['limit'], 'Das effektive Limit muss gemeldet werden.');
pageAssertSame(0, $page1['offset'], 'Der Offset muss gemeldet werden.');
pageAssertSame([$ids[0], $ids[1]], array_column($page1['cases'], 'id'), 'Seite 1 muss die ersten beiden Fälle in Reihenfolge liefern.');
pageAssertSame('Name employee-1', $page1['cases'][0]['employee_display_name'], 'Der Anzeigename muss aufgelöst werden.');

// Seite 2: restlicher Fall, keine Dublette, leere Seite 3.
$page2 = $store->listPage(2, 2);
pageAssertSame([$ids[2]], array_column($page2['cases'], 'id'), 'Seite 2 muss genau den übrigen Fall liefern.');
pageAssertSame(3, $page2['total'], 'Die Gesamtzahl darf sich zwischen den Seiten nicht ändern.');
$page3 = $store->listPage(2, 4);
pageAssertSame([], $page3['cases'], 'Eine Seite hinter dem Ende muss leer sein.');
pageAssertSame(3, $page3['total'], 'Auch die leere Seite meldet die Gesamtzahl.');

// Lückenlose Abdeckung: alle Seiten zusammen ergeben genau die Gesamtzahl ohne Dubletten.
$all = [];
for ($offset = 0; $offset < 3; $offset += 2)
{
    foreach ($store->listPage(2, $offset)['cases'] as $row)
    {
        $all[] = $row['id'];
    }
}
pageAssertSame($ids, $all, 'Die paginationierte Liste muss lückenlos und ohne Dubletten sein.');

// Limit-Deckel: 500 wird auf 200 gedeckelt, Default ist 50.
$pageCapped = $store->listPage(500, 0);
pageAssertSame(200, $pageCapped['limit'], 'Das Limit muss auf 200 gedeckelt werden.');
$pageDefault = $store->listPage(0, 0);
pageAssertSame(50, $pageDefault['limit'], 'Limit 0 muss den Default 50 liefern.');

// list() bleibt die ungepaginierte Rückgabe aller Fälle.
pageAssertSame($ids, array_column($store->list(), 'id'), 'list() muss weiterhin alle Fälle liefern.');

// Negativ: Ein Nicht-BR-Akteur sieht keine Liste und keine Gesamtzahl.
$context->user->uid = 'gf-user';
$pageGf = $store->listPage(50, 0);
pageAssertSame([], $pageGf['cases'], 'Nicht-BR darf keine Fälle sehen.');
pageAssertSame(0, $pageGf['total'], 'Nicht-BR darf keine Gesamtzahl sehen.');

echo "DpaCaseListPageTest passed\n";
