<?php

declare(strict_types=1);

namespace OCA\FlzDpa\AppInfo;

use OCA\FlzDpa\Listener\SuiteViewProviderListener;
use OCA\OrgSuite\PublicApi\V1\RegisterSuiteViewProvidersEvent;

use OCA\FlzDpa\Db\CaseRepository;
use OCA\FlzDpa\Listener\DemoContentStateChangedListener;
use OCA\FlzDpa\Listener\StandaloneNavigationListener;
use OCA\FlzDpa\Permission\DpaCapabilityService;
use OCA\FlzDpa\Permission\DpaPermissionProvider;
use OCA\FlzDpa\Permission\DpaPermissionChangeHandlerListener;
use OCA\FlzDpa\Permission\DpaPermissionProviderListener;
use OCA\FlzDpa\Privacy\DpaPersonalDataProvider;
use OCA\FlzDpa\Privacy\DpaPersonalDataProviderListener;
use OCA\FlzDpa\Privacy\DpaProcessingMetadataProvider;
use OCA\FlzDpa\Privacy\DpaProcessingMetadataProviderListener;
use OCA\FlzDpa\Service\DpaCaseService;
use OCA\FlzDpa\Service\DpaCaseStoreService;
use OCA\FlzDpa\Service\DpaRetentionService;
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
        $context->registerEventListener(RegisterSuiteViewProvidersEvent::class, SuiteViewProviderListener::class);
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
        // Datenschutz-Center-Verträge (PublicApi V1): der app-eigene
        // Verarbeitungskatalog sowie Auskunfts- und Berechtigungsprojektion
        // werden ausschließlich event-basiert und lazy registriert; fehlende
        // Provider bleiben im Datenschutz-Center als "missing" sichtbar.
        $context->registerService(DpaProcessingMetadataProvider::class, static function ($c): DpaProcessingMetadataProvider {
            return new DpaProcessingMetadataProvider();
        });
        $context->registerService(DpaPersonalDataProvider::class, static function ($c): DpaPersonalDataProvider {
            return new DpaPersonalDataProvider(
                $c->get(CaseRepository::class),
                $c->get(DpaProcessingMetadataProvider::class),
                $c->get(\OCA\FlzDpa\Db\CaseLogRepository::class),
            );
        });
        $context->registerService(DpaPermissionProvider::class, static function ($c): DpaPermissionProvider {
            return new DpaPermissionProvider(
                $c->get(DpaRoleResolver::class),
                $c->get(IL10N::class),
            );
        });
        $context->registerEventListener(\OCA\FlzDataProtection\PublicApi\V1\RegisterProcessingMetadataProvidersEvent::class, DpaProcessingMetadataProviderListener::class);
        $context->registerEventListener(\OCA\FlzDataProtection\PublicApi\V1\RegisterPersonalDataProvidersEvent::class, DpaPersonalDataProviderListener::class);
        $context->registerEventListener(\OCA\FlzPermissionMatrix\PublicApi\V1\RegisterPermissionProvidersEvent::class, DpaPermissionProviderListener::class);
        $context->registerEventListener(\OCA\FlzPermissionMatrix\PublicApi\V1\RegisterPermissionChangeHandlersEvent::class, DpaPermissionChangeHandlerListener::class);
        // Persistenter Anwendungsservice der ersten Ausbaustufe (ZM-02). Fallrollen
        // werden ausschließlich aus nativen Gruppen ermittelt; die Gruppen-IDs
        // stammen aus der AppConfig des Admin-Bereichs und bleiben default leer
        // (keine Rolle, keine Berechtigung ohne gültige Zuordnung).
        $context->registerService(DpaRoleResolver::class, static function ($c): DpaRoleResolver {
            $config = $c->get(IAppConfig::class);
            $groupIds = [];
            foreach (['dpa', 'br', 'gf', 'dpo', 'eb'] as $role)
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
        $context->registerService(DpaCapabilityService::class, static function ($c): DpaCapabilityService {
            return new DpaCapabilityService();
        });
        // Konfigurierte zusätzliche Fallstatus (ZM-02): AppConfig additional_statuses
        // (komma-separiert, admin-seitig gepflegt); "closed" bleibt Systemstatus.
        $context->registerService(DpaCaseService::class, static function ($c): DpaCaseService {
            $config = $c->get(IAppConfig::class);
            $raw = $config->getValueString(Application::APP_ID, 'additional_statuses', '');
            $additional = array_values(array_filter(array_map('trim', explode(',', $raw)), static fn (string $s): bool => $s !== ''));
            return new DpaCaseService(
                $c->get(DpaRoleResolver::class),
                $c->get(InstanceTimezone::class),
                $c->get(ITimeFactory::class),
                $additional,
            );
        });
        $context->registerService(\OCA\FlzDpa\PublicApi\V1\DpaCapacityProvider::class, static function ($c): \OCA\FlzDpa\PublicApi\V1\DpaCapacityProvider {
            return new \OCA\FlzDpa\PublicApi\V1\DpaCapacityProvider($c->get(CaseRepository::class));
        });
        $context->registerService(\OCA\FlzDpa\PublicApi\V1\DpaDMarkProvider::class, static function ($c): \OCA\FlzDpa\PublicApi\V1\DpaDMarkProvider {
            return new \OCA\FlzDpa\PublicApi\V1\DpaDMarkProvider($c->get(CaseRepository::class));
        });
        $context->registerService(\OCA\FlzDpa\Db\CaseLogRepository::class, static function ($c): \OCA\FlzDpa\Db\CaseLogRepository {
            return new \OCA\FlzDpa\Db\CaseLogRepository($c->get(IDBConnection::class));
        });
        $context->registerService(\OCA\FlzDpa\Service\DpaCaseLogService::class, static function ($c): \OCA\FlzDpa\Service\DpaCaseLogService {
            return new \OCA\FlzDpa\Service\DpaCaseLogService(
                $c->get(CaseRepository::class),
                $c->get(\OCA\FlzDpa\Db\CaseLogRepository::class),
                $c->get(DpaRoleResolver::class),
                $c->get(ITimeFactory::class),
            );
        });
        $context->registerService(CaseRepository::class, static function ($c): CaseRepository {
            $config = $c->get(IAppConfig::class);
            $raw = $config->getValueString(Application::APP_ID, 'additional_statuses', '');
            $additional = array_values(array_filter(array_map('trim', explode(',', $raw)), static fn (string $s): bool => $s !== ''));
            return new CaseRepository($c->get(IDBConnection::class), $additional);
        });
        $context->registerService(DpaCaseStoreService::class, static function ($c): DpaCaseStoreService {
            $config = $c->get(IAppConfig::class);
            $rawGroups = $config->getValueString(Application::APP_ID, 'case_groups', '');
            $caseGroups = array_values(array_filter(array_map('trim', explode(',', $rawGroups)), static fn (string $s): bool => $s !== ''));
            return new DpaCaseStoreService(
                $c->get(DpaCaseService::class),
                $c->get(CaseRepository::class),
                $c->get(DpaRoleResolver::class),
                $c->get(IUserManager::class),
                $c->get(IGroupManager::class),
                $c->get(ITimeFactory::class),
                $caseGroups,
                $config->getValueString(Application::APP_ID, 'role_group_eb', ''),
                min(28, max(1, (int)$config->getValueString(Application::APP_ID, 'extension_cutoff_day', '15'))),
                $c->get(\OCA\FlzDpa\Service\DpaNotificationService::class),
                $c->get(DpaCapabilityService::class),
            );
        });
        $context->registerService(\OCA\FlzDpa\Service\DpaNotificationService::class, static function ($c): \OCA\FlzDpa\Service\DpaNotificationService {
            return new \OCA\FlzDpa\Service\DpaNotificationService(
                $c->get(\OCP\Notification\IManager::class),
                $c->get(\Psr\Log\LoggerInterface::class),
            );
        });
        // Retention (ZM-02): täglicher Job löscht Falldaten und fallbezogenes
        // Audit sechs Monate nach endgültigem Abschluss; idempotent, nach Restore erneut wirksam.
        // Der Job selbst ist in appinfo/info.xml unter <background-jobs> deklariert
        // (die Bootstrap-Registration für Jobs existiert in NC 35 nicht mehr).
        $context->registerService(DpaRetentionService::class, static function ($c): DpaRetentionService {
            return new DpaRetentionService(
                $c->get(CaseRepository::class),
                $c->get(ITimeFactory::class),
                $c->get(\Psr\Log\LoggerInterface::class),
            );
        });
    }

    public function boot(IBootContext $context): void
    {
    }
}
