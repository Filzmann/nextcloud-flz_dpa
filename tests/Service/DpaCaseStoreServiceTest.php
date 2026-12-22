<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';

use OCA\FlzDpa\Db\CaseConflictException;
use OCA\FlzDpa\Db\CaseRepository;
use OCA\FlzDpa\Domain\CaseField;
use OCA\FlzDpa\Service\DpaCaseService;
use OCA\FlzDpa\Service\DpaCaseStoreService;
use OCA\FlzDpa\Tests\Support\DpaTestContext;
use OCA\FlzDpa\Tests\Support\SqliteTestConnection;
use OCP\IUser;
use OCP\IUserManager;

/*
 * Invariante: Der persistierte Anwendungsservice kombiniert Session-Akteur,
 * native Mitarbeiterauflösung, persistierte atomare Revisionsvergleiche (CAS)
 * und app-lokales Audit. Er beweist weder HTTP/CSRF noch echte Nextcloud-DI;
 * Persistenz und Nebenläufigkeit laufen auf echter SQLite-Transaktion (FFI).
 */
if (!extension_loaded('FFI'))
{
    fwrite(STDERR, "DpaCaseStoreServiceTest: nicht vollständig verifiziert (PHP-FFI fehlt).\n");
    exit(2);
}

final class StoreFakeUser implements IUser
{
    public function __construct(public string $uid, public bool $enabled = true) {}
    public function getUID() { return $this->uid; }
    public function getDisplayName() { return $this->uid; }
    public function isEnabled() { return $this->enabled; }
}

final class StoreFakeUserManager implements IUserManager
{
    /** @var array<string, StoreFakeUser> */
    public array $users = [];
    public function get(string $userId): ?IUser { return $this->users[$userId] ?? null; }
    public function userExists(string $userId): bool { return isset($this->users[$userId]); }
    public function search(string $pattern, ?int $limit = null, ?int $offset = null): array
    {
        $found = [];
        foreach ($this->users as $user)
        {
            if ($pattern === '' || str_contains(strtolower($user->getUID()), strtolower($pattern)))
            {
                $found[] = $user;
            }
        }
        return array_slice($found, $offset ?? 0, $limit);
    }
}

function storeAssertSame(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual)
    {
        throw new RuntimeException($message . ' Erwartet: ' . var_export($expected, true) . '; erhalten: ' . var_export($actual, true));
    }
}

function storeCountRows(SqliteTestConnection $db, string $table): int
{
    $rows = $db->rows("SELECT COUNT(*) AS c FROM {$table}");
    return (int)($rows[0]['c'] ?? 0);
}

// Lesezugriffe erzeugen bewusst READ-Audit; für Konflikt-Innersionen zählen nur Mutationseinträge.
function storeCountMutations(SqliteTestConnection $db): int
{
    $rows = $db->rows("SELECT COUNT(*) AS c FROM flz_dpa_audit WHERE action <> 'read'");
    return (int)($rows[0]['c'] ?? 0);
}

$context = new DpaTestContext();
$filename = tempnam(sys_get_temp_dir(), 'flz_dpa_store_') . '.sqlite';
$db = new SqliteTestConnection($filename);
$db->execute('CREATE TABLE flz_dpa_cases (id INTEGER PRIMARY KEY AUTOINCREMENT, employee_uid TEXT NOT NULL, revision INTEGER NOT NULL, state TEXT NOT NULL, closed_at INTEGER NULL, payload TEXT NOT NULL)');
$db->execute('CREATE TABLE flz_dpa_audit (id INTEGER PRIMARY KEY AUTOINCREMENT, case_id INTEGER NOT NULL, actor_uid TEXT NOT NULL, actor_party TEXT NOT NULL, action TEXT NOT NULL, occurred_at INTEGER NOT NULL, from_revision INTEGER NOT NULL, to_revision INTEGER NOT NULL, from_state TEXT NULL, to_state TEXT NOT NULL, closure_reason TEXT NULL)');
$db->execute('CREATE TABLE flz_dpa_case_log (id INTEGER PRIMARY KEY AUTOINCREMENT, case_id INTEGER NOT NULL, kind TEXT NOT NULL, occurred_at TEXT NULL, result TEXT NULL, note TEXT NULL, actor_uid TEXT NOT NULL, created_at INTEGER NOT NULL)');
$repository = new CaseRepository($db);

$users = new StoreFakeUserManager();
$users->users['employee-demo'] = new StoreFakeUser('employee-demo');
$users->users['disabled-demo'] = new StoreFakeUser('disabled-demo', false);
$users->users['eb-demo'] = new StoreFakeUser('eb-demo');
$users->users['eb-foreign'] = new StoreFakeUser('eb-foreign');
$users->users['eb-disabled'] = new StoreFakeUser('eb-disabled', false);

$service = new DpaCaseService($context->resolver(), $context->timezone(), $context->clock);
$store = new DpaCaseStoreService($service, $repository, $context->resolver(), $users, $context->groups, $context->clock, ['assistenten-demo'], 'eb-members');

// Allow: Fallanlage durch BR persistiert Fall + Audit; Mitarbeiter nativ aufgelöst.
$stored = $store->openCase('employee-demo', 'assistenten-demo', 'eb-demo', new DateTimeImmutable('2026-12-01T09:00:00+00:00'));
storeAssertSame(1, $stored->revision, 'Ein neuer Fall muss Revision 1 besitzen.');
storeAssertSame('active', $stored->status, 'Ein neuer Fall muss aktiv sein.');
storeAssertSame(1, storeCountRows($db, 'flz_dpa_cases'), 'Die Fallanlage muss genau einen Fall persistieren.');
storeAssertSame(1, storeCountRows($db, 'flz_dpa_audit'), 'Die Fallanlage muss genau einen Audit-Eintrag schreiben.');
$id = $stored->id;

// Deny: Unbekannte und deaktivierte Mitarbeiterkennungen dürfen keinen Fall anlegen.
foreach (['unknown-demo', 'disabled-demo', ''] as $invalidEmployee)
{
    try
    {
        $store->openCase($invalidEmployee, 'assistenten-demo', 'eb-demo', new DateTimeImmutable('2026-12-01T09:00:00+00:00'));
        throw new RuntimeException('Eine nicht nativ auflösbare Mitarbeiterkennung wurde akzeptiert: ' . $invalidEmployee);
    }
    catch (InvalidArgumentException)
    {
    }
}
storeAssertSame(1, storeCountRows($db, 'flz_dpa_cases'), 'Abgewiesene Fallanlagen dürfen nichts persistieren.');

// Deny: Akteur ohne DPA-Fallrolle darf weder anlegen noch laden.
$context->user->uid = 'outsider';
try
{
    $store->openCase('employee-demo', 'assistenten-demo', 'eb-demo');
    throw new RuntimeException('Ein Akteur ohne Fallrolle durfte einen Fall anlegen.');
}
catch (DomainException)
{
}
try
{
    $store->load($id);
    throw new RuntimeException('Ein Akteur ohne Fallrolle durfte einen Fall laden.');
}
catch (DomainException)
{
}
$context->user->uid = 'br-user';

// Allow: Mutation mit aktueller Revision persistiert und erhöht die Revision.
$store->recordBrHours($id, 1, '2026-12', 12345);
$reloaded = $store->load($id);
storeAssertSame(2, $reloaded->revision, 'Eine akzeptierte Mutation muss die Revision fortschreiben.');
storeAssertSame(12345, $reloaded->case->snapshot()['monthly_hours']['2026-12']['br_hundredths'] ?? null, 'Der BR-Stundenwert muss persistiert sein.');

// Deny: Veraltete Revision (Nebenläufigkeit) darf weder Fall noch Audit ändern.
$auditBefore = storeCountMutations($db);
try
{
    $store->recordBrHours($id, 1, '2026-12', 999);
    throw new RuntimeException('Eine veraltete Revision wurde akzeptiert.');
}
catch (CaseConflictException | DomainException)
{
}
$afterConflict = $store->load($id);
storeAssertSame(2, $afterConflict->revision, 'Ein CAS-Konflikt darf die Revision nicht verändern.');
storeAssertSame(12345, $afterConflict->case->snapshot()['monthly_hours']['2026-12']['br_hundredths'] ?? null, 'Ein CAS-Konflikt darf den Fallinhalt nicht verändern.');
storeAssertSame($auditBefore, storeCountMutations($db), 'Ein CAS-Konflikt darf keinen Mutationseintrag hinzufügen.');

// Allow: BR sieht interne Argumentation; GF sieht sie ohne Freigabe nicht.
$store->addContribution($id, $afterConflict->revision, CaseField::ARGUMENTATION, 'BR-intern synthetisch');
$brView = $store->view($id);
storeAssertSame('BR-intern synthetisch', $brView['argumentation'][0]['text'] ?? null, 'Der BR muss eigene interne Beiträge sehen.');
$context->user->uid = 'gf-user';
$gfView = $store->view($id);
storeAssertSame([], $gfView['argumentation'] ?? [], 'Die GF darf interne BR-Argumentation ohne Freigabe nicht sehen.');
$context->user->uid = 'br-user';

// Deny: BR-interne Argumentation darf auch durch eine Freigabe nicht an die GF gelangen.
$revBeforeRelease = $store->load($id)->revision;
try
{
    $store->releaseField($id, $revBeforeRelease, CaseField::ARGUMENTATION);
    throw new RuntimeException('BR-interne Argumentation durfte freigegeben werden.');
}
catch (DomainException)
{
}
storeAssertSame($revBeforeRelease, $store->load($id)->revision, 'Eine verweigerte Freigabe darf die Revision nicht verändern.');

// Allow: Freigabe eines zulässigen Feldes macht dieses der GF sichtbar; Argumentation bleibt verborgen.
$store->releaseField($id, $store->load($id)->revision, CaseField::STATUS);
$context->user->uid = 'gf-user';
$gfViewReleased = $store->view($id);
storeAssertSame('active', $gfViewReleased['status'] ?? null, 'Nach ausdrücklicher Freigabe muss die GF das freigegebene Feld sehen.');
storeAssertSame([], $gfViewReleased['argumentation'] ?? [], 'Die GF darf interne BR-Argumentation auch nach Freigabe anderer Felder nicht sehen.');
$context->user->uid = 'br-user';


// Deny: Assistenzgruppe außerhalb der Whitelist darf keinen Fall anlegen (400-Äquivalent: InvalidArgumentException).
try
{
    $store->openCase('employee-demo', 'nicht-whitelisted', 'eb-demo', new DateTimeImmutable('2026-12-01T09:00:00+00:00'));
    throw new RuntimeException('Eine nicht whitelistete Assistenzgruppe wurde akzeptiert.');
}
catch (InvalidArgumentException)
{
}
storeAssertSame(1, storeCountRows($db, 'flz_dpa_cases'), 'Abgewiesene Gruppe darf nichts persistieren.');

// Allow: whitelistete Gruppe wird im Fall persistiert (Snapshot-Roundtrip über rowFor).
$groupCase = $store->openCase('employee-demo', 'assistenten-demo', 'eb-demo', new DateTimeImmutable('2026-12-01T09:00:00+00:00'));
$payload = json_decode((string)$repository->rowFor($groupCase->id)['payload'], true, 512, JSON_THROW_ON_ERROR);
storeAssertSame('assistenten-demo', $payload['employee_group'] ?? null, 'Die Assistenzgruppe muss im Fall festgehalten werden.');
storeAssertSame('eb-demo', $payload['eb_uid'] ?? null, 'Die zuständige Einsatzbegleitung muss im Fall festgehalten werden.');
storeAssertSame(true, $payload['eb_statement_pending'] ?? null, 'Eine neue Fallanlage muss eine offene EB-Stellungnahme-Pflicht besitzen.');

// Deny: EB-Kennung ohne aktives Konto oder ohne Mitgliedschaft in role_group_eb darf keinen Fall anlegen.
foreach (['unknown-eb', 'eb-disabled', 'eb-foreign', ''] as $invalidEb)
{
    try
    {
        $store->openCase('employee-demo', 'assistenten-demo', $invalidEb, new DateTimeImmutable('2026-12-01T09:00:00+00:00'));
        throw new RuntimeException('Eine ungültige EB-Kennung wurde akzeptiert: ' . $invalidEb);
    }
    catch (InvalidArgumentException)
    {
    }
}
storeAssertSame(2, storeCountRows($db, 'flz_dpa_cases'), 'Abgewiesene EB-Kennungen dürfen nichts persistieren.');

// Allow: D-Merkmal und Absicherung werden persistiert und erzeugen Audit; GF darf beides nicht ändern.
$rev = $groupCase->revision;
$marked = $store->setDMarked($groupCase->id, $rev, true);
storeAssertSame(true, json_decode((string)$repository->rowFor($groupCase->id)['payload'], true)['d_marked'] ?? null, 'Das D-Merkmal muss im Snapshot persistiert werden.');
storeAssertSame($rev + 1, $marked->revision, 'D-Merkmal-Änderung muss die Revision erhöhen.');
$rev = $marked->revision;
$secured = $store->setSecurity($groupCase->id, $rev, ['type' => 'gross', 'hours_hundredths' => null, 'gross_cents' => 450000, 'capacity_hundredths' => 8000]);
$payload = json_decode((string)$repository->rowFor($groupCase->id)['payload'], true);
storeAssertSame(8000, $payload['security']['capacity_hundredths'] ?? null, 'Die Absicherung muss mit Kapazitätshöhe persistiert werden.');
storeAssertSame($rev + 1, $secured->revision, 'Absicherungs-Änderung muss die Revision erhöhen.');
$context->user->uid = 'gf-user';
try
{
    $store->setDMarked($groupCase->id, $secured->revision, false);
    throw new RuntimeException('Die GF durfte das D-Merkmal ändern.');
}
catch (DomainException)
{
}
try
{
    $store->setSecurity($groupCase->id, $secured->revision, ['type' => 'hours', 'hours_hundredths' => 1, 'gross_cents' => null, 'capacity_hundredths' => null]);
    throw new RuntimeException('Die GF durfte die Absicherung ändern.');
}
catch (DomainException)
{
}
$context->user->uid = 'br-user';
echo "DpaCaseStoreServiceTest: OK\n";
