<?php

declare(strict_types=1);

namespace OCP {
    if (!interface_exists(IAppConfig::class)) {
        interface IAppConfig {
            public function getValueString(string $appId, string $key, string $default = ''): string;
            public function setValueString(string $appId, string $key, string $value): void;
        }
    }
    if (!interface_exists(IGroupManager::class)) {
        interface IGroupManager {
            public function groupExists($gid);
            public function isInGroup($uid, $gid);
        }
    }
}

namespace OCP\EventDispatcher {
    if (!class_exists(Event::class)) {
        class Event {}
    }
    if (!interface_exists(IEventListener::class)) {
        interface IEventListener { public function handle(Event $event): void; }
    }
}

namespace {
    require_once dirname(__FILE__) . '/bootstrap.php';

    use OCA\FlzDpa\Permission\DpaCapability;
    use OCA\FlzDpa\Permission\DpaPermissionChangeHandler;
    use OCA\FlzDpa\Permission\DpaPermissionChangeHandlerListener;
    use OCA\FlzPermissionMatrix\PublicApi\V1\RegisterPermissionChangeHandlersEvent;
    use OCP\EventDispatcher\Event;
    use OCP\IAppConfig;
    use OCP\IGroupManager;

    $fail = static function (string $message): void { throw new RuntimeException($message); };
    $assertTrue = static function (bool $cond, string $message) use ($fail): void { if (!$cond) $fail($message); };
    $assertSame = static function ($expected, $actual, string $message) use ($fail): void {
        if ($expected !== $actual) $fail($message . ' | erwartet: ' . var_export($expected, true) . ', erhalten: ' . var_export($actual, true));
    };

    $config = new class implements IAppConfig {
        public array $values = [];
        public function getValueString(string $appId, string $key, string $default = ''): string {
            return $this->values[$key] ?? $default;
        }
        public function setValueString(string $appId, string $key, string $value): void {
            $this->values[$key] = $value;
        }
    };
    $groups = new class implements IGroupManager {
        public function groupExists($gid) { return in_array($gid, ['Betriebsrat', 'GF'], true); }
        public function isInGroup($userId, $group) { return false; }
        public function isAdmin(string $userId): bool { return false; }
        public function getUserGroupIds(\OCP\IUser $user): array { return []; }
    };
    $handler = new DpaPermissionChangeHandler($config, $groups);

    // Descriptor + Supports
    $assertSame('flz_dpa', $handler->descriptor()->appId(), 'Descriptor-App-ID');
    $assertSame(['right-change'], $handler->descriptor()->capabilities(), 'Descriptor-Capability');
    $assertTrue($handler->supports('DPA-Fallsteuerung', 'Fallliste', 'flz_dpa'), 'supports eigene App');
    $assertTrue(!$handler->supports('DPA-Fallsteuerung', 'Fallliste', 'flz_akut'), 'supports fremde App abgelehnt');
    $assertTrue($handler->supportsDetailed('DPA-Fallsteuerung', 'Fallliste', DpaCapability::CASE_LIST, 'flz_dpa'), 'supportsDetailed BR-Recht');
    $assertTrue($handler->supportsDetailed('DPA-Fallsteuerung', 'EB-Stellungnahme', DpaCapability::EB_STATEMENT, 'flz_dpa'), 'supportsDetailed EB-Recht');
    $assertTrue(!$handler->supportsDetailed('DPA-Fallsteuerung', 'Fälle lesen', DpaCapability::CASE_READ, 'flz_dpa'), 'Mehrparteien-Zeile bleibt read-only');
    $assertTrue(!$handler->supportsDetailed('Administration', 'Rollen', DpaCapability::ROLES_CONFIGURE, 'flz_dpa'), 'Admin-Zeile bleibt read-only');

    // Base grant/revoke ohne Permission-Key -> DomainException
    foreach (['grant', 'revoke'] as $method) {
        try {
            $handler->{$method}('Fallliste', 'flz_dpa', 'Betriebsrat');
            $fail('Base ' . $method . ' muss DomainException werfen');
        } catch (DomainException $e) {
            $assertTrue(true, '');
        }
    }

    // Default: Rolle br leer
    $assertSame([], $handler->grantDetailed('DPA-Fallsteuerung', 'Fallliste', DpaCapability::CASE_LIST, 'flz_dpa', 'Betriebsrat')['before'], 'grant before leer');

    // Grant Betriebsrat auf BR-Fallliste -> role_group_br gesetzt
    $result = $handler->grantDetailed('DPA-Fallsteuerung', 'Fallliste', DpaCapability::CASE_LIST, 'flz_dpa', 'Betriebsrat');
    $assertSame(['Betriebsrat'], $result['after'], 'grant after');
    $assertSame('Betriebsrat', $config->values['role_group_br'], 'grant persistiert nativ');

    // Idempotenz (gleiche Gruppe erneut)
    $result = $handler->grantDetailed('DPA-Fallsteuerung', 'Fallliste', DpaCapability::CASE_LIST, 'flz_dpa', 'Betriebsrat');
    $assertSame(['Betriebsrat'], $result['before'], 'grant idempotent before');
    $assertSame(['Betriebsrat'], $result['after'], 'grant idempotent after');

    // Andere BR-Zeile teilt dieselbe native Zuordnung
    $result = $handler->grantDetailed('DPA-Fallsteuerung', 'Fall eröffnen', DpaCapability::CASE_CREATE, 'flz_dpa', 'Betriebsrat');
    $assertSame(['Betriebsrat'], $result['after'], 'gleiche Rollengruppe');

    // Revoke auf letzter Gruppe leert die Zuordnung
    $result = $handler->revokeDetailed('DPA-Fallsteuerung', 'Fallliste', DpaCapability::CASE_LIST, 'flz_dpa', 'Betriebsrat');
    $assertSame(['Betriebsrat'], $result['before'], 'revoke before');
    $assertSame([], $result['after'], 'revoke after leer');
    $assertSame('', $config->values['role_group_br'], 'revoke leert nativ');

    // Revoke ohne Zuordnung ist No-Op
    $result = $handler->revokeDetailed('DPA-Fallsteuerung', 'Fallliste', DpaCapability::CASE_LIST, 'flz_dpa', 'Betriebsrat');
    $assertSame([], $result['before'], 'revoke noop before');
    $assertSame([], $result['after'], 'revoke noop after');

    // GF-Rolle separat
    $result = $handler->grantDetailed('DPA-Fallsteuerung', 'GF-Stunden erfassen', DpaCapability::RECORD_GF_HOURS, 'flz_dpa', 'GF');
    $assertSame(['GF'], $result['after'], 'gf grant');
    $assertSame('GF', $config->values['role_group_gf'], 'gf persistiert');
    $assertTrue(!isset($config->values['role_group_br']) || $config->values['role_group_br'] === '', 'br unberührt');

    // Unbekannte Gruppe -> InvalidArgumentException, keine Änderung
    $beforeStore = $config->values['role_group_gf'];
    try {
        $handler->grantDetailed('DPA-Fallsteuerung', 'GF-Stunden erfassen', DpaCapability::RECORD_GF_HOURS, 'flz_dpa', 'Unbekannt');
        $fail('Unbekannte Gruppe muss InvalidArgumentException werfen');
    } catch (InvalidArgumentException $e) {
        $assertTrue(true, '');
    }
    $assertSame($beforeStore, $config->values['role_group_gf'], 'Fehlerfall schreibt nicht');

    // Listener registriert den Handler am Event
    $event = new RegisterPermissionChangeHandlersEvent();
    $listener = new DpaPermissionChangeHandlerListener($handler);
    $assertTrue($listener instanceof \OCP\EventDispatcher\IEventListener, 'Listener erfüllt Eventvertrag');
    $listener->handle(new Event());
    $assertSame([], $event->handlers(), 'fremde Events werden ignoriert');
    $listener->handle($event);
    $assertSame($handler, $event->handlers()['flz_dpa'] ?? null, 'Handler wird am right-change-Event registriert');

    echo "DPA permission change handler tests passed\n";
}
