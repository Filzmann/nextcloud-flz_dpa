<?php

declare(strict_types=1);

namespace {
    require_once dirname(__DIR__) . '/bootstrap.php';
}

namespace OCP {
    interface IRequest {}
    interface IL10N
    {
        public function t(string $text, array $parameters = []): string;
    }
}

namespace OCP\AppFramework {
    class App
    {
        public function __construct(string $appName, array $urlParams = []) {}
    }
    class Controller
    {
        public function __construct(protected string $appName, protected \OCP\IRequest $request) {}
    }
    class Http
    {
        public const STATUS_OK = 200;
        public const STATUS_CREATED = 201;
        public const STATUS_BAD_REQUEST = 400;
        public const STATUS_FORBIDDEN = 403;
        public const STATUS_NOT_FOUND = 404;
        public const STATUS_CONFLICT = 409;
        public const STATUS_INTERNAL_SERVER_ERROR = 500;
    }
}

namespace OCP\AppFramework\Http {
    class JSONResponse
    {
        public function __construct(private array $data = [], private int $status = 200) {}
        public function getStatus(): int { return $this->status; }
        public function getData(): array { return $this->data; }
    }
}

namespace OCP\AppFramework\Http\Attribute {
    #[\Attribute(\Attribute::TARGET_METHOD)]
    class NoAdminRequired {}
    #[\Attribute(\Attribute::TARGET_METHOD)]
    class NoCSRFRequired {}
}

namespace OCP\AppFramework\Bootstrap {
    interface IBootstrap {}
}

namespace Psr\Log {
    interface LoggerInterface
    {
        public function error(string $message, array $context = []): void;
    }
}

namespace OCA\FlzDpa\Tests {
    use OCA\FlzDpa\Controller\CaseApiController;
    use OCA\FlzDpa\Db\CaseLogRepository;
use OCA\FlzDpa\Db\CaseRepository;
use OCA\FlzDpa\Service\DpaCaseLogService;
    use OCA\FlzDpa\Service\DpaCaseService;
    use OCA\FlzDpa\Service\DpaCaseStoreService;
    use OCA\FlzDpa\Tests\Support\DpaTestContext;
    use OCA\FlzDpa\Tests\Support\SqliteTestConnection;
    use OCP\AppFramework\Http;
    use OCP\IRequest;
    use OCP\IUser;
    use OCP\IUserManager;

    /*
     * Invariante: Die HTTP-Endpunkte bilden den persistenten Anwendungsservice dünn
     * ab — serverseitige Rollenprüfung über die native Session (kein Akteur aus
     * Browserdaten), CSRF-Schutz auf jeder Schreibroute (kein NoCSRFRequired),
     * typisierte Validierung und stabile HTTP-Fehlercodes. Der Test führt den echten
     * Controller mit echter Service-Kette und SQLite-Persistenz aus; er beweist
     * weder das Nextcloud-CSRF-Middleware noch echte DI.
     */
    if (!extension_loaded('FFI'))
    {
        fwrite(STDERR, "CaseApiControllerTest: nicht vollständig verifiziert (PHP-FFI fehlt).\n");
        exit(2);
    }

    final class ApiFakeUser implements IUser
    {
        public function __construct(public string $uid, public bool $enabled = true, public string $displayName = '') {}
        public function getUID() { return $this->uid; }
        public function getDisplayName() { return $this->displayName !== '' ? $this->displayName : $this->uid; }
        public function isEnabled() { return $this->enabled; }
    }

    final class ApiFakeUserManager implements IUserManager
    {
        /** @var array<string, ApiFakeUser> */
        public array $users = [];
        public function get(string $userId): ?IUser { return $this->users[$userId] ?? null; }
        public function userExists(string $userId): bool { return isset($this->users[$userId]); }
        public function search(string $pattern, ?int $limit = null, ?int $offset = null): array
        {
            $found = [];
            foreach ($this->users as $user)
            {
                if ($pattern === '' || str_contains(strtolower($user->getUID() . ' ' . $user->getDisplayName()), strtolower($pattern)))
                {
                    $found[] = $user;
                }
            }
            return array_slice($found, $offset ?? 0, $limit);
        }
    }

    final class ApiFakeRequest implements IRequest {}

    final class ApiFakeLogger implements \Psr\Log\LoggerInterface
    {
        public function error(string $message, array $context = []): void {}
    }

    function apiAssertSame(mixed $expected, mixed $actual, string $message): void
    {
        if ($expected !== $actual)
        {
            throw new \RuntimeException($message . ' Erwartet: ' . var_export($expected, true) . '; erhalten: ' . var_export($actual, true));
        }
    }

    function apiCountRows(SqliteTestConnection $db, string $table): int
    {
        $rows = $db->rows("SELECT COUNT(*) AS c FROM {$table}");
        return (int)($rows[0]['c'] ?? 0);
    }

    function apiCountMutations(SqliteTestConnection $db): int
    {
        $rows = $db->rows("SELECT COUNT(*) AS c FROM flz_dpa_audit WHERE action <> 'read'");
        return (int)($rows[0]['c'] ?? 0);
    }

    // Vertrag: Schreibrouten tragen NoAdminRequired (jeder eingeloggte Nutzer darf
    // anfragen) und jamás NoCSRFRequired; die Lese-Route show ist read-only und
    // trägt das begründete NoCSRFRequired wie die Einstiegsseite.
    $reflection = new \ReflectionClass(CaseApiController::class);
    // Lese-Routen: list/show sind read-only (NoCSRFRequired begründet), tragen aber NoAdminRequired.
    foreach (['list', 'show', 'log', 'userSearch'] as $method)
    {
        if ($reflection->getMethod($method)->getAttributes(\OCP\AppFramework\Http\Attribute\NoCSRFRequired::class) === [])
        {
            throw new \RuntimeException("Lese-Route {$method} muss das begründete NoCSRFRequired tragen.");
        }
        if ($reflection->getMethod($method)->getAttributes(\OCP\AppFramework\Http\Attribute\NoAdminRequired::class) === [])
        {
            throw new \RuntimeException("Lese-Route {$method} benötigt NoAdminRequired.");
        }
    }
    foreach (['create', 'brHours', 'gfHours', 'addContribution', 'reviseContribution', 'setDocumentation', 'setDMark', 'setSecurity', 'release', 'revoke', 'confirmClosure', 'confirmReopening', 'withdrawConfirmation', 'setStatus', 'pause', 'resume', 'addLog', 'addExtension'] as $method)
    {
        $attrs = $reflection->getMethod($method)->getAttributes(\OCP\AppFramework\Http\Attribute\NoCSRFRequired::class);
        if ($attrs !== [])
        {
            throw new \RuntimeException("Schreibroute {$method} darf nicht NoCSRFRequired tragen.");
        }
        $adminAttrs = $reflection->getMethod($method)->getAttributes(\OCP\AppFramework\Http\Attribute\NoAdminRequired::class);
        if ($adminAttrs === [])
        {
            throw new \RuntimeException("Route {$method} benötigt NoAdminRequired; die Fachprüfung läuft serverseitig im Service.");
        }
    }

    $context = new DpaTestContext();
    $filename = tempnam(sys_get_temp_dir(), 'flz_dpa_api_') . '.sqlite';
    $db = new SqliteTestConnection($filename);
    $db->execute('CREATE TABLE flz_dpa_cases (id INTEGER PRIMARY KEY AUTOINCREMENT, employee_uid TEXT NOT NULL, revision INTEGER NOT NULL, state TEXT NOT NULL, closed_at INTEGER NULL, payload TEXT NOT NULL)');
    $db->execute('CREATE TABLE flz_dpa_audit (id INTEGER PRIMARY KEY AUTOINCREMENT, case_id INTEGER NOT NULL, actor_uid TEXT NOT NULL, actor_party TEXT NOT NULL, action TEXT NOT NULL, occurred_at INTEGER NOT NULL, from_revision INTEGER NOT NULL, to_revision INTEGER NOT NULL, from_state TEXT NULL, to_state TEXT NOT NULL, closure_reason TEXT NULL)');
    $db->execute('CREATE TABLE flz_dpa_case_log (id INTEGER PRIMARY KEY AUTOINCREMENT, case_id INTEGER NOT NULL, kind TEXT NOT NULL, occurred_at TEXT NULL, result TEXT NULL, note TEXT NULL, actor_uid TEXT NOT NULL, created_at INTEGER NOT NULL)');

    $users = new ApiFakeUserManager();
    $users->users['employee-demo'] = new ApiFakeUser('employee-demo', true, 'Emma Demo');
    $users->users['disabled-demo'] = new ApiFakeUser('disabled-demo', false);
    $users->users['eb-demo'] = new ApiFakeUser('eb-demo');
    $users->users['eb-foreign'] = new ApiFakeUser('eb-foreign');

    $resolver = $context->resolver();
    $store = new DpaCaseStoreService(
        new DpaCaseService($resolver, $context->timezone(), $context->clock),
        new CaseRepository($db),
        $resolver,
        $users,
        $context->groups,
        $context->clock,
        ['assistenten-demo', 'assistenten-zwei'],
        'eb-members',
    );
    $logService = new DpaCaseLogService(new CaseRepository($db), new CaseLogRepository($db), $resolver, $context->clock);
    $controller = new CaseApiController(new ApiFakeRequest(), $store, $logService, new ApiFakeLogger());

    // Allow: BR legt einen Fall an; HTTP 201 mit Kennung/Revision, Fall + Audit persistiert.
    $response = $controller->create('employee-demo', 'assistenten-demo', 'eb-demo', '2026-12-01T09:00:00+00:00');
    apiAssertSame(Http::STATUS_CREATED, $response->getStatus(), 'Fallanlage muss 201 liefern.');
    apiAssertSame(1, $response->getData()['id'] ?? null, 'Fallanlage muss die Kennung liefern.');
    apiAssertSame(1, $response->getData()['revision'] ?? null, 'Fallanlage muss Revision 1 liefern.');
    apiAssertSame(1, apiCountRows($db, 'flz_dpa_cases'), 'Fallanlage muss genau einen Fall persistieren.');
    apiAssertSame(1, apiCountMutations($db), 'Fallanlage muss genau einen Audit-Eintrag schreiben.');
    $id = (int)$response->getData()['id'];

    // Deny: typisierte Validierung — fehlende/ungültige Parameter liefern 400 ohne Persistenz.
    foreach ([null, '', 42] as $invalidEmployee)
    {
        $bad = $controller->create($invalidEmployee, 'assistenten-demo', 'eb-demo');
        apiAssertSame(Http::STATUS_BAD_REQUEST, $bad->getStatus(), 'Ungültige Mitarbeiterkennung muss 400 liefern.');
    }
    $badEmployee = $controller->create('unknown-demo', 'assistenten-demo', 'eb-demo');
    apiAssertSame(Http::STATUS_BAD_REQUEST, $badEmployee->getStatus(), 'Nicht auflösbare Mitarbeiterkennung muss 400 liefern.');
    $disabled = $controller->create('disabled-demo', 'assistenten-demo', 'eb-demo');
    apiAssertSame(Http::STATUS_BAD_REQUEST, $disabled->getStatus(), 'Deaktiviertes Konto muss 400 liefern.');
    apiAssertSame(1, apiCountRows($db, 'flz_dpa_cases'), 'Abgewiesene Fallanlagen dürfen nichts persistieren.');


    // Deny: Akteur ohne DPA-Fallrolle erhält 403 und ändert nichts.
    $context->user->uid = 'outsider';
    $forbidden = $controller->create('employee-demo', 'assistenten-demo', 'eb-demo');
    apiAssertSame(Http::STATUS_FORBIDDEN, $forbidden->getStatus(), 'Anlage ohne Fallrolle muss 403 liefern.');
    $forbiddenShow = $controller->show($id);
    apiAssertSame(Http::STATUS_FORBIDDEN, $forbiddenShow->getStatus(), 'Lesen ohne Fallrolle muss 403 liefern.');
    apiAssertSame(1, apiCountRows($db, 'flz_dpa_cases'), 'Verweigerte Anfragen dürfen nichts persistieren.');
    $context->user->uid = 'br-user';

    // Allow: BR liest die rollen-scoped Projektion; unbekannter Fall liefert 404.
    $show = $controller->show($id);
    apiAssertSame(Http::STATUS_OK, $show->getStatus(), 'Lesen als BR muss 200 liefern.');
    apiAssertSame('active', $show->getData()['status'] ?? null, 'Die Projektion muss den Fallstatus enthalten.');
    apiAssertSame(Http::STATUS_NOT_FOUND, $controller->show(999)->getStatus(), 'Unbekannter Fall muss 404 liefern.');

    // Allow: BR darf die Personensuche des Aufnahmeformulars nutzen; deaktivierte Konten fehlen.
    $found = $controller->userSearch('demo', '0');
    apiAssertSame(Http::STATUS_OK, $found->getStatus(), 'Personensuche als BR muss 200 liefern.');
    $foundUids = array_column($found->getData()['users'] ?? [], 'uid');
    sort($foundUids);
    apiAssertSame(['eb-demo', 'employee-demo'], $foundUids, 'Suche muss aktive Treffer nach uid liefern (deaktivierte ausgeschlossen).');
    $foundNames = array_column($found->getData()['users'] ?? [], 'displayName', 'uid');
    apiAssertSame('Emma Demo', $foundNames['employee-demo'] ?? null, 'Suche muss den Anzeigenamen liefern.');
    apiAssertSame(['eb-foreign'], array_column($controller->userSearch('foreign', '0')->getData()['users'] ?? [], 'uid'), 'Suche muss auch Treffer ohne „demo“ finden.');
    // Die Suche liefert die Gruppenmitgliedschaften mit (Vorauswahl der AS-Teams im Overlay).
    $foundGroups = array_column($found->getData()['users'] ?? [], 'groups', 'uid');
    apiAssertSame(['eb-members'], $foundGroups['eb-demo'] ?? null, 'Suche muss die Gruppen der Person liefern.');
    apiAssertSame([], $foundGroups['employee-demo'] ?? null, 'Person ohne Gruppenmitgliedschaft muss leere Gruppenliste liefern.');

    // Allow: onlyEb=1 filtert auf Mitglieder der EB-Gruppe.
    $ebOnly = $controller->userSearch('demo', '1');
    apiAssertSame(Http::STATUS_OK, $ebOnly->getStatus(), 'EB-gefilterte Suche muss 200 liefern.');
    apiAssertSame(['eb-demo'], array_column($ebOnly->getData()['users'] ?? [], 'uid'), 'onlyEb=1 darf nur EB-Mitglieder liefern.');

    // Deny: leere Suchanfrage liefert 400; Nicht-BR-Parteien und outsiders erhalten 403.
    apiAssertSame(Http::STATUS_BAD_REQUEST, $controller->userSearch('', '0')->getStatus(), 'Leere Suchanfrage muss 400 liefern.');
    $context->user->uid = 'gf-user';
    apiAssertSame(Http::STATUS_FORBIDDEN, $controller->userSearch('demo', '0')->getStatus(), 'Suche als GF muss 403 liefern.');
    $context->user->uid = 'outsider';
    apiAssertSame(Http::STATUS_FORBIDDEN, $controller->userSearch('demo', '0')->getStatus(), 'Suche ohne BR-Rolle muss 403 liefern.');
    $context->user->uid = 'br-user';

    // Allow: Mutation mit aktueller Revision liefert 200 und erhöht die Revision.
    $hours = $controller->brHours($id, 1, '2026-12', 12345);
    apiAssertSame(Http::STATUS_OK, $hours->getStatus(), 'BR-Stunden müssen mit 200 angenommen werden.');
    apiAssertSame(2, $hours->getData()['revision'] ?? null, 'Mutation muss die Revision fortschreiben.');

    // Deny: veraltete Revision liefert 409 ohne Änderung von Fall oder Audit.
    $mutationsBefore = apiCountMutations($db);
    $conflict = $controller->brHours($id, 1, '2026-12', 999);
    apiAssertSame(Http::STATUS_CONFLICT, $conflict->getStatus(), 'Veraltete Revision muss 409 liefern.');
    apiAssertSame(2, $controller->show($id)->getData()['revision'] ?? null, 'Konflikt darf die Revision nicht verändern.');
    apiAssertSame($mutationsBefore, apiCountMutations($db), 'Konflikt darf keinen Audit-Eintrag hinzufügen.');

    // Deny: typfalsche Mutationsparameter liefern 400.
    apiAssertSame(Http::STATUS_BAD_REQUEST, $controller->brHours($id, '2', '2026-12', 1)->getStatus(), 'Revision als String muss 400 liefern.');
    apiAssertSame(Http::STATUS_BAD_REQUEST, $controller->brHours($id, 2, '2026-12', 'viele')->getStatus(), 'Stunden als String müssen 400 liefern.');
    apiAssertSame(Http::STATUS_BAD_REQUEST, $controller->brHours($id, 2, 'dezember', 1)->getStatus(), 'Ungültiger Monat muss 400 liefern.');
    apiAssertSame(Http::STATUS_BAD_REQUEST, $controller->brHours($id, 2, '2026-12', 1, 'kein-datum')->getStatus(), 'Ungültiger Ermittlungszeitpunkt muss 400 liefern.');

    // Allow/Deny: GF darf eigene GF-Stunden erfassen, aber keine BR-Stunden.
    $context->user->uid = 'gf-user';
    apiAssertSame(Http::STATUS_OK, $controller->gfHours($id, 2, '2026-12', 11000)->getStatus(), 'GF-Stunden müssen angenommen werden.');
    apiAssertSame(Http::STATUS_FORBIDDEN, $controller->brHours($id, 3, '2026-12', 1)->getStatus(), 'GF darf keine BR-Stunden erfassen.');
    apiAssertSame(Http::STATUS_FORBIDDEN, $controller->create('employee-demo', 'assistenten-demo', 'eb-demo')->getStatus(), 'GF darf keinen Fall anlegen.');
    $context->user->uid = 'br-user';
    $revNow = $controller->show($id)->getData()['revision'];
    $withTs = $controller->brHours($id, $revNow, '2026-11', 5000, '2026-12-22T06:30');
    apiAssertSame(Http::STATUS_OK, $withTs->getStatus(), 'Ermittlungszeitpunkt (datetime-local) muss angenommen werden.');
    $months = $controller->show($id)->getData()['months'] ?? [];
    apiAssertSame('2026-12-22T06:30:00+00:00', $months['2026-11']['br_determined_at'] ?? null, 'Ermittlungszeitpunkt muss in der View landen.');

    // Allow: BR-Beitrag zur internen Argumentation; GF sieht ihn ohne Freigabe nicht.
    $context->user->uid = 'br-user';
    $rev = $controller->show($id)->getData()['revision'];
    apiAssertSame(Http::STATUS_OK, $controller->addContribution($id, $rev, 'argumentation', 'BR-intern synthetisch')->getStatus(), 'Beitrag muss angenommen werden.');
    $context->user->uid = 'gf-user';
    $gfView = $controller->show($id)->getData();
    apiAssertSame([], $gfView['argumentation'] ?? [], 'GF darf interne BR-Argumentation nicht sehen.');
    apiAssertSame(Http::STATUS_BAD_REQUEST, $controller->addContribution($id, $rev, 'unbekannt', 'x')->getStatus(), 'Unbekanntes Feld muss 400 liefern.');

    // Allow: Freigabe eines Feldes; GF sieht es danach.
    $context->user->uid = 'br-user';
    $rev = $controller->show($id)->getData()['revision'];
    apiAssertSame(Http::STATUS_OK, $controller->release($id, $rev, 'status')->getStatus(), 'Freigabe muss angenommen werden.');
    $context->user->uid = 'gf-user';
    apiAssertSame('active', $controller->show($id)->getData()['status'] ?? null, 'GF muss freigegebenen Status sehen.');

    // Allow: Pause und Fortsetzung durch den BR.
    $context->user->uid = 'br-user';
    $rev = $controller->show($id)->getData()['revision'];
    apiAssertSame(Http::STATUS_OK, $controller->pause($id, $rev)->getStatus(), 'Pause muss angenommen werden.');
    $rev = $controller->show($id)->getData()['revision'];
    apiAssertSame(Http::STATUS_OK, $controller->resume($id, $rev)->getStatus(), 'Fortsetzung muss angenommen werden.');

    // Allow: Fallliste für BR enthält den Fall mit Kennung, Revision, Status und betroffener Person.
    $list = $controller->list();
    apiAssertSame(Http::STATUS_OK, $list->getStatus(), 'Fallliste muss 200 liefern.');
    apiAssertSame(1, count($list->getData()['cases'] ?? []), 'BR muss genau einen Fall in der Liste sehen.');
    apiAssertSame($id, $list->getData()['cases'][0]['id'] ?? null, 'Fallliste muss die Kennung liefern.');
    apiAssertSame('employee-demo', $list->getData()['cases'][0]['employee'] ?? null, 'BR muss die betroffene Person in der Liste sehen.');
    apiAssertSame(1, $list->getData()['total'] ?? null, 'Liste muss die Gesamtzahl liefern (Nachladen).');

    // Deny: Nicht-BR-Parteien erhalten eine leere Liste; Akteure ohne Fallrolle 403.
    $context->user->uid = 'gf-user';
    apiAssertSame([], $controller->list()->getData()['cases'] ?? null, 'GF darf keine Fallliste sehen.');
    $context->user->uid = 'outsider';
    apiAssertSame(Http::STATUS_FORBIDDEN, $controller->list()->getStatus(), 'Liste ohne Fallrolle muss 403 liefern.');
    $context->user->uid = 'br-user';

    // Allow: BR bestätigt Abschluss; eigene offene Bestätigung kann zurückgenommen werden.
    $rev = $controller->show($id)->getData()['revision'];
    apiAssertSame(Http::STATUS_OK, $controller->confirmClosure($id, $rev, 'agreement')->getStatus(), 'Erste Abschlussbestätigung muss angenommen werden.');
    $rev = $controller->show($id)->getData()['revision'];
    apiAssertSame(Http::STATUS_OK, $controller->withdrawConfirmation($id, $rev)->getStatus(), 'Rücknahme der offenen Bestätigung muss angenommen werden.');
    apiAssertSame('active', $controller->show($id)->getData()['status'] ?? null, 'Rücknahme darf nicht abschließen.');
    // Deny: doppelte Rücknahme ohne offene Bestätigung ändert nichts (409-freie No-Op mit gleicher Revision).
    $rev = $controller->show($id)->getData()['revision'];
    apiAssertSame(Http::STATUS_OK, $controller->withdrawConfirmation($id, $rev)->getStatus(), 'Erneute Rücknahme ist No-Op mit 200.');
    apiAssertSame($rev, $controller->show($id)->getData()['revision'] ?? null, 'No-Op-Rücknahme darf die Revision nicht erhöhen.');

    // Deny: GF kann Status nicht setzen; BR nur mit konfiguriertem Zusatzstatus.
    $context->user->uid = 'gf-user';
    $rev = $controller->show($id)->getData()['revision'];
    apiAssertSame(Http::STATUS_FORBIDDEN, $controller->setStatus($id, $rev, 'langzeit')->getStatus(), 'GF darf keinen Status setzen.');
    $context->user->uid = 'br-user';
    $rev = $controller->show($id)->getData()['revision'];
    apiAssertSame(Http::STATUS_FORBIDDEN, $controller->setStatus($id, $rev, 'langzeit')->getStatus(), 'Nicht konfigurierter Zusatzstatus muss 403 liefern.');
    apiAssertSame(Http::STATUS_BAD_REQUEST, $controller->setStatus($id, $rev, 42)->getStatus(), 'Status als Nicht-String muss 400 liefern.');
    apiAssertSame($rev, $controller->show($id)->getData()['revision'] ?? null, 'Abgewiesene Statusänderung darf die Revision nicht erhöhen.');


    // Deny: fehlende Assistenzgruppe liefert 400 ohne Persistenz.
    $noGroup = $controller->create('employee-demo');
    apiAssertSame(Http::STATUS_BAD_REQUEST, $noGroup->getStatus(), 'Fehlende Assistenzgruppe muss 400 liefern.');
    // Deny: Assistenzgruppe außerhalb der Whitelist liefert 400 ohne Persistenz.
    $foreignGroup = $controller->create('employee-demo', 'nicht-whitelisted', 'eb-demo');
    apiAssertSame(Http::STATUS_BAD_REQUEST, $foreignGroup->getStatus(), 'Nicht whitelistete Assistenzgruppe muss 400 liefern.');
    // Deny: fehlende EB-Kennung liefert 400 ohne Persistenz.
    $noEb = $controller->create('employee-demo', 'assistenten-demo');
    apiAssertSame(Http::STATUS_BAD_REQUEST, $noEb->getStatus(), 'Fehlende EB-Kennung muss 400 liefern.');
    // Deny: EB ohne Mitgliedschaft in role_group_eb liefert 400 ohne Persistenz.
    $foreignEb = $controller->create('employee-demo', 'assistenten-demo', 'eb-foreign');
    apiAssertSame(Http::STATUS_BAD_REQUEST, $foreignEb->getStatus(), 'EB ohne Gruppenmitgliedschaft muss 400 liefern.');
    apiAssertSame(1, apiCountRows($db, 'flz_dpa_cases'), 'Abgewiesene EB-/Gruppenfälle dürfen nichts persistieren.');
    // Allow: whitelistete Gruppe landet im persistierten Fall und in der BR-Ansicht.
    $withGroup = $controller->create('employee-demo', 'assistenten-demo', 'eb-demo');
    apiAssertSame(Http::STATUS_CREATED, $withGroup->getStatus(), 'Fallanlage mit whitelisteter Gruppe muss 201 liefern.');
    $groupId = (int)$withGroup->getData()['id'];
    $groupView = $controller->show($groupId);
    apiAssertSame('assistenten-demo', $groupView->getData()['employee_group'] ?? null, 'Die Assistenzgruppe muss in der Fallansicht erscheinen.');
    apiAssertSame('eb-demo', $groupView->getData()['eb_uid'] ?? null, 'Die EB-Kennung muss in der BR-Fallansicht erscheinen.');
    apiAssertSame(true, $groupView->getData()['eb_statement_pending'] ?? null, 'Eine neue Fallanlage muss eine offene EB-Stellungnahme-Pflicht melden.');

    // Mehrere AS-Teams: employeeGroups-Liste wird persistiert und als employee_groups projiziert; employee_group bleibt legacy-kompatibel.
    $multi = $controller->create('employee-demo', null, 'eb-demo', null, null, null, null, null, null, ['assistenten-demo', 'assistenten-zwei']);
    apiAssertSame(Http::STATUS_CREATED, $multi->getStatus(), 'Fallanlage mit mehreren AS-Teams muss 201 liefern.');
    $multiView = $controller->show((int)$multi->getData()['id'])->getData();
    apiAssertSame(['assistenten-demo', 'assistenten-zwei'], $multiView['employee_groups'] ?? null, 'Alle AS-Teams müssen in der Fallansicht erscheinen.');
    apiAssertSame('assistenten-demo, assistenten-zwei', $multiView['employee_group'] ?? null, 'Legacy-Feld employee_group bleibt kommagetrennt befüllt.');
    apiAssertSame(['assistenten-demo'], $groupView->getData()['employee_groups'] ?? null, 'Legacy-String employeeGroup muss als Einzelliste projiziert werden.');
    $rowsBefore = apiCountRows($db, 'flz_dpa_cases');
    apiAssertSame(Http::STATUS_BAD_REQUEST, $controller->create('employee-demo', null, 'eb-demo', null, null, null, null, null, null, [])->getStatus(), 'Leere AS-Team-Liste muss 400 liefern.');
    apiAssertSame(Http::STATUS_BAD_REQUEST, $controller->create('employee-demo', null, 'eb-demo', null, null, null, null, null, null, ['assistenten-demo', 42])->getStatus(), 'Nicht-String in der AS-Team-Liste muss 400 liefern.');
    apiAssertSame(Http::STATUS_BAD_REQUEST, $controller->create('employee-demo', null, 'eb-demo', null, null, null, null, null, null, ['nicht-whitelisted'])->getStatus(), 'Nicht whitelistetes AS-Team muss 400 liefern.');
    apiAssertSame($rowsBefore, apiCountRows($db, 'flz_dpa_cases'), 'Abgewiesene AS-Team-Varianten dürfen nichts persistieren.');

    // Allow: Fallanlage mit D-Merkmal; Deny: D-Merkmal als Nicht-Boolean liefert 400.
    $dMarked = $controller->create('employee-demo', 'assistenten-demo', 'eb-demo', null, true);
    apiAssertSame(Http::STATUS_CREATED, $dMarked->getStatus(), 'Fallanlage mit D-Merkmal muss 201 liefern.');
    $dId = (int)$dMarked->getData()['id'];
    apiAssertSame(true, $controller->show($dId)->getData()['d_marked'] ?? null, 'Das D-Merkmal muss in der Fallansicht erscheinen.');
    $expectedDInstant = (new \DateTimeImmutable('@' . $context->clock->getTime()))->format(DATE_ATOM);
    apiAssertSame($expectedDInstant, $controller->show($dId)->getData()['d_marked_at'] ?? null, 'Die Eröffnung mit D-Merkmal muss den Erhalt-Zeitstempel dokumentieren.');
    apiAssertSame(Http::STATUS_BAD_REQUEST, $controller->create('employee-demo', 'assistenten-demo', 'eb-demo', null, 'ja')->getStatus(), 'D-Merkmal als String muss 400 liefern.');
    // Datumspicker (datetime-local) liefert YYYY-MM-DDTHH:MM ohne Zeitzone — muss als ISO-8601-Zeichenkette parsebar sein.
    $picker = $controller->create('employee-demo', 'assistenten-demo', 'eb-demo', '2026-12-01T09:00');
    apiAssertSame(Http::STATUS_CREATED, $picker->getStatus(), 'Beschwerdezeitpunkt im datetime-local-Format muss 201 liefern.');

    // Allow: BR setzt/entfernt das D-Merkmal und erfasst Absicherungen mit aktueller Revision.
    $rev = $controller->show($dId)->getData()['revision'];
    apiAssertSame(Http::STATUS_OK, $controller->setDMark($dId, $rev, false)->getStatus(), 'D-Merkmal entfernen muss 200 liefern.');
    $rev = $controller->show($dId)->getData()['revision'];
    apiAssertSame(Http::STATUS_OK, $controller->setDMark($dId, $rev, true)->getStatus(), 'D-Merkmal setzen muss 200 liefern.');
    apiAssertSame(true, $controller->show($dId)->getData()['d_marked'] ?? null, 'Das D-Merkmal muss gesetzt persistiert sein.');
    apiAssertSame($expectedDInstant, $controller->show($dId)->getData()['d_marked_at'] ?? null, 'Das Setzen des D-Merkmals muss den Erhalt-Zeitstempel dokumentieren.');
    $rev = $controller->show($dId)->getData()['revision'];
    $controller->setDMark($dId, $rev, false);
    apiAssertSame(null, $controller->show($dId)->getData()['d_marked_at'] ?? null, 'Beim Entfernen des D-Merkmals muss der Zeitstempel entfallen.');
    $rev = $controller->show($dId)->getData()['revision'];
    $rev = $controller->show($dId)->getData()['revision'];
    apiAssertSame(Http::STATUS_OK, $controller->setSecurity($dId, $rev, 'hours', 12345, null, null)->getStatus(), 'Stunden-Absicherung muss angenommen werden.');
    apiAssertSame(12345, $controller->show($dId)->getData()['security']['capacity_hundredths'] ?? null, 'Die Kapazität muss aus der Stundenangabe abgeleitet werden.');
    $rev = $controller->show($dId)->getData()['revision'];
    apiAssertSame(Http::STATUS_OK, $controller->setSecurity($dId, $rev, 'gross', null, 450000, 8000)->getStatus(), 'Bruttolohn-Absicherung mit Kapazitätshöhe muss angenommen werden.');
    apiAssertSame(8000, $controller->show($dId)->getData()['security']['capacity_hundredths'] ?? null, 'Die explizite Kapazitätshöhe muss festgehalten werden.');
    // Deny: Bruttolohn ohne Kapazitätshöhe, ungültiger Typ, typfalsche Werte liefern 400 ohne Persistenz.
    $rev = $controller->show($dId)->getData()['revision'];
    apiAssertSame(Http::STATUS_BAD_REQUEST, $controller->setSecurity($dId, $rev, 'gross', null, 450000, null)->getStatus(), 'Bruttolohn ohne Kapazitätshöhe muss 400 liefern.');
    apiAssertSame(Http::STATUS_BAD_REQUEST, $controller->setSecurity($dId, $rev, 'barter', null, null, null)->getStatus(), 'Unbekannter Absicherungstyp muss 400 liefern.');
    apiAssertSame(Http::STATUS_BAD_REQUEST, $controller->setSecurity($dId, $rev, 'hours', 'viele', null, null)->getStatus(), 'Stunden als String müssen 400 liefern.');
    apiAssertSame(Http::STATUS_BAD_REQUEST, $controller->setDMark($dId, $rev, 'ja')->getStatus(), 'D-Merkmal als String muss 400 liefern.');
    // Deny: GF darf weder D-Merkmal noch Absicherung ändern.
    $context->user->uid = 'gf-user';
    $rev = $controller->show($dId)->getData()['revision'];
    apiAssertSame(Http::STATUS_FORBIDDEN, $controller->setDMark($dId, $rev, false)->getStatus(), 'GF darf das D-Merkmal nicht ändern.');
    apiAssertSame(Http::STATUS_FORBIDDEN, $controller->setSecurity($dId, $rev, 'hours', 1, null, null)->getStatus(), 'GF darf die Absicherung nicht ändern.');
    $context->user->uid = 'br-user';

    // Allow: EB erfasst einen Dokumentationseintrag (201); BR liest die Liste (200).
    $context->user->uid = 'eb-user';
    $added = $controller->addLog($dId, 'offer', null, null, 'Schicht angeboten');
    apiAssertSame(Http::STATUS_CREATED, $added->getStatus(), 'EB muss Dokumentationseinträge erfassen dürfen (201).');
    apiAssertSame('offer', $added->getData()['entry']['kind'] ?? null, 'Der Eintrag muss die Eintragsart liefern.');
    $context->user->uid = 'br-user';
    $logList = $controller->log($dId);
    apiAssertSame(Http::STATUS_OK, $logList->getStatus(), 'BR muss die Dokumentation lesen dürfen (200).');
    apiAssertSame(1, count($logList->getData()['entries'] ?? []), 'Der Eintrag muss in der Liste erscheinen.');
    // Deny: BR darf nicht schreiben, GF weder schreiben noch lesen, ungültige Werte 400, unbekannter Fall 404.
    apiAssertSame(Http::STATUS_FORBIDDEN, $controller->addLog($dId, 'offer', null, null, null)->getStatus(), 'BR darf keine Dokumentationseinträge erfassen.');
    $context->user->uid = 'gf-user';
    apiAssertSame(Http::STATUS_FORBIDDEN, $controller->addLog($dId, 'offer', null, null, null)->getStatus(), 'GF darf keine Dokumentationseinträge erfassen.');
    apiAssertSame(Http::STATUS_FORBIDDEN, $controller->log($dId)->getStatus(), 'GF darf die Dokumentation nicht lesen.');
    $context->user->uid = 'eb-user';
    apiAssertSame(Http::STATUS_BAD_REQUEST, $controller->addLog($dId, 'unbekannt', null, null, null)->getStatus(), 'Unbekannte Eintragsart muss 400 liefern.');
    apiAssertSame(Http::STATUS_BAD_REQUEST, $controller->addLog($dId, 42, null, null, null)->getStatus(), 'Eintragsart als Nicht-String muss 400 liefern.');
    apiAssertSame(Http::STATUS_NOT_FOUND, $controller->addLog(9999, 'offer', null, null, null)->getStatus(), 'Unbekannter Fall muss 404 liefern.');
    apiAssertSame(Http::STATUS_NOT_FOUND, $controller->log(9999)->getStatus(), 'Unbekannter Fall muss beim Lesen 404 liefern.');
    apiAssertSame(1, apiCountRows($db, 'flz_dpa_case_log'), 'Nur der eine erlaubte Eintrag darf persistiert sein.');
    $context->user->uid = 'br-user';

    // Allow: Aufnahme-Kernfelder (complaintAbout, problemKind, keywords, recordedBy) werden mitpersistiert.
    $intakeResponse = $controller->create('employee-demo', 'assistenten-demo', 'eb-demo', '2026-12-02T09:00:00+00:00', false, ['monthly_volume', 'other'], 'erstproblem', 'Synthetische Stichworte', 'br-user');
    apiAssertSame(Http::STATUS_CREATED, $intakeResponse->getStatus(), 'Fallanlage mit Aufnahme-Kernfeldern muss 201 liefern.');
    $intakeId = (int)$intakeResponse->getData()['id'];
    $intakeView = $controller->show($intakeId)->getData();
    apiAssertSame(['monthly_volume', 'other'], $intakeView['intake']['complaint_about'] ?? null, 'Die Beschwerde-über-Kategorien müssen in der Ansicht erscheinen.');
    apiAssertSame('erstproblem', $intakeView['intake']['problem_kind'] ?? null, 'Die Problemart muss in der Ansicht erscheinen.');
    apiAssertSame('Synthetische Stichworte', $intakeView['intake']['keywords'] ?? null, 'Die Stichworte müssen in der Ansicht erscheinen.');
    apiAssertSame('br-user', $intakeView['intake']['recorded_by'] ?? null, 'Die aufnehmende Person muss in der Ansicht erscheinen.');

    // Deny: ungültige Aufnahme-Kernfelder liefern 400 ohne Persistenz.
    $casesBeforeIntakeDeny = apiCountRows($db, 'flz_dpa_cases');
    foreach ([['problemKind' => 'unbekannt'], ['complaintAbout' => ['geheimnis']], ['complaintAbout' => 'monthly_volume'], ['problemKind' => 42], ['keywords' => 42]] as $badIntake)
    {
        $bad = $controller->create('employee-demo', 'assistenten-demo', 'eb-demo', null, false, $badIntake['complaintAbout'] ?? null, $badIntake['problemKind'] ?? null, $badIntake['keywords'] ?? null, $badIntake['recordedBy'] ?? null);
        apiAssertSame(Http::STATUS_BAD_REQUEST, $bad->getStatus(), 'Ungültige Aufnahme-Kernfelder müssen 400 liefern: ' . json_encode($badIntake));
    }
    apiAssertSame($casesBeforeIntakeDeny, apiCountRows($db, 'flz_dpa_cases'), 'Abgewiesene Fallanlagen mit Aufnahmefeldern dürfen nichts persistieren.');
    // Allow: Weiterführung eines alten Falls — Beschreibungstext wird fixiert und nur ergänzt.
    $old = $controller->create('employee-demo', 'assistenten-demo', 'eb-demo', null, false, null, null, 'Alte Beschreibung', 'br-user');
    apiAssertSame(Http::STATUS_CREATED, $old->getStatus(), 'Altfall muss angelegt werden.');
    $oldId = (int)$old->getData()['id'];
    $cont = $controller->create('employee-demo', 'assistenten-demo', 'eb-demo', null, false, null, null, 'Neue Ergänzung', 'br-user', null, $oldId);
    apiAssertSame(Http::STATUS_CREATED, $cont->getStatus(), 'Weiterführung muss 201 liefern.');
    $contId = (int)$cont->getData()['id'];
    $contView = $controller->show($contId)->getData();
    apiAssertSame($oldId, $contView['intake']['continuation_of'] ?? null, 'Weiterführung muss den Altfall referenzieren.');
    apiAssertSame("Alte Beschreibung\n\nNeue Ergänzung", $contView['intake']['keywords'] ?? null, 'Beschreibungstext muss Alttext fixiert + Ergänzung komponiert sein.');
    apiAssertSame(Http::STATUS_NOT_FOUND, $controller->create('employee-demo', 'assistenten-demo', 'eb-demo', null, false, null, null, null, null, null, 999)->getStatus(), 'Unbekannter Altfall muss 404 liefern.');
    apiAssertSame(Http::STATUS_BAD_REQUEST, $controller->create('employee-demo', 'assistenten-demo', 'eb-demo', null, false, null, null, null, null, null, 'abc')->getStatus(), 'Nicht-ganzzahliger Altfall muss 400 liefern.');

    // Allow: BR hält eine Verlängerung (weitere Absicherung) im Fall fest; Stichtag 15, Testdatum 2026-12-04 -> aktueller Monat 2026-12.
    $rev = $controller->show($dId)->getData()['revision'];
    $ext = $controller->addExtension($dId, $rev, 'Bitte um weitere Absicherung ergänzen');
    apiAssertSame(Http::STATUS_CREATED, $ext->getStatus(), 'Verlängerung muss 201 liefern.');
    apiAssertSame('2026-12', $ext->getData()['extension']['applies_month'] ?? null, 'Verlängerung vor dem Stichtag muss für den aktuellen Monat gelten.');
    apiAssertSame('Bitte um weitere Absicherung ergänzen', $ext->getData()['extension']['note'] ?? null, 'Die Notiz muss festgehalten werden.');
    $extView = $controller->show($dId)->getData();
    apiAssertSame(1, count($extView['extensions'] ?? []), 'Die Verlängerung muss in der Fallansicht erscheinen.');
    apiAssertSame('2026-12', $extView['extensions'][0]['applies_month'] ?? null, 'Die Verlängerung muss mit Geltungsmonat projiziert werden.');
    // Deny: leere Notiz 400, GF 403, veraltete Revision 409, unbekannter Fall 404 — ohne Persistenz.
    $rev = $controller->show($dId)->getData()['revision'];
    apiAssertSame(Http::STATUS_BAD_REQUEST, $controller->addExtension($dId, $rev, '   ')->getStatus(), 'Leere Notiz muss 400 liefern.');
    apiAssertSame(Http::STATUS_BAD_REQUEST, $controller->addExtension($dId, $rev, 42)->getStatus(), 'Notiz als Nicht-String muss 400 liefern.');
    $context->user->uid = 'gf-user';
    apiAssertSame(Http::STATUS_FORBIDDEN, $controller->addExtension($dId, $rev, 'Notiz')->getStatus(), 'GF darf keine Verlängerung erfassen.');
    $context->user->uid = 'br-user';
    apiAssertSame(Http::STATUS_CONFLICT, $controller->addExtension($dId, $rev + 100, 'Notiz')->getStatus(), 'Veraltete Revision muss 409 liefern.');
    apiAssertSame(Http::STATUS_NOT_FOUND, $controller->addExtension(9999, 1, 'Notiz')->getStatus(), 'Unbekannter Fall muss 404 liefern.');
    apiAssertSame(1, count($controller->show($dId)->getData()['extensions'] ?? []), 'Abgewiesene Verlängerungen dürfen nichts persistieren.');

    echo "CaseApiControllerTest: OK\n";
}
