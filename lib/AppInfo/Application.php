<?php

declare(strict_types=1);

namespace OCA\FlzDpa\AppInfo;

use OCA\FlzDpa\Db\CaseRepository;
use OCA\FlzDpa\Listener\DemoContentStateChangedListener;
use OCA\FlzDpa\Listener\StandaloneNavigationListener;
use OCA\FlzDpa\Service\DpaCaseService;
use OCA\FlzDpa\Service\DpaCaseStoreService;
use OCA\FlzDpa\Service\DpaDemoPackService;
use OCA\FlzDpa\Service\DpaRoleResolver;
use OCA\FlzDpa\Service\InstanceTimezone;
use OCA\FlzDpa\Vendor\Filzmann\Shared\DemoContent\DemoContentPackInterface;
use OCA\FlzDpa\Vendor\Filzmann\Shared\Event\DemoContentStateChangedEvent;
use OCP\App\IAppManager;
use OCP\AppFramework\App;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OC\CapabilitiesManager;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\INavigationManager;
use OCP\IURLGenerator;
use OCP\IUserManager;
use OCP\IUserSession;
use OCP\Navigation\Events\LoadAdditionalEntriesEvent;
use Throwable;

final class Application extends App implements IBootstrap
{
    public const APP_ID = 'flz_dpa';

    public function __construct(array $urlParams = [])
    {
        require_once dirname(__DIR__, 2) . '/vendor/flz-shared/php/vendor/autoload.php';
        parent::__construct(self::APP_ID, $urlParams);
    }

    public function register(IRegistrationContext $context): void
    {
        $context->registerCapability(\OCA\FlzDpa\Capability\ProductFamilyCapability::class);
        // Standalone-Navigation konsumiert das zentrale SuiteNavigation-Modul aus
        // flz_shared 0.5.0 (Vendor-Bundle); der orgsuite-SuiteMenuCapability-Vertrag
        // wird ausschließlich über die öffentliche OCP-Capabilities-API gelesen.
        $context->registerService(StandaloneNavigationListener::class, static function ($c): StandaloneNavigationListener {
            try {
                $capabilities = $c->get(CapabilitiesManager::class);
            } catch (Throwable) {
                // Kein auflösbarer CapabilitiesManager: Listener fällt auf leere Capabilities zurück.
                $capabilities = null;
            }
            return new StandaloneNavigationListener(
                $c->get(IUserSession::class),
                $c->get(IAppManager::class),
                $c->get(INavigationManager::class),
                $capabilities,
                $c->get(IURLGenerator::class),
                $c->get(IL10N::class),
            );
        });
        $context->registerEventListener(LoadAdditionalEntriesEvent::class, StandaloneNavigationListener::class);
        // Gemeinsamer Demo-Content-Vertrag V1 (DC-01): das app-eigene Pack ist als
        // Interface alias-registriert; der zentrale Aktiv-/Deaktivierungs-Status
        // wird app-eigen über den Listener abgebildet.
        $context->registerServiceAlias(DemoContentPackInterface::class, DpaDemoPackService::class);
        $context->registerEventListener(DemoContentStateChangedEvent::class, DemoContentStateChangedListener::class);
        // Persistenter Anwendungsservice der ersten Ausbaustufe (ZM-02). Fallrollen
        // werden ausschließlich aus nativen Gruppen ermittelt; die Gruppen-IDs
        // stammen aus der AppConfig des Admin-Bereichs und bleiben default leer
        // (keine Rolle, keine Berechtigung ohne gültige Zuordnung).
        $context->registerService(DpaRoleResolver::class, static function ($c): DpaRoleResolver {
            $config = $c->get(IAppConfig::class);
            $groupIds = [];
            foreach (['dpa', 'br', 'gf', 'dpo'] as $role)
            {
                $groupIds[$role] = $config->getValueString(Application::APP_ID, 'role_group_' . $role, '');
            }
            return new DpaRoleResolver(
                $c->get(IUserSession::class),
                $c->get(IGroupManager::class),
                $groupIds,
            );
        });
        $context->registerService(InstanceTimezone::class, static function ($c): InstanceTimezone {
            return new InstanceTimezone($c->get(IConfig::class));
        });
        $context->registerService(DpaCaseService::class, static function ($c): DpaCaseService {
            return new DpaCaseService(
                $c->get(DpaRoleResolver::class),
                $c->get(InstanceTimezone::class),
                $c->get(ITimeFactory::class),
            );
        });
        $context->registerService(CaseRepository::class, static function ($c): CaseRepository {
            return new CaseRepository($c->get(IDBConnection::class));
        });
        $context->registerService(DpaCaseStoreService::class, static function ($c): DpaCaseStoreService {
            return new DpaCaseStoreService(
                $c->get(DpaCaseService::class),
                $c->get(CaseRepository::class),
                $c->get(DpaRoleResolver::class),
                $c->get(IUserManager::class),
                $c->get(ITimeFactory::class),
            );
        });
    }

    public function boot(IBootContext $context): void
    {
    }
}
