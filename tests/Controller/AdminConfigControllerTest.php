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
        public const STATUS_BAD_REQUEST = 400;
        public const STATUS_FORBIDDEN = 403;
        public const STATUS_INTERNAL_SERVER_ERROR = 500;
    }
}

namespace OCP\AppFramework\Bootstrap {
    interface IBootstrap {}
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

namespace OCA\FlzDpa\Tests {
    use OCA\FlzDpa\AppInfo\Application;
    use OCA\FlzDpa\Controller\AdminConfigController;
    use OCA\FlzDpa\Tests\Support\DpaTestContext;
    use OCP\AppFramework\Http;
    use OCP\IAppConfig;
    use OCP\IRequest;

    /*
     * Invariante: Die Admin-Gruppenkonfiguration schreibt ausschließlich die vier
     * AppConfig-Schlüssel role_group_{dpa,br,gf,dpo,eb}, nur nach serverseitigem
     * Admin-Check, CSRF-geschützt (kein NoCSRFRequired), mit Existenzprüfung nicht
     * leerer Gruppen-IDs. Leer entfernt die Zuordnung (deny by default bleibt
     * wirksam, solange keine gültige Gruppe zugeordnet ist).
     */
    final class ConfigFakeRequest implements IRequest {}

    final class ConfigFakeAppConfig implements IAppConfig
    {
        /** @var array<string, string> */
        public array $values = [];
        public function getValueString(string $app, string $key, string $default = ''): string
        {
            return $this->values[$app . '/' . $key] ?? $default;
        }
        public function setValueString(string $app, string $key, string $value): void
        {
            $this->values[$app . '/' . $key] = $value;
        }
    }

    function configAssertSame(mixed $expected, mixed $actual, string $message): void
    {
        if ($expected !== $actual)
        {
            throw new \RuntimeException($message . ' Erwartet: ' . var_export($expected, true) . '; erhalten: ' . var_export($actual, true));
        }
    }

    // Vertrag: die Schreibroute trägt weder NoCSRFRequired noch NoAdminRequired;
    // der Admin-Check läuft serverseitig in der Aktion.
    $method = new \ReflectionMethod(AdminConfigController::class, 'setRoleGroups');
    if ($method->getAttributes(\OCP\AppFramework\Http\Attribute\NoCSRFRequired::class) !== [])
    {
        throw new \RuntimeException('setRoleGroups darf nicht NoCSRFRequired tragen.');
    }
    if ($method->getAttributes(\OCP\AppFramework\Http\Attribute\NoAdminRequired::class) !== [])
    {
        throw new \RuntimeException('Admin-Route darf nicht NoAdminRequired tragen.');
    }

    $context = new DpaTestContext();
    $config = new ConfigFakeAppConfig();
    $controller = new AdminConfigController($context->session, $context->groups, $config, $context->resolver(), new ConfigFakeRequest());

    $valid = ['dpa' => 'dpa-members', 'br' => 'br-members', 'gf' => 'gf-members', 'dpo' => 'privacy-members', 'eb' => 'eb-members'];

    // Deny: Nicht-Admin und ausgeloggte Sitzung dürfen nichts ändern.
    $context->user->uid = 'br-user';
    $denied = $controller->setRoleGroups($valid);
    configAssertSame(Http::STATUS_FORBIDDEN, $denied->getStatus(), 'Nicht-Admin muss 403 liefern.');
    configAssertSame([], $config->values, 'Verweigerte Änderung darf nichts speichern.');
    $context->user->uid = 'admin-user';

    // Deny: typfalsche und unvollständige Eingaben liefern 400 ohne Änderung.
    foreach ([null, 'dpa-members', ['dpa' => 'dpa-members'], ['dpa' => 'dpa-members', 'br' => 'br-members', 'gf' => 'gf-members', 'dpo' => 'privacy-members', 'eb' => 'eb-members', 'extra' => 'x']] as $invalid)
    {
        configAssertSame(Http::STATUS_BAD_REQUEST, $controller->setRoleGroups($invalid)->getStatus(), 'Ungültige Eingabe muss 400 liefern.');
    }
    configAssertSame([], $config->values, 'Ungültige Eingaben dürfen nichts speichern.');

    // Deny: nicht existierende Gruppen-IDs werden abgewiesen.
    $unknown = $controller->setRoleGroups(['dpa' => 'gibts-nicht', 'br' => 'br-members', 'gf' => 'gf-members', 'dpo' => '', 'eb' => '']);
    configAssertSame(Http::STATUS_BAD_REQUEST, $unknown->getStatus(), 'Nicht existierende Gruppe muss 400 liefern.');
    configAssertSame([], $config->values, 'Abgewiesene Gruppen-IDs dürfen nichts speichern.');

    // Allow: gültige Zuordnung landet in der AppConfig.
    $ok = $controller->setRoleGroups($valid);
    configAssertSame(Http::STATUS_OK, $ok->getStatus(), 'Gültige Zuordnung muss 200 liefern.');
    foreach ($valid as $role => $groupId)
    {
        configAssertSame($groupId, $config->getValueString(Application::APP_ID, 'role_group_' . $role, ''), "AppConfig role_group_{$role} muss gesetzt sein.");
    }

    // Allow: leere Werte entfernen die Zuordnung (deny by default bleibt aktiv).
    $cleared = $controller->setRoleGroups(['dpa' => '', 'br' => '', 'gf' => '', 'dpo' => '', 'eb' => '']);
    configAssertSame(Http::STATUS_OK, $cleared->getStatus(), 'Leeren muss 200 liefern.');
    foreach ($valid as $role => $groupId)
    {
        configAssertSame('', $config->getValueString(Application::APP_ID, 'role_group_' . $role, ''), "AppConfig role_group_{$role} muss geleert sein.");
    }

    // Vertrag: setAdditionalStatuses ist CSRF-geschützt und ohne NoAdminRequired.
    $statusMethod = new \ReflectionMethod(AdminConfigController::class, 'setAdditionalStatuses');
    if ($statusMethod->getAttributes(\OCP\AppFramework\Http\Attribute\NoCSRFRequired::class) !== [])
    {
        throw new \RuntimeException('setAdditionalStatuses darf nicht NoCSRFRequired tragen.');
    }
    if ($statusMethod->getAttributes(\OCP\AppFramework\Http\Attribute\NoAdminRequired::class) !== [])
    {
        throw new \RuntimeException('Admin-Route darf nicht NoAdminRequired tragen.');
    }

    // Deny: Nicht-Admin darf Zusatzstatus nicht ändern.
    $context->user->uid = 'br-user';
    configAssertSame(Http::STATUS_FORBIDDEN, $controller->setAdditionalStatuses(['langzeit'])->getStatus(), 'Nicht-Admin muss 403 liefern.');
    configAssertSame('', $config->getValueString(Application::APP_ID, 'additional_statuses', ''), 'Verweigerte Änderung darf nichts speichern.');
    $context->user->uid = 'admin-user';

    // Deny: Systemstatus, Duplikate und ungültige Werte werden abgewiesen.
    foreach ([
        null,
        'langzeit',
        ['closed'],
        ['active', 'paused'],
        ['langzeit', 'langzeit'],
        ['Ungültig!'],
        [42],
    ] as $invalid)
    {
        configAssertSame(Http::STATUS_BAD_REQUEST, $controller->setAdditionalStatuses($invalid)->getStatus(), 'Ungültige Zusatzstatus müssen 400 liefern: ' . json_encode($invalid));
    }
    configAssertSame('', $config->getValueString(Application::APP_ID, 'additional_statuses', ''), 'Ungültige Eingaben dürfen nichts speichern.');

    // Allow: gültige Zusatzstatus landen komma-separiert in der AppConfig.
    $okStatus = $controller->setAdditionalStatuses(['langzeit', 'archiviert']);
    configAssertSame(Http::STATUS_OK, $okStatus->getStatus(), 'Gültige Zusatzstatus müssen 200 liefern.');
    configAssertSame('langzeit,archiviert', $config->getValueString(Application::APP_ID, 'additional_statuses', ''), 'AppConfig additional_statuses muss gesetzt sein.');


    // Fallgruppen-Whitelist (case_groups): DSB administriert, Admin-Fallback ohne benannten DSB.
    $context->groups->existing[] = 'assistenten-demo';
    $context->groups->existing[] = 'assistenten-zwei';

    // Deny: mit benanntem DSB (privacy-members) dürfen weder Admin noch BR die Whitelist ändern.
    $context->user->uid = 'admin-user';
    configAssertSame(Http::STATUS_FORBIDDEN, $controller->setCaseGroups(['assistenten-demo'])->getStatus(), 'Admin darf bei benanntem DSB nicht die Whitelist ändern.');
    $context->user->uid = 'br-user';
    configAssertSame(Http::STATUS_FORBIDDEN, $controller->setCaseGroups(['assistenten-demo'])->getStatus(), 'BR darf die Whitelist nicht ändern.');

    // Allow: DSB pflegt die Whitelist; Existenzprüfung und Duplikatprüfung greifen.
    $context->user->uid = 'privacy-user';
    configAssertSame(Http::STATUS_BAD_REQUEST, $controller->setCaseGroups(['gibts-nicht'])->getStatus(), 'Nicht existierende Fallgruppe muss 400 liefern.');
    configAssertSame(Http::STATUS_BAD_REQUEST, $controller->setCaseGroups(['assistenten-demo', 'assistenten-demo'])->getStatus(), 'Doppelte Fallgruppe muss 400 liefern.');
    configAssertSame(Http::STATUS_BAD_REQUEST, $controller->setCaseGroups('assistenten-demo')->getStatus(), 'Nicht-Liste muss 400 liefern.');
    $okGroups = $controller->setCaseGroups(['assistenten-demo', 'assistenten-zwei']);
    configAssertSame(Http::STATUS_OK, $okGroups->getStatus(), 'DSB muss die Whitelist pflegen dürfen.');
    configAssertSame('assistenten-demo,assistenten-zwei', $config->getValueString(Application::APP_ID, 'case_groups', ''), 'AppConfig case_groups muss gesetzt sein.');
    configAssertSame(['assistenten-demo', 'assistenten-zwei'], $controller->caseGroups(), 'caseGroups muss die Whitelist liefern.');
    configAssertSame(Http::STATUS_OK, $controller->setCaseGroups([])->getStatus(), 'Leere Liste muss die Whitelist leeren.');
    configAssertSame('', $config->getValueString(Application::APP_ID, 'case_groups', ''), 'Geleerte Whitelist muss leer sein.');

    // Fallback: ohne benannten DSB (role_group_dpo leer) darf der Admin pflegen, der DSB-Nutzer nicht.
    $noDpoResolver = new \OCA\FlzDpa\Service\DpaRoleResolver($context->session, $context->groups, ['dpa' => 'dpa-members', 'br' => 'br-members', 'gf' => 'gf-members', 'dpo' => '', 'eb' => 'eb-members']);
    $fallbackController = new AdminConfigController($context->session, $context->groups, $config, $noDpoResolver, new ConfigFakeRequest());
    $context->user->uid = 'privacy-user';
    configAssertSame(Http::STATUS_FORBIDDEN, $fallbackController->setCaseGroups(['assistenten-demo'])->getStatus(), 'Ohne benannten DSB darf der DSB-Nutzer nicht pflegen.');
    $context->user->uid = 'admin-user';
    configAssertSame(Http::STATUS_OK, $fallbackController->setCaseGroups(['assistenten-demo'])->getStatus(), 'Admin muss ohne benannten DSB die Whitelist pflegen dürfen.');
    configAssertSame('assistenten-demo', $config->getValueString(Application::APP_ID, 'case_groups', ''), 'Admin-Fallback muss case_groups setzen.');

    // Stichtag für Verlängerungen (extension_cutoff_day): CSRF-geschützt, admin-only, 1–28.
    $cutoffMethod = new \ReflectionMethod(AdminConfigController::class, 'setExtensionCutoffDay');
    if ($cutoffMethod->getAttributes(\OCP\AppFramework\Http\Attribute\NoCSRFRequired::class) !== [])
    {
        throw new \RuntimeException('setExtensionCutoffDay darf nicht NoCSRFRequired tragen.');
    }
    if ($cutoffMethod->getAttributes(\OCP\AppFramework\Http\Attribute\NoAdminRequired::class) !== [])
    {
        throw new \RuntimeException('Admin-Route darf nicht NoAdminRequired tragen.');
    }
    $context->user->uid = 'br-user';
    configAssertSame(Http::STATUS_FORBIDDEN, $controller->setExtensionCutoffDay(10)->getStatus(), 'Nicht-Admin muss 403 liefern.');
    configAssertSame('15', $config->getValueString(Application::APP_ID, 'extension_cutoff_day', '15'), 'Verweigerte Änderung darf nichts speichern.');
    $context->user->uid = 'admin-user';
    foreach ([null, 'abc', '15x', 0, 29, 1.5, [15]] as $invalid)
    {
        configAssertSame(Http::STATUS_BAD_REQUEST, $controller->setExtensionCutoffDay($invalid)->getStatus(), 'Ungültiger Stichtag muss 400 liefern: ' . json_encode($invalid));
    }
    configAssertSame('15', $config->getValueString(Application::APP_ID, 'extension_cutoff_day', '15'), 'Ungültige Stichtage dürfen nichts speichern.');
    $okCutoff = $controller->setExtensionCutoffDay(20);
    configAssertSame(Http::STATUS_OK, $okCutoff->getStatus(), 'Gültiger Stichtag muss 200 liefern.');
    configAssertSame('20', $config->getValueString(Application::APP_ID, 'extension_cutoff_day', '15'), 'AppConfig extension_cutoff_day muss gesetzt sein.');
    configAssertSame(20, $controller->extensionCutoffDay(), 'extensionCutoffDay muss den gesetzten Wert liefern.');
    configAssertSame(Http::STATUS_OK, $controller->setExtensionCutoffDay('7')->getStatus(), 'Stichtag als Ziffern-String muss 200 liefern.');
    configAssertSame(7, $controller->extensionCutoffDay(), 'Stichtag 7 muss übernommen werden.');
    echo "AdminConfigControllerTest: OK\n";
}
