<?php

declare(strict_types=1);

namespace {
    require_once dirname(__DIR__) . '/bootstrap.php';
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
}

namespace OCP\AppFramework\Bootstrap {
    interface IBootstrap {}
}

namespace OCP\AppFramework {
    class Http
    {
        public const STATUS_OK = 200;
        public const STATUS_BAD_REQUEST = 400;
        public const STATUS_FORBIDDEN = 403;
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

namespace OCP {
    interface IRequest {}
    interface IUser
    {
        public function getUID();
    }
    interface IUserSession
    {
        public function getUser();
    }
    interface IGroupManager
    {
        public function isAdmin(string $userId);
    }
    interface IL10N
    {
        public function t(string $text, array $parameters = []): string;
    }
}

namespace Psr\Log {
    interface LoggerInterface
    {
        public function error(string $message, array $context = []): void;
    }
}

namespace OCA\FlzDpa\Tests {
    use OCA\FlzDpa\Controller\DemoAdminController;
    use OCA\FlzDpa\Vendor\Filzmann\Shared\DemoContent\DemoContentPackInterface;
    use OCP\AppFramework\Http;
    use OCP\IGroupManager;
    use OCP\IRequest;
    use OCP\IUser;
    use OCP\IUserSession;
    use Psr\Log\LoggerInterface;

    final class DpaDemoControllerPack implements DemoContentPackInterface
    {
        public int $installCalls = 0;
        public int $cleanupCalls = 0;
        public bool $throwOnInstall = false;
        public function packId(): string { return 'flz_dpa-demo'; }
        public function install(): array
        {
            $this->installCalls++;
            if ($this->throwOnInstall) {
                throw new \RuntimeException('synthetic-secret darf nicht in die Antwort gelangen');
            }
            return ['accounts' => ['createdUsers' => 2], 'cases' => [1, 2]];
        }
        public function cleanup(): array
        {
            $this->cleanupCalls++;
            return ['deletedCases' => 2, 'deletedUsers' => 2, 'deletedGroups' => 1, 'keptGroups' => []];
        }
        public function isActive(): bool { return $this->installCalls > $this->cleanupCalls; }
        public function setActive(bool $active): void {}
    }

    final class DpaDemoControllerUser implements IUser
    {
        public function getUID() { return 'admin-test'; }
        public function getDisplayName() { return 'admin-test'; }
        public function isEnabled() { return true; }
    }

    final class DpaDemoControllerSession implements IUserSession
    {
        public function __construct(private bool $loggedIn) {}
        public function getUser(): ?IUser
        {
            return $this->loggedIn ? new DpaDemoControllerUser() : null;
        }
    }

    final class DpaDemoControllerGroups implements IGroupManager
    {
        public bool $admin = true;
        public function isAdmin(string $userId): bool { return $this->admin && $userId === 'admin-test'; }
    }

    final class DpaDemoControllerLogger implements LoggerInterface
    {
        /** @var list<array<string,mixed>> */
        public array $errors = [];
        public function error(string $message, array $context = []): void { $this->errors[] = ['message' => $message, 'context' => $context]; }
    }
}

namespace {
    use OCA\FlzDpa\Controller\DemoAdminController;
    use OCA\FlzDpa\Tests\DpaDemoControllerGroups;
    use OCA\FlzDpa\Tests\DpaDemoControllerLogger;
    use OCA\FlzDpa\Tests\DpaDemoControllerPack;
    use OCA\FlzDpa\Tests\DpaDemoControllerSession;
    use OCP\AppFramework\Http;
    use OCP\IRequest;

    /* Invariante (DC-01): Demo-Admin-Endpunkte sind serverseitig admin-geschützt und
     * verlangen die ausdrückliche Bestätigung confirmed===true; Fehler leaken keine
     * internen Details. */
    $request = new class implements IRequest {};
    $groups = new DpaDemoControllerGroups();
    $logger = new DpaDemoControllerLogger();
    $pack = new DpaDemoControllerPack();
    $controller = new DemoAdminController($request, new DpaDemoControllerSession(true), $groups, $pack, $logger);

    // 400: unbestätigt, keine Mutation
    $unconfirmed = $controller->install(false);
    if ($unconfirmed->getStatus() !== Http::STATUS_BAD_REQUEST) {
        throw new RuntimeException('Unbestätigte Installation muss HTTP 400 liefern.');
    }
    if ($pack->installCalls !== 0) {
        throw new RuntimeException('Unbestätigte Installation darf den Pack nicht ausführen.');
    }

    // 200: bestätigt
    $confirmed = $controller->install(true);
    if ($confirmed->getStatus() !== 200) {
        throw new RuntimeException('Bestätigte Installation muss HTTP 200 liefern.');
    }
    if ($pack->installCalls !== 1) {
        throw new RuntimeException('Bestätigte Installation muss den Pack genau einmal ausführen.');
    }
    if (($confirmed->getData()['result']['cases'] ?? null) !== [1, 2]) {
        throw new RuntimeException('Die Antwort muss das Pack-Ergebnis transportieren.');
    }

    // manipulierte Bestätigungen dürfen nicht durchgehen
    foreach (['true', '1', 1, null, 'yes'] as $manipulated) {
        $response = $controller->install($manipulated);
        if ($response->getStatus() !== Http::STATUS_BAD_REQUEST) {
            throw new RuntimeException('Nur das JSON-Boolean true darf bestätigen.');
        }
    }
    if ($pack->installCalls !== 1) {
        throw new RuntimeException('Manipulierte Bestätigungen dürfen keine Mutation auslösen.');
    }

    // 403: Nicht-Admin, keine Mutation (auch nicht bei cleanup)
    $groups->admin = false;
    if ($controller->install(true)->getStatus() !== Http::STATUS_FORBIDDEN) {
        throw new RuntimeException('Nicht-Admin-Install muss HTTP 403 liefern.');
    }
    if ($pack->installCalls !== 1) {
        throw new RuntimeException('Nicht-Admin-Install darf ohne Mutation abgelehnt werden.');
    }
    if ($controller->cleanup(true)->getStatus() !== Http::STATUS_FORBIDDEN) {
        throw new RuntimeException('Nicht-Admin-Cleanup muss HTTP 403 liefern.');
    }
    if ($pack->cleanupCalls !== 0) {
        throw new RuntimeException('Nicht-Admin-Cleanup darf ohne Mutation abgelehnt werden.');
    }

    // 403: nicht eingeloggt
    $controllerNoLogin = new DemoAdminController($request, new DpaDemoControllerSession(false), $groups, $pack, $logger);
    if ($controllerNoLogin->install(true)->getStatus() !== Http::STATUS_FORBIDDEN) {
        throw new RuntimeException('Nicht eingeloggte Installation muss HTTP 403 liefern.');
    }
    if ($pack->installCalls !== 1) {
        throw new RuntimeException('Nicht eingeloggte Installation darf keine Mutation auslösen.');
    }

    // 200 cleanup für Admin
    $groups->admin = true;
    $cleanup = $controller->cleanup(true);
    if ($cleanup->getStatus() !== 200 || $pack->cleanupCalls !== 1) {
        throw new RuntimeException('Bestätigtes Admin-Cleanup muss HTTP 200 liefern und einmal aufräumen.');
    }
    if (($cleanup->getData()['result']['deletedCases'] ?? null) !== 2) {
        throw new RuntimeException('Die Cleanup-Antwort muss das Pack-Ergebnis transportieren.');
    }
    if ($controller->cleanup(false)->getStatus() !== Http::STATUS_BAD_REQUEST || $pack->cleanupCalls !== 1) {
        throw new RuntimeException('Unbestätigtes Cleanup muss HTTP 400 liefern ohne Mutation.');
    }

    // 500 ohne technische Details in der Antwort, nur im Log
    $pack->throwOnInstall = true;
    $failed = $controller->install(true);
    if ($failed->getStatus() !== Http::STATUS_INTERNAL_SERVER_ERROR) {
        throw new RuntimeException('Fehlgeschlagene Installation muss HTTP 500 liefern.');
    }
    if (str_contains(json_encode($failed->getData()), 'synthetic-secret')) {
        throw new RuntimeException('Interne Fehlerdetails dürfen nicht in die API-Antwort gelangen.');
    }
    if (count($logger->errors) !== 1) {
        throw new RuntimeException('Der Fehler muss serverseitig protokolliert werden.');
    }

    echo "DemoAdminControllerTest: OK\n";
}
