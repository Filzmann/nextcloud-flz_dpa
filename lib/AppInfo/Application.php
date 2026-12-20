<?php

declare(strict_types=1);

namespace OCA\FlzDpa\AppInfo;

use OCA\FlzDpa\Listener\DemoContentStateChangedListener;
use OCA\FlzDpa\Listener\StandaloneNavigationListener;
use OCA\FlzDpa\Service\DpaDemoPackService;
use OCA\FlzDpa\Vendor\Filzmann\Shared\DemoContent\DemoContentPackInterface;
use OCA\FlzDpa\Vendor\Filzmann\Shared\Event\DemoContentStateChangedEvent;
use OCP\App\IAppManager;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OC\CapabilitiesManager;
use OCP\IL10N;
use OCP\INavigationManager;
use OCP\IURLGenerator;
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
    }

    public function boot(IBootContext $context): void
    {
    }
}
