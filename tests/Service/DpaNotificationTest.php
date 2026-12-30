<?php

declare(strict_types=1);

namespace Psr\Log {
    if (!interface_exists(LoggerInterface::class))
    {
        interface LoggerInterface
        {
            public function info(string $message, array $context = []): void;
            public function error(string $message, array $context = []): void;
        }
    }
}

namespace {
    require_once dirname(__DIR__) . '/bootstrap.php';

    use OCA\FlzDpa\Db\CaseRepository;
    use OCA\FlzDpa\Service\DpaCaseService;
    use OCA\FlzDpa\Service\DpaCaseStoreService;
    use OCA\FlzDpa\Service\DpaNotificationService;
    use OCA\FlzDpa\Tests\Support\DpaTestContext;
    use OCA\FlzDpa\Tests\Support\SqliteTestConnection;
    use OCP\Notification\IManager;
    use OCP\Notification\INotification;
    use Psr\Log\LoggerInterface;

    /*
     * Invariante: Neuer DPA-Fall und DPA-Verlängerung lösen je eine
     * Best-effort-Benachrichtigung an die zuständige Einsatzbegleitung (EB) aus
     * (Aufforderung zur Stellungnahme). Ein Fehler der Notification-API darf
     * die fachliche Mutation nicht blockieren und wird nur geloggt.
     */
    if (!extension_loaded('FFI'))
    {
        fwrite(STDERR, "DpaNotificationTest: nicht vollständig verifiziert (PHP-FFI fehlt).\n");
        exit(2);
    }

    final class NotifFakeLogger implements LoggerInterface
    {
        /** @var list<string> */
        public array $warnings = [];
        public function info(string $message, array $context = []): void {}
        public function error(string $message, array $context = []): void {}
        public function warning(string $message, array $context = []): void { $this->warnings[] = $message; }
    }

    final class NotifFakeNotification implements INotification
    {
        public string $app = '';
        public string $user = '';
        public string $objectType = '';
        public string $objectId = '';
        public string $subject = '';
        public array $subjectParams = [];
        public function setApp(string $app): self { $this->app = $app; return $this; }
        public function getApp(): string { return $this->app; }
        public function setUser(string $user): self { $this->user = $user; return $this; }
        public function getUser(): string { return $this->user; }
        public function setDateTime(DateTimeImmutable $dateTime): self { return $this; }
        public function setObject(string $type, string $id): self { $this->objectType = $type; $this->objectId = $id; return $this; }
        public function getObjectType(): string { return $this->objectType; }
        public function getObjectId(): string { return $this->objectId; }
        public function setSubject(string $subject, array $parameters = []): self { $this->subject = $subject; $this->subjectParams = $parameters; return $this; }
        public function getSubject(): string { return $this->subject; }
        public function setMessage(string $message, array $parameters = []): self { return $this; }
        public function getMessage(): string { return ''; }
    }

    final class NotifFakeManager implements IManager
    {
        /** @var list<NotifFakeNotification> */
        public array $sent = [];
        public bool $failOnNotify = false;
        public function createNotification(): INotification { return new NotifFakeNotification(); }
        public function notify(INotification $notification): void
        {
            if ($this->failOnNotify)
            {
                throw new \RuntimeException('Notification-API simulierter Ausfall');
            }
            $this->sent[] = $notification;
        }
        public function markProcessed(INotification $notification): void {}
        public function isNotifying(): bool { return true; }
    }

    final class NotifFakeUser implements \OCP\IUser
    {
        public function __construct(private string $uid) {}
        public function getUID() { return $this->uid; }
        public function getDisplayName() { return $this->uid; }
        public function isEnabled() { return true; }
    }

    final class NotifFakeUserManager implements \OCP\IUserManager
    {
        /** @var array<string, \OCP\IUser> */
        public array $users = [];
        public function get(string $userId): ?\OCP\IUser { return $this->users[$userId] ?? null; }
        public function userExists(string $userId): bool { return isset($this->users[$userId]); }
        public function search(string $pattern, ?int $limit = null, ?int $offset = null): array { return []; }
    }

    function notifAssertSame(mixed $expected, mixed $actual, string $message): void
    {
        if ($expected !== $actual)
        {
            throw new \RuntimeException($message . ' Erwartet: ' . var_export($expected, true) . '; erhalten: ' . var_export($actual, true));
        }
    }

    function notifMakeDb(): SqliteTestConnection
    {
        $filename = tempnam(sys_get_temp_dir(), 'flz_dpa_notif_') . '.sqlite';
        $db = new SqliteTestConnection($filename);
        $db->execute('CREATE TABLE flz_dpa_cases (id INTEGER PRIMARY KEY AUTOINCREMENT, employee_uid TEXT NOT NULL, revision INTEGER NOT NULL, state TEXT NOT NULL, closed_at INTEGER NULL, payload TEXT NOT NULL)');
        $db->execute('CREATE TABLE flz_dpa_audit (id INTEGER PRIMARY KEY AUTOINCREMENT, case_id INTEGER NOT NULL, actor_uid TEXT NOT NULL, actor_party TEXT NOT NULL, action TEXT NOT NULL, occurred_at INTEGER NOT NULL, from_revision INTEGER NOT NULL, to_revision INTEGER NOT NULL, from_state TEXT NULL, to_state TEXT NOT NULL, closure_reason TEXT NULL)');
        $db->execute('CREATE TABLE flz_dpa_case_log (id INTEGER PRIMARY KEY AUTOINCREMENT, case_id INTEGER NOT NULL, kind TEXT NOT NULL, occurred_at TEXT NULL, result TEXT NULL, note TEXT NULL, actor_uid TEXT NOT NULL, created_at INTEGER NOT NULL)');
        return $db;
    }

    function notifMakeStore(DpaTestContext $context, SqliteTestConnection $db, IManager $manager, LoggerInterface $logger): DpaCaseStoreService
    {
        $users = new NotifFakeUserManager();
        $users->users['employee-demo'] = new NotifFakeUser('employee-demo');
        $users->users['eb-demo'] = new NotifFakeUser('eb-demo');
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
            new DpaNotificationService($manager, $logger),
        );
    }

    $context = new DpaTestContext();
    $db = notifMakeDb();
    $manager = new NotifFakeManager();
    $logger = new NotifFakeLogger();
    $store = notifMakeStore($context, $db, $manager, $logger);

    // Eröffnung: EB wird benachrichtigt, Objekt verweist auf den neuen Fall.
    $case = $store->openCase('employee-demo', 'assistenten-demo', 'eb-demo', new DateTimeImmutable('2026-12-01T09:00:00+00:00'));
    notifAssertSame(1, count($manager->sent), 'Die Neueröffnung muss genau eine EB-Benachrichtigung auslösen.');
    notifAssertSame('eb-demo', $manager->sent[0]->user, 'Die Benachrichtigung muss an die zuständige EB gehen.');
    notifAssertSame('flz_dpa', $manager->sent[0]->app, 'Die Benachrichtigung muss von der App flz_dpa stammen.');
    notifAssertSame('case', $manager->sent[0]->objectType, 'Das Benachrichtigungsobjekt muss der Fall sein.');
    notifAssertSame((string)$case->id, $manager->sent[0]->objectId, 'Die Benachrichtigung muss die Fall-ID referenzieren.');
    notifAssertSame('Neuer DPA-Fall: Stellungnahme angefordert', $manager->sent[0]->subject, 'Der Betreff muss zur Stellungnahme auffordern.');

    // Verlängerung: zweite Benachrichtigung mit Verlängerungs-Betreff.
    $stored = $store->addExtension($case->id, 1, 'Bitte um weitere Absicherung ergänzen');
    notifAssertSame(2, count($manager->sent), 'Die Verlängerung muss eine weitere EB-Benachrichtigung auslösen.');
    notifAssertSame('DPA-Verlängerung: Stellungnahme angefordert', $manager->sent[1]->subject, 'Der Verlängerungs-Betreff muss auf die Stellungnahme hinweisen.');
    notifAssertSame((string)$case->id, $manager->sent[1]->objectId, 'Die Verlängerungs-Benachrichtigung muss denselben Fall referenzieren.');

    // Best-effort: Ausfall der Notification-API blockiert die Mutation nicht und wird geloggt.
    $manager->failOnNotify = true;
    $storedFail = $store->addExtension($case->id, $stored->revision, 'Trotz Notification-Ausfall gültig');
    notifAssertSame($stored->revision + 1, $storedFail->revision, 'Die Verlängerung muss trotz Notification-Ausfall persistiert werden.');
    notifAssertSame(2, count($manager->sent), 'Bei Ausfall darf keine weitere Benachrichtigung als gesendet gelten.');
    notifAssertSame(1, count($logger->warnings), 'Der Notification-Ausfall muss geloggt werden.');

    // Ohne Notification-Service (Legacy-Konstruktor) bleibt alles funktional.
    $users = new NotifFakeUserManager();
    $users->users['employee-demo'] = new NotifFakeUser('employee-demo');
    $users->users['eb-demo'] = new NotifFakeUser('eb-demo');
    $storeLegacy = new DpaCaseStoreService(
        new DpaCaseService($context->resolver(), $context->timezone(), $context->clock),
        new CaseRepository($db),
        $context->resolver(),
        $users,
        $context->groups,
        $context->clock,
        ['assistenten-demo'],
        'eb-members',
    );
    $legacyCase = $storeLegacy->openCase('employee-demo', 'assistenten-demo', 'eb-demo', new DateTimeImmutable('2026-12-01T09:00:00+00:00'));
    notifAssertSame(2, count($manager->sent), 'Ohne Notification-Service darf nichts gesendet werden.');
    notifAssertSame(1, $legacyCase->revision, 'Die Eröffnung muss auch ohne Notification-Service funktionieren.');

    echo "DpaNotificationTest passed\n";
}
