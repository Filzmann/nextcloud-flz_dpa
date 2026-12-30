<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/bootstrap.php';

use OCA\FlzDpa\Db\CaseRepository;
use OCA\FlzDpa\PublicApi\V1\Contract;
use OCA\FlzDpa\PublicApi\V1\DpaExtensionProvider;
use OCA\FlzDpa\Service\DpaCaseService;
use OCA\FlzDpa\Service\DpaCaseStoreService;
use OCA\FlzDpa\Tests\Support\DpaTestContext;
use OCA\FlzDpa\Tests\Support\SqliteTestConnection;

/*
 * Invariante: Der öffentliche V1-Vertrag „dpa-extension“ erfasst eine
 * DPA-Verlängerung direkt im offenen Fall der betroffenen Person und liefert
 * den additiven Consumer-Ausschnitt (case_id, revision, applies_month, note).
 * BR-only; jeder fachliche Fehler ist fail-closed (null). Handshake über
 * Contract::VERSION. SQLite/FFI-Test auf echter Persistenz; beweist weder
 * HTTP noch Consumer-DI.
 */
if (!extension_loaded('FFI'))
{
    fwrite(STDERR, "DpaExtensionContractTest: nicht vollständig verifiziert (PHP-FFI fehlt).\n");
    exit(2);
}

function extcAssertSame(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual)
    {
        throw new RuntimeException($message . ' Erwartet: ' . var_export($expected, true) . '; erhalten: ' . var_export($actual, true));
    }
}

function extcMakeStore(DpaTestContext $context, SqliteTestConnection $db): DpaCaseStoreService
{
    $users = new class implements \OCP\IUserManager
    {
        public array $users = [];
        public function get(string $userId): ?\OCP\IUser { return $this->users[$userId] ?? null; }
        public function userExists(string $userId): bool { return isset($this->users[$userId]); }
        public function search(string $pattern, ?int $limit = null, ?int $offset = null): array { return []; }
    };
    foreach (['employee-demo', 'eb-demo', 'employee-other'] as $uid)
    {
        $users->users[$uid] = new class ($uid) implements \OCP\IUser
        {
            public function __construct(private string $uid) {}
            public function getUID() { return $this->uid; }
            public function getDisplayName() { return $this->uid; }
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
        15,
    );
}

function extcMakeDb(): SqliteTestConnection
{
    $filename = tempnam(sys_get_temp_dir(), 'flz_dpa_extc_') . '.sqlite';
    $db = new SqliteTestConnection($filename);
    $db->execute('CREATE TABLE flz_dpa_cases (id INTEGER PRIMARY KEY AUTOINCREMENT, employee_uid TEXT NOT NULL, revision INTEGER NOT NULL, state TEXT NOT NULL, closed_at INTEGER NULL, payload TEXT NOT NULL)');
    $db->execute('CREATE TABLE flz_dpa_audit (id INTEGER PRIMARY KEY AUTOINCREMENT, case_id INTEGER NOT NULL, actor_uid TEXT NOT NULL, actor_party TEXT NOT NULL, action TEXT NOT NULL, occurred_at INTEGER NOT NULL, from_revision INTEGER NOT NULL, to_revision INTEGER NOT NULL, from_state TEXT NULL, to_state TEXT NOT NULL, closure_reason TEXT NULL)');
    $db->execute('CREATE TABLE flz_dpa_case_log (id INTEGER PRIMARY KEY AUTOINCREMENT, case_id INTEGER NOT NULL, kind TEXT NOT NULL, occurred_at TEXT NULL, result TEXT NULL, note TEXT NULL, actor_uid TEXT NOT NULL, created_at INTEGER NOT NULL)');
    return $db;
}

extcAssertSame('flz_dpa', Contract::APP_ID, 'Contract::APP_ID muss die App-ID sein.');
extcAssertSame('dpa-extension', DpaExtensionProvider::CONTRACT, 'Der Verlängerungs-Vertrag muss dpa-extension heißen.');

$context = new DpaTestContext();
$db = extcMakeDb();
$store = extcMakeStore($context, $db);
$provider = new DpaExtensionProvider($store);

extcAssertSame('1.0', $provider->contractVersion(), 'Der Vertrag muss Version 1.0 melden.');
extcAssertSame('dpa-extension', $provider->contractId(), 'Der Vertrag muss seine Kennung melden.');

// Kein offener Fall -> fail-closed null.
extcAssertSame(null, $provider->requestExtension('employee-demo', 'Notiz'), 'Ohne offenen Fall muss der Vertrag null liefern.');

// Allow: BR eröffnet Fall und verlängert; Testdatum 2026-12-04 (vor Stichtag 15) -> 2026-12.
$case = $store->openCase('employee-demo', 'assistenten-demo', 'eb-demo', new DateTimeImmutable('2026-12-01T09:00:00+00:00'));
$result = $provider->requestExtension('employee-demo', 'Bitte um weitere Absicherung ergänzen');
extcAssertSame($case->id, $result['case_id'] ?? null, 'Der Vertrag muss die Fall-ID liefern.');
extcAssertSame(2, $result['revision'] ?? null, 'Der Vertrag muss die neue Revision liefern.');
extcAssertSame('2026-12', $result['applies_month'] ?? null, 'Vor dem Stichtag muss der aktuelle Monat gelten.');
extcAssertSame('Bitte um weitere Absicherung ergänzen', $result['note'] ?? null, 'Der Vertrag muss die Notiz liefern.');

// Fail-closed: unbekannte Person, leere Notiz, Nicht-BR-Akteur.
extcAssertSame(null, $provider->requestExtension('niemand', 'Notiz'), 'Unbekannte Person muss null liefern.');
extcAssertSame(null, $provider->requestExtension('employee-demo', '   '), 'Leere Notiz muss null liefern.');
$context->user->uid = 'gf-user';
extcAssertSame(null, $provider->requestExtension('employee-demo', 'GF-Notiz'), 'Nicht-BR-Akteur muss null liefern.');
$context->user->uid = 'br-user';
extcAssertSame(2, $store->load($case->id)->revision, 'Fail-closed-Aufrufe dürfen die Revision nicht ändern.');

// Abgeschlossener Fall -> fail-closed null (kein offener Fall mehr vorhanden).
// Abschluss benötigt die Bestätigung beider Entscheidungsparteien (BR und GF).
$store->confirmClosure($case->id, 2, 'agreement');
$context->user->uid = 'gf-user';
$closed = $store->confirmClosure($case->id, 3, 'agreement');
$context->user->uid = 'br-user';
extcAssertSame('closed', $closed->status, 'Der Fall muss nach beider Bestätigungen abgeschlossen sein.');
extcAssertSame(null, $provider->requestExtension('employee-demo', 'Nach Abschluss'), 'Abgeschlossener Fall muss null liefern.');

echo "DpaExtensionContractTest: OK\n";
