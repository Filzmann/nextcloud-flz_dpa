<?php

declare(strict_types=1);

namespace OCP {
    interface IAppConfig
    {
        public function getValueString(string $appId, string $key, string $default = ''): string;
        public function setValueString(string $appId, string $key, string $value): void;
        public function getValueBool(string $appId, string $key, bool $default = false): bool;
        public function setValueBool(string $appId, string $key, bool $value): void;
        public function deleteKey(string $appId, string $key): void;
    }
    interface IUser
    {
        public function getUID();
        public function isEnabled();
        public function getBackendClassName();
        public function canChangePassword();
        public function canChangeDisplayName();
        public function setPassword(string $password);
        public function setDisplayName(string $displayName);
        public function delete();
    }
    interface IUserManager
    {
        public function get(string $uid);
        public function createUser(string $uid, string $password);
    }
    interface IGroup
    {
        public function getGID();
        public function canAddUser();
        public function canRemoveUser();
        public function addUser(IUser $user);
        public function removeUser(IUser $user);
        public function inGroup(IUser $user);
        public function getUsers();
        public function delete();
    }
    interface IGroupManager
    {
        public function get(string $gid);
        public function createGroup(string $gid);
        public function groupExists($gid);
        public function isInGroup($userId, $group);
        public function isAdmin(string $userId);
    }
}

namespace OCP\AppFramework {
    class App
    {
        public function __construct(string $appName, array $urlParams = []) {}
    }
}

namespace OCP\AppFramework\Bootstrap {
    interface IBootstrap {}
}

namespace OCA\FlzDpa\Tests\Support {
    use OCP\IAppConfig;
    use OCP\IGroup;
    use OCP\IGroupManager;
    use OCP\IUser;
    use OCP\IUserManager;

    final class FakeAppConfig implements IAppConfig
    {
        /** @var array<string,array<string,string>> */
        public array $values = [];
        public function getValueString(string $appId, string $key, string $default = ''): string
        {
            return $this->values[$appId][$key] ?? $default;
        }
        public function setValueString(string $appId, string $key, string $value): void
        {
            $this->values[$appId][$key] = $value;
        }
        public function getValueBool(string $appId, string $key, bool $default = false): bool
        {
            $raw = $this->values[$appId][$key] ?? null;
            if ($raw === null) return $default;
            return in_array($raw, ['1', 'true', 'yes'], true);
        }
        public function setValueBool(string $appId, string $key, bool $value): void
        {
            $this->values[$appId][$key] = $value ? '1' : '0';
        }
        public function deleteKey(string $appId, string $key): void
        {
            unset($this->values[$appId][$key]);
        }
    }

    final class FakeUser implements IUser
    {
        public bool $deleted = false;
        public function __construct(public string $uid) {}
        public function getUID() { return $this->uid; }
        public function isEnabled() { return true; }
        public function getBackendClassName() { return 'Database'; }
        public function canChangePassword() { return true; }
        public function canChangeDisplayName() { return true; }
        public function setPassword(string $password) { return true; }
        public function setDisplayName(string $displayName) { return true; }
        public function delete() { $this->deleted = true; return true; }
    }

    final class FakeGroup implements IGroup
    {
        /** @var array<string,FakeUser> */
        public array $users = [];
        public bool $deleted = false;
        public function __construct(public string $gid) {}
        public function getGID() { return $this->gid; }
        public function canAddUser() { return true; }
        public function canRemoveUser() { return true; }
        public function addUser(IUser $user) { $this->users[$user->getUID()] = $user; }
        public function removeUser(IUser $user) { unset($this->users[$user->getUID()]); }
        public function inGroup(IUser $user) { return isset($this->users[$user->getUID()]); }
        public function getUsers() { return array_values($this->users); }
        public function delete() { $this->deleted = true; return true; }
    }

    final class FakeUserManager implements IUserManager
    {
        /** @var array<string,FakeUser> */
        public array $users = [];
        public function get(string $uid) { $user = $this->users[$uid] ?? null; return $user?->deleted ? null : $user; }
        public function createUser(string $uid, string $password)
        {
            return $this->users[$uid] = new FakeUser($uid);
        }
    }

    final class FakeGroupManager implements IGroupManager
    {
        /** @var array<string,FakeGroup> */
        public array $groups = [];
        public function get(string $gid) { $group = $this->groups[$gid] ?? null; return $group?->deleted ? null : $group; }
        public function createGroup(string $gid) { return $this->groups[$gid] = new FakeGroup($gid); }
        public function groupExists($gid) { return isset($this->groups[$gid]); }
        public function isInGroup($userId, $group)
        {
            $g = $this->groups[$group] ?? null;
            $u = $this->users[$userId] ?? null;
            return $g !== null && $u !== null && $g->inGroup($u);
        }
        /** @var array<string,FakeUser> */
        public array $users = [];
        public function isAdmin(string $userId) { return false; }
    }
}

namespace {
    require_once dirname(__DIR__) . '/bootstrap.php';

    use OCA\FlzDpa\AppInfo\Application;
    use OCA\FlzDpa\Db\CaseRepository;
    use OCA\FlzDpa\Domain\CaseFile;
    use OCA\FlzDpa\Domain\DpaActor;
    use OCA\FlzDpa\Domain\DpaParty;
    use OCA\FlzDpa\Service\DpaDemoPackService;
    use OCA\FlzDpa\Tests\Support\FakeAppConfig;
    use OCA\FlzDpa\Tests\Support\FakeGroup;
    use OCA\FlzDpa\Tests\Support\FakeGroupManager;
    use OCA\FlzDpa\Tests\Support\FakeUser;
    use OCA\FlzDpa\Tests\Support\FakeUserManager;
    use OCA\FlzDpa\Tests\Support\SqliteTestConnection;
    use OCA\FlzDpa\Vendor\Filzmann\Shared\DemoContent\DemoContentPackInterface;
    use OCA\FlzDpa\Vendor\Filzmann\Shared\Service\DemoAccountProvisioningService;
    use OCP\AppFramework\Utility\ITimeFactory;

    /* Invariante (DC-01): Das Demo-Pack installiert und räumt ausschließlich
     * app-eigene synthetische DPA-Fälle und die über die Suite-Registry
     * provisionierten Demokonten; Fremddaten bleiben unberührt, alles ist
     * idempotent. Nachweis auf echter SQLite-Persistenz (FFI). */
    if (!extension_loaded('FFI'))
    {
        fwrite(STDERR, "DpaDemoPackContractTest: nicht vollständig verifiziert (PHP-FFI fehlt).\n");
        exit(2);
    }

    $filename = tempnam(sys_get_temp_dir(), 'flz-dpa-demo-');
    if ($filename === false)
    {
        throw new RuntimeException('Keine synthetische Testdatenbank anlegbar.');
    }
    try
    {
        $db = new SqliteTestConnection($filename);
        $db->execute('CREATE TABLE flz_dpa_cases (id INTEGER PRIMARY KEY AUTOINCREMENT, employee_uid TEXT NOT NULL, revision INTEGER NOT NULL, state TEXT NOT NULL, closed_at INTEGER NULL, payload TEXT NOT NULL)');
        $db->execute('CREATE TABLE flz_dpa_audit (id INTEGER PRIMARY KEY AUTOINCREMENT, case_id INTEGER NOT NULL, actor_uid TEXT NOT NULL, actor_party TEXT NOT NULL, action TEXT NOT NULL, occurred_at INTEGER NOT NULL, from_revision INTEGER NOT NULL, to_revision INTEGER NOT NULL, from_state TEXT NULL, to_state TEXT NOT NULL, closure_reason TEXT NULL)');
        $db->execute('CREATE TABLE flz_dpa_case_log (id INTEGER PRIMARY KEY AUTOINCREMENT, case_id INTEGER NOT NULL, kind TEXT NOT NULL, occurred_at TEXT NULL, result TEXT NULL, note TEXT NULL, actor_uid TEXT NOT NULL, created_at INTEGER NOT NULL)');
        $repository = new CaseRepository($db);

        $users = new FakeUserManager();
        $groups = new FakeGroupManager();
        $groups->users = &$users->users;
        $config = new FakeAppConfig();
        $accounts = new DemoAccountProvisioningService($users, $groups, $config);
        $clock = new class implements ITimeFactory
        {
            public function getTime(): int { return (new DateTimeImmutable('2026-12-19T12:00:00Z'))->getTimestamp(); }
        };
        $pack = new DpaDemoPackService($accounts, $repository, $config, $clock);

        if (!$pack instanceof DemoContentPackInterface) {
            throw new RuntimeException('Das Demo-Pack muss DemoContentPackInterface (flz_shared V1) implementieren.');
        }
        if ($pack->packId() !== 'flz_dpa-demo') {
            throw new RuntimeException('Unerwartete packId: ' . $pack->packId());
        }
        if ($pack->isActive()) {
            throw new RuntimeException('Demo-Pack darf initial nicht aktiv sein.');
        }

        // Fremddaten: ein realer Fall eines Nicht-Demo-Akteurs, ein Fremdkonto, eine Fremdgruppe.
        $foreignActor = new DpaActor('real-br', DpaParty::BR);
        $foreignCase = new CaseFile('real-employee', new DateTimeImmutable('2026-11-02T09:00:00Z'), $foreignActor, [], ['assistenten-demo'], 'eb-demo');
        $repository->create($foreignCase, $foreignActor, new DateTimeImmutable('2026-11-02T09:00:00Z'));
        $foreignUser = $users->createUser('real-user', 'secret');
        $foreignGroup = $groups->createGroup('real-group');
        $foreignGroup->addUser($foreignUser);

        $result = $pack->install();
        if (!$pack->isActive()) {
            throw new RuntimeException('install() muss den app-eigenen Status demo_content_active setzen.');
        }
        if (!in_array($config->getValueString(Application::APP_ID, 'demo_content_active', 'false'), ['1', 'true'], true)) {
            throw new RuntimeException('setActive(true) muss den AppConfig-Status der eigenen App setzen.');
        }

        // Demokonten über die gemeinsame Suite-Registry provisioniert.
        foreach (['flz-demo-dpa-br', 'flz-demo-dpa-gf', 'flz-demo-dpa-eb'] as $uid) {
            if ($users->get($uid) === null) {
                throw new RuntimeException("install() muss das Demokonto {$uid} anlegen.");
            }
        }
        if ($groups->get('BR-Mitglieder') !== null) {
            throw new RuntimeException('install() darf die Demo-Gruppe flz-demo-dpa nicht automatisch anlegen.');
        }
        if (!in_array('BR-Mitglieder', $result['accounts']['proposedGroups'] ?? [], true)) {
            throw new RuntimeException('Die Demo-Gruppe flz-demo-dpa muss als Neuanlage-Vorschlag gemeldet werden.');
        }
        $registry = json_decode($config->getValueString('flz-suite-demo', 'demo_account_registry', ''), true);
        if (!is_array($registry) || ($registry['flz-demo-dpa-br']['ownerAppId'] ?? null) !== 'flz_dpa-demo') {
            throw new RuntimeException('Die Demokonten müssen in der gemeinsamen Suite-Registry dem Pack zugeordnet sein.');
        }
        if (($result['accounts']['createdUsers'] ?? 0) !== 3) {
            throw new RuntimeException('install() muss das Provisioning-Ergebnis melden.');
        }

        // Synthetische Demo-DPA-Fälle des Demokontos, als synthetisch erkennbar.
        $demoIds = $repository->idsOwnedBy('flz-demo-dpa-br');
        if (count($demoIds) !== 2) {
            throw new RuntimeException('install() muss genau zwei synthetische Demo-Fälle anlegen.');
        }
        if (($result['cases'] ?? null) !== $demoIds) {
            throw new RuntimeException('install() muss die angelegten Fall-IDs melden.');
        }
        foreach ($demoIds as $id) {
            $stored = $repository->load($id, new DpaActor('flz-demo-dpa-br', DpaParty::BR), new DateTimeImmutable('2026-12-19T12:00:00Z'));
            $state = $stored->case->snapshot();
            if ($state['employee_uid'] !== 'flz-demo-dpa-employee') {
                throw new RuntimeException('Demo-Fälle müssen die synthetische Demo-Beschäftigtenkennung tragen.');
            }
            if (($state['eb_uid'] ?? null) !== 'flz-demo-dpa-eb') {
                throw new RuntimeException('Demo-Fälle müssen die synthetische Demo-EB-Kennung tragen.');
            }
            if (($state['eb_statement_pending'] ?? null) !== false) {
                throw new RuntimeException('Demo-Fälle müssen nach der Demo-EB-Stellungnahme keine offene Stellungnahme-Pflicht mehr besitzen.');
            }
            $texts = array_column($state['contributions'], 'text');
            if ($texts === [] || !str_starts_with((string)$texts[0], 'Demo:')) {
                throw new RuntimeException('Demo-Fälle müssen als synthetisch erkennbare Beiträge tragen.');
            }
        }
        if (count($repository->idsOwnedBy('real-br')) !== 1) {
            throw new RuntimeException('install() darf keine Fremdfälle anlegen oder verändern.');
        }

        // Idempotenz: erneutes install() erzeugt keine doppelten Fälle oder Konten.
        $again = $pack->install();
        if (count($repository->idsOwnedBy('flz-demo-dpa-br')) !== 2) {
            throw new RuntimeException('install() muss idempotent sein (keine doppelten Demo-Fälle).');
        }
        if (($again['accounts']['createdUsers'] ?? 1) !== 0 || ($again['accounts']['reusedUsers'] ?? 0) !== 3) {
            throw new RuntimeException('Erneutes install() muss die registrierten Demokonten wiederverwenden.');
        }

        // cleanup(): entfernt app-eigene Demo-Fälle und Demokonten, Fremddaten unberührt.
        $cleanup = $pack->cleanup();
        if ($pack->isActive()) {
            throw new RuntimeException('cleanup() muss den app-eigenen Status demo_content_active zurücksetzen.');
        }
        if (count($repository->idsOwnedBy('flz-demo-dpa-br')) !== 0) {
            throw new RuntimeException('cleanup() muss alle app-eigenen Demo-Fälle entfernen.');
        }
        if (($cleanup['deletedCases'] ?? null) !== 2) {
            throw new RuntimeException('cleanup() muss die Anzahl entfernter Demo-Fälle melden.');
        }
        if (($cleanup['deletedUsers'] ?? null) !== 3 || ($cleanup['deletedGroups'] ?? null) !== 0) {
            throw new RuntimeException('cleanup() muss die Demokonten entfernen; die nie angelegte Demo-Gruppe wird nicht gelöscht.');
        }
        if ($users->get('flz-demo-dpa-br') !== null || $users->get('flz-demo-dpa-gf') !== null || $users->get('flz-demo-dpa-eb') !== null || $groups->get('BR-Mitglieder') !== null) {
            throw new RuntimeException('cleanup() muss die Demokonten tatsächlich löschen; die Demo-Gruppe bleibt abwesend.');
        }
        // Audit der Demo-Fälle ist mit entfernt, Fremd-Audit bleibt.
        if (count($db->rows('SELECT * FROM flz_dpa_audit WHERE actor_uid = :actor', [':actor' => 'flz-demo-dpa-br'])) !== 0) {
            throw new RuntimeException('cleanup() muss die Audit-Einträge der Demo-Fälle entfernen.');
        }
        if (count($repository->idsOwnedBy('real-br')) !== 1) {
            throw new RuntimeException('cleanup() darf Fremdfälle nicht entfernen.');
        }
        if (count($db->rows('SELECT * FROM flz_dpa_audit WHERE actor_uid = :actor', [':actor' => 'real-br'])) < 1) {
            throw new RuntimeException('cleanup() darf Fremd-Audit nicht entfernen.');
        }
        if ($users->get('real-user') === null || $groups->get('real-group') === null) {
            throw new RuntimeException('cleanup() darf nicht registrierte Fremdkonten/-gruppen nicht löschen.');
        }

        // Idempotenz: erneutes cleanup() ändert nichts mehr.
        $repeat = $pack->cleanup();
        if (($repeat['deletedCases'] ?? 1) !== 0 || ($repeat['deletedUsers'] ?? 1) !== 0) {
            throw new RuntimeException('cleanup() muss idempotent sein.');
        }
        if (count($repository->idsOwnedBy('real-br')) !== 1 || $users->get('real-user') === null) {
            throw new RuntimeException('Erneutes cleanup() darf Fremddaten nicht entfernen.');
        }

        // setActive bildet 1:1 auf den app-eigenen AppConfig-Status ab.
        $pack->setActive(true);
        if (!$pack->isActive()) throw new RuntimeException('setActive(true) muss isActive() true liefern.');
        $pack->setActive(false);
        if ($pack->isActive()) throw new RuntimeException('setActive(false) muss isActive() false liefern.');

        echo "DpaDemoPackContractTest: OK\n";
    }
    finally
    {
        @unlink($filename);
    }
}
