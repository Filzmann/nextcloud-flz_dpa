<?php

declare(strict_types=1);

namespace OCP\AppFramework
{
    class App
    {
        public function __construct(string $appId, array $urlParams = []) {}
    }
}

namespace OCP\AppFramework\Bootstrap
{
    interface IBootContext {}
    interface IBootstrap
    {
        public function register(IRegistrationContext $context): void;
        public function boot(IBootContext $context): void;
    }
    interface IRegistrationContext
    {
    public function registerCapability(string $capability): void;
        public function registerEventListener(string $event, string $listener): void;
        public function registerService(string $service, callable $factory): void;
        public function registerServiceAlias(string $alias, string $target): void;
        public function registerBackgroundJob(string $job): void;
    }
}

namespace
{
    require_once __DIR__ . '/bootstrap.php';

    use OCA\FlzDpa\AppInfo\Application;
    use OCA\FlzDpa\Listener\StandaloneNavigationListener;
    use OCP\AppFramework\Bootstrap\IRegistrationContext;
    use OCP\Navigation\Events\LoadAdditionalEntriesEvent;

    $context = new class implements IRegistrationContext
    {
     public array $capabilities = [];
     public function registerCapability(string $capability): void { $this->capabilities[] = $capability; }
        public array $listeners = [];
        public array $services = [];
        public array $aliases = [];
        public array $backgroundJobs = [];

        public function registerBackgroundJob(string $job): void
        {
            $this->backgroundJobs[] = $job;
        }

        public function registerEventListener(string $event, string $listener): void
        {
            $this->listeners[$event][] = $listener;
        }

        public function registerService(string $service, callable $factory): void
        {
            $this->services[$service] = $factory;
        }

        public function registerServiceAlias(string $alias, string $target): void
        {
            $this->aliases[$alias] = $target;
        }
    };
    (new Application())->register($context);
    // DC-01: zusätzlich zum Standalone-Navigationseintrag registriert der Pilot
    // ausschließlich den gemeinsamen Demo-Content-Listener, den OrgSuite-
    // SuiteView-Listener sowie die eigenen Datenschutz-Center-Provider (PublicApi V1)
    // des Datenschutz-Vertrags.
    $expectedListeners = [
        \OCA\OrgSuite\PublicApi\V1\RegisterSuiteViewProvidersEvent::class => [\OCA\FlzDpa\Listener\SuiteViewProviderListener::class],
        LoadAdditionalEntriesEvent::class => [StandaloneNavigationListener::class],
        \OCA\FlzDpa\Vendor\Filzmann\Shared\Event\DemoContentStateChangedEvent::class => [\OCA\FlzDpa\Listener\DemoContentStateChangedListener::class],
        \OCA\FlzDataProtection\PublicApi\V1\RegisterProcessingMetadataProvidersEvent::class => [\OCA\FlzDpa\Privacy\DpaProcessingMetadataProviderListener::class],
        \OCA\FlzDataProtection\PublicApi\V1\RegisterPersonalDataProvidersEvent::class => [\OCA\FlzDpa\Privacy\DpaPersonalDataProviderListener::class],
        \OCA\FlzPermissionMatrix\PublicApi\V1\RegisterPermissionProvidersEvent::class => [\OCA\FlzDpa\Permission\DpaPermissionProviderListener::class],
        \OCA\FlzPermissionMatrix\PublicApi\V1\RegisterPermissionChangeHandlersEvent::class => [\OCA\FlzDpa\Permission\DpaPermissionChangeHandlerListener::class],
    ];
    if ($context->listeners !== $expectedListeners)
    {
        throw new RuntimeException('Die registrierten Event-Listener weichen vom erwarteten Vertrag ab: ' . json_encode($context->listeners));
    }
    if (($context->aliases[\OCA\FlzDpa\Vendor\Filzmann\Shared\DemoContent\DemoContentPackInterface::class] ?? null) !== \OCA\FlzDpa\Service\DpaDemoPackService::class)
    {
        throw new RuntimeException('Das Demo-Pack muss als DemoContentPackInterface alias-registriert sein.');
    }
    foreach ([
        \OCA\FlzDpa\Privacy\DpaProcessingMetadataProvider::class,
        \OCA\FlzDpa\Privacy\DpaPersonalDataProvider::class,
        \OCA\FlzDpa\Permission\DpaPermissionProvider::class,
    ] as $providerService)
    {
        if (!isset($context->services[$providerService]))
        {
            throw new RuntimeException('Der Privacy-/Permission-Provider fehlt in der DI-Registrierung: ' . $providerService);
        }
    }
    $catalogFile = dirname(__DIR__) . '/resources/privacy-processing.json';
    if (!is_file($catalogFile))
    {
        throw new RuntimeException('Der Verarbeitungskatalog resources/privacy-processing.json muss ausgeliefert werden.');
    }
    $payload = json_decode((string) file_get_contents($catalogFile), true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($payload) || ($payload['app_id'] ?? null) !== 'flz_dpa' || !is_array($payload['processings'] ?? null) || $payload['processings'] === [])
    {
        throw new RuntimeException('Der Verarbeitungskatalog ist ungültig.');
    }

    echo "DpaProviderRegistrationTest: OK\n";
}
