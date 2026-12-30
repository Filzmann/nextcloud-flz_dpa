<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/bootstrap.php';

use OCA\FlzDpa\Db\CaseRepository;
use OCA\FlzDpa\Domain\CaseFile;
use OCA\FlzDpa\Domain\DpaActor;
use OCA\FlzDpa\Domain\DpaParty;
use OCA\FlzDpa\PublicApi\V1\Contract;
use OCA\FlzDpa\PublicApi\V1\DpaDMarkProvider;
use OCA\FlzDpa\Tests\Support\SqliteTestConnection;

/*
 * Invariante: Der öffentliche V1-Vertrag „dpa-d-marked“ liefert ausschließlich die
 * UIDs der D-markierten Fälle (unabhängig von einer Absicherung), sortiert und
 * eindeutig, im fest vereinbarten additiven Format (contract, version, uids) und
 * erzeugt dabei kein Audit. Handshake über Contract::VERSION.
 * SQLite/FFI-Test auf echter Persistenz; beweist weder HTTP noch Consumer-DI.
 */
if (!extension_loaded('FFI'))
{
    fwrite(STDERR, "DpaDMarkContractTest: nicht vollständig verifiziert (PHP-FFI fehlt).\n");
    exit(2);
}

function dmarkAssertSame(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual)
    {
        throw new RuntimeException($message . ' Erwartet: ' . var_export($expected, true) . '; erhalten: ' . var_export($actual, true));
    }
}

dmarkAssertSame('flz_dpa', Contract::APP_ID, 'Contract::APP_ID muss die App-ID sein.');
dmarkAssertSame('dpa-d-marked', DpaDMarkProvider::CONTRACT, 'Der D-Mark-Vertrag muss dpa-d-marked heißen.');

$filename = tempnam(sys_get_temp_dir(), 'flz_dpa_dmark_') . '.sqlite';
$db = new SqliteTestConnection($filename);
$db->execute('CREATE TABLE flz_dpa_cases (id INTEGER PRIMARY KEY AUTOINCREMENT, employee_uid TEXT NOT NULL, revision INTEGER NOT NULL, state TEXT NOT NULL, closed_at INTEGER NULL, payload TEXT NOT NULL)');
$db->execute('CREATE TABLE flz_dpa_audit (id INTEGER PRIMARY KEY AUTOINCREMENT, case_id INTEGER NOT NULL, actor_uid TEXT NOT NULL, actor_party TEXT NOT NULL, action TEXT NOT NULL, occurred_at INTEGER NOT NULL, from_revision INTEGER NOT NULL, to_revision INTEGER NOT NULL, from_state TEXT NULL, to_state TEXT NOT NULL, closure_reason TEXT NULL)');
$db->execute('CREATE TABLE flz_dpa_case_log (id INTEGER PRIMARY KEY AUTOINCREMENT, case_id INTEGER NOT NULL, kind TEXT NOT NULL, occurred_at TEXT NULL, result TEXT NULL, note TEXT NULL, actor_uid TEXT NOT NULL, created_at INTEGER NOT NULL)');
$repository = new CaseRepository($db);
$provider = new DpaDMarkProvider($repository);

dmarkAssertSame('1.0', $provider->contractVersion(), 'Der Vertrag muss Version 1.0 melden.');
dmarkAssertSame('dpa-d-marked', $provider->contractId(), 'Der Vertrag muss seine Kennung melden.');
dmarkAssertSame(['contract' => 'dpa-d-marked', 'version' => '1.0', 'uids' => [], 'capacities' => []], $provider->dMarkedUids(), 'Ohne Fälle muss der Vertrag eine leere Liste liefern.');
dmarkAssertSame(false, $provider->isDMarked('niemand'), 'Ohne Fälle darf keine UID als D-markiert gelten.');

$actor = new DpaActor('br-demo', DpaParty::BR);
$at = new DateTimeImmutable('2026-12-20T09:00:00Z');
$mk = static fn (string $emp, bool $dMarked) => new CaseFile($emp, $at, $actor, [], ['assistenten-demo'], 'eb-demo', true, $dMarked, null);

$markedA = $repository->create($mk('emp-a', true), $actor, $at);
$unmarked = $repository->create($mk('emp-b', false), $actor, $at);
$markedB = $repository->create($mk('emp-c', true), $actor, $at);
// Doppeltes „D“ derselben UID über einen zweiten Fall: Liste bleibt eindeutig.
$markedA2 = $repository->create($mk('emp-a', true), $actor, $at);
// D-markierter Fall mit Absicherung: capacity_hundredths wird mitgeliefert.
$withSecurity = new CaseFile('emp-c', $at, $actor, [], ['assistenten-demo'], 'eb-demo', true, true, ['type' => 'hours', 'hours_hundredths' => 4000, 'gross_cents' => null, 'capacity_hundredths' => 4000]);
$repository->create($withSecurity, $actor, $at);

$result = $provider->dMarkedUids();
dmarkAssertSame('dpa-d-marked', $result['contract'], 'Der Vertrag muss seine Kennung führen.');
dmarkAssertSame('1.0', $result['version'], 'Der Vertrag muss die Version führen.');
dmarkAssertSame(['emp-a', 'emp-c'], $result['uids'], 'Nur D-markierte UIDs, sortiert und eindeutig, dürfen geliefert werden — auch ohne Absicherung.');
dmarkAssertSame(['emp-a' => null, 'emp-c' => 4000], $result['capacities'], 'capacities muss je UID die Absicherung in Hundertstel-Stunden liefern (null ohne Absicherung).');
dmarkAssertSame(true, $provider->isDMarked('emp-a'), 'D-markierte UID muss erkannt werden.');
dmarkAssertSame(false, $provider->isDMarked('emp-b'), 'Nicht markierte UID darf nicht als D-markiert gelten.');
dmarkAssertSame(false, $provider->isDMarked(''), 'Leere UID darf nicht als D-markiert gelten.');
dmarkAssertSame(5, (int)($db->rows('SELECT COUNT(*) AS c FROM flz_dpa_audit')[0]['c'] ?? 0), 'Der Vertragsleser darf kein Audit erzeugen (nur die fünf Fallanlagen).');

echo "DpaDMarkContractTest: OK\n";
