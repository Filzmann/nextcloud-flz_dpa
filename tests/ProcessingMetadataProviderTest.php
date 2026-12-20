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
    // ausschließlich den gemeinsamen Demo-Content-Listener (kein fremder Provider).
    if ($context->listeners !== [
        LoadAdditionalEntriesEvent::class => [StandaloneNavigationListener::class],
        \OCA\FlzDpa\Vendor\Filzmann\Shared\Event\DemoContentStateChangedEvent::class => [\OCA\FlzDpa\Listener\DemoContentStateChangedListener::class],
    ])
    {
        throw new RuntimeException('Der DPA-Pilot darf nur Navigation und den DC-01-Demo-Listener registrieren, keine fremden Datenschutz-Center-Verarbeitungen.');
    }
    if (($context->aliases[\OCA\FlzDpa\Vendor\Filzmann\Shared\DemoContent\DemoContentPackInterface::class] ?? null) !== \OCA\FlzDpa\Service\DpaDemoPackService::class)
    {
        throw new RuntimeException('Das Demo-Pack muss als DemoContentPackInterface alias-registriert sein.');
    }
    if (is_file(dirname(__DIR__) . '/resources/privacy-processing.json'))
    {
        throw new RuntimeException('Der DPA-Pilot darf keinen Katalog nicht implementierter Verarbeitungen veröffentlichen.');
    }

    echo "DpaPilotProviderApplicabilityTest: OK\n";
}
