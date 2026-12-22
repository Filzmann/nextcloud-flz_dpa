<?php

declare(strict_types=1);

namespace OCA\FlzDpa\Listener;

use OCA\FlzDpa\PublicApi\V1\Contract;
use OCA\FlzDpa\Service\SuiteViewProvider;
use OCA\OrgSuite\PublicApi\V1\RegisterSuiteViewProvidersEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IUser;
use Psr\Container\ContainerInterface;

/** @implements IEventListener<RegisterSuiteViewProvidersEvent> */
final class SuiteViewProviderListener implements IEventListener
{
    public function __construct(private ContainerInterface $container)
    {
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof RegisterSuiteViewProvidersEvent || $event->contractVersion() !== '1.0')
        {
            return;
        }

        // Erst die konkrete Abfrage löst die app-eigenen Rechteprüfungen auf.
        $event->register(
            Contract::APP_ID,
            fn(IUser $target, bool $includeControls): array =>
                ($this->container->get(SuiteViewProvider::class))($target, $includeControls),
        );
    }
}
