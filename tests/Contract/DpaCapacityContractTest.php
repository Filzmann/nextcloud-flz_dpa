<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/bootstrap.php';

use OCA\FlzDpa\Db\CaseRepository;
use OCA\FlzDpa\Domain\CaseFile;
use OCA\FlzDpa\Domain\DpaActor;
use OCA\FlzDpa\Domain\DpaParty;
use OCA\FlzDpa\PublicApi\V1\Contract;
use OCA\FlzDpa\PublicApi\V1\DpaCapacityProvider;
use OCA\FlzDpa\Tests\Support\SqliteTestConnection;

/*
 * Invariante: Der öffentliche V1-Vertrag „dpa-case-capacity" liefert ausschließlich
 * D-markierte Fälle mit erfasster Absicherung im fest vereinbarten, additiven
 * Datensatz (case_id, employee_uid, employee_group, status, security,
 * capacity_hundredths) und erzeugt dabei kein Audit. Handshake über Contract::VERSION.
 * SQLite/FFI-Test auf echter Persistenz; beweist weder HTTP noch Consumer-DI.
 */
if (!extension_loaded('FFI'))
{
    fwrite(STDERR, "DpaCapacityContractTest: nicht vollständig verifiziert (PHP-FFI fehlt).\n");
    exit(2);
}

function capacityAssertSame(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual)
    {
        throw new RuntimeException($message . ' Erwartet: ' . var_export($expected, true) . '; erhalten: ' . var_export($actual, true));
    }
}

// Handshake: Vertrags-Identität und Version.
capacityAssertSame('flz_dpa', Contract::APP_ID, 'Contract::APP_ID muss die App-ID sein.');
capacityAssertSame('dpa-case-capacity', DpaCapacityProvider::CONTRACT, 'Der Kapazitätsvertrag muss dpa-case-capacity heißen.');

$filename = tempnam(sys_get_temp_dir(), 'flz_dpa_cap_') . '.sqlite';
$db = new SqliteTestConnection($filename);
$db->execute('CREATE TABLE flz_dpa_cases (id INTEGER PRIMARY KEY AUTOINCREMENT, employee_uid TEXT NOT NULL, revision INTEGER NOT NULL, state TEXT NOT NULL, closed_at INTEGER NULL, payload TEXT NOT NULL)');
$db->execute('CREATE TABLE flz_dpa_audit (id INTEGER PRIMARY KEY AUTOINCREMENT, case_id INTEGER NOT NULL, actor_uid TEXT NOT NULL, actor_party TEXT NOT NULL, action TEXT NOT NULL, occurred_at INTEGER NOT NULL, from_revision INTEGER NOT NULL, to_revision INTEGER NOT NULL, from_state TEXT NULL, to_state TEXT NOT NULL, closure_reason TEXT NULL)');
$db->execute('CREATE TABLE flz_dpa_case_log (id INTEGER PRIMARY KEY AUTOINCREMENT, case_id INTEGER NOT NULL, kind TEXT NOT NULL, occurred_at TEXT NULL, result TEXT NULL, note TEXT NULL, actor_uid TEXT NOT NULL, created_at INTEGER NOT NULL)');
$repository = new CaseRepository($db);
$provider = new DpaCapacityProvider($repository);

capacityAssertSame('1.0', $provider->contractVersion(), 'Der Vertrag muss Version 1.0 melden.');
capacityAssertSame('dpa-case-capacity', $provider->contractId(), 'Der Vertrag muss seine Kennung melden.');
capacityAssertSame(['contract' => 'dpa-case-capacity', 'version' => '1.0', 'cases' => []], $provider->capacityRecords(), 'Ohne Fälle muss der Vertrag eine leere Liste liefern.');

$actor = new DpaActor('br-demo', DpaParty::BR);
$at = new DateTimeImmutable('2026-12-20T09:00:00Z');
$mk = static fn (string $emp, bool $dMarked, ?array $security) => new CaseFile($emp, $at, $actor, [], ['assistenten-demo'], 'eb-demo', true, $dMarked, $security);

$hoursCase = $repository->create($mk('emp-hours', true, ['type' => 'hours', 'hours_hundredths' => 12345, 'gross_cents' => null, 'capacity_hundredths' => 12345]), $actor, $at);
$grossCase = $repository->create($mk('emp-gross', true, ['type' => 'gross', 'hours_hundredths' => null, 'gross_cents' => 450000, 'capacity_hundredths' => 8000]), $actor, $at);
$unmarked = $repository->create($mk('emp-unmarked', false, ['type' => 'hours', 'hours_hundredths' => 100, 'gross_cents' => null, 'capacity_hundredths' => 100]), $actor, $at);
$noSecurity = $repository->create($mk('emp-nosec', true, null), $actor, $at);

$result = $provider->capacityRecords();
capacityAssertSame('dpa-case-capacity', $result['contract'], 'Der Vertrag muss seine Kennung führen.');
capacityAssertSame('1.0', $result['version'], 'Der Vertrag muss die Version führen.');
capacityAssertSame(2, count($result['cases']), 'Nur D-markierte Fälle mit Absicherung dürfen geliefert werden.');
$byId = [];
foreach ($result['cases'] as $record)
{
    $byId[$record['case_id']] = $record;
}
capacityAssertSame(
    ['case_id' => $hoursCase->id, 'employee_uid' => 'emp-hours', 'employee_group' => 'assistenten-demo', 'status' => 'active', 'd_marked' => true, 'security' => ['type' => 'hours', 'hours_hundredths' => 12345, 'gross_cents' => null, 'capacity_hundredths' => 12345, 'vacation_day_hundredths' => null], 'capacity_hundredths' => 12345, 'vacation_day_hundredths' => null],
    $byId[$hoursCase->id] ?? null,
    'Der Stunden-Fall muss den vollständigen Kapazitätsdatensatz liefern (Urlaubstagswert default null).',
);
capacityAssertSame(8000, $byId[$grossCase->id]['capacity_hundredths'] ?? null, 'Der Bruttolohn-Fall muss die explizite Kapazitätshöhe liefern.');

// Additiv: optionaler Urlaubstagswert pro Fall wird im Vertrag mitgeführt.
$vdayCase = $repository->create($mk('emp-vday', true, ['type' => 'hours', 'hours_hundredths' => 9000, 'gross_cents' => null, 'capacity_hundredths' => 9000, 'vacation_day_hundredths' => 300]), $actor, $at);
$vdayRecords = $provider->capacityRecords();
$vdayById = [];
foreach ($vdayRecords['cases'] as $record) { $vdayById[$record['case_id']] = $record; }
capacityAssertSame(300, $vdayById[$vdayCase->id]['vacation_day_hundredths'] ?? null, 'Der explizite Urlaubstagswert muss geliefert werden.');
capacityAssertSame(300, $vdayById[$vdayCase->id]['security']['vacation_day_hundredths'] ?? null, 'Der Urlaubstagswert muss auch im Sicherheitsdatensatz liegen.');
capacityAssertSame(true, array_key_exists('vacation_day_hundredths', $vdayById[$hoursCase->id]) && $vdayById[$hoursCase->id]['vacation_day_hundredths'] === null, 'Ohne expliziten Wert muss vacation_day_hundredths null sein.');
capacityAssertSame(450000, $byId[$grossCase->id]['security']['gross_cents'] ?? null, 'Der Bruttolohn muss im Sicherheitsdatensatz enthalten sein.');
capacityAssertSame(false, isset($byId[$unmarked->id]), 'Nicht markierte Fälle dürfen nicht geliefert werden.');
capacityAssertSame(false, isset($byId[$noSecurity->id]), 'Fälle ohne Absicherung dürfen nicht geliefert werden.');
capacityAssertSame(5, (int)($db->rows('SELECT COUNT(*) AS c FROM flz_dpa_audit')[0]['c'] ?? 0), 'Der Vertragsleser darf kein Audit erzeugen (nur die fünf Fallanlagen).');

echo "DpaCapacityContractTest: OK\n";
