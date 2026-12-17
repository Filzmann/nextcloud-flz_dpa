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

        public function registerEventListener(string $event, string $listener): void
        {
            $this->listeners[$event][] = $listener;
        }

        public function registerService(string $service, callable $factory): void
        {
            $this->services[$service] = $factory;
        }
    };
    (new Application())->register($context);
    if ($context->listeners !== [LoadAdditionalEntriesEvent::class => [StandaloneNavigationListener::class]])
    {
        throw new RuntimeException('Der DPA-Pilot darf nur Navigation registrieren, keine fremden Datenschutz-Center-Verarbeitungen.');
    }
    if (is_file(dirname(__DIR__) . '/resources/privacy-processing.json'))
    {
        throw new RuntimeException('Der DPA-Pilot darf keinen Katalog nicht implementierter Verarbeitungen veröffentlichen.');
    }

    echo "DpaPilotProviderApplicabilityTest: OK\n";
}
