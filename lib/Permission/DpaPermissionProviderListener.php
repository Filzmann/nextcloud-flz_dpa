<?php

declare(strict_types=1);

namespace OCA\FlzDpa\Permission;

use OCA\FlzPermissionMatrix\PublicApi\V1\RegisterPermissionProvidersEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;

final class DpaPermissionProviderListener implements IEventListener
{
    public function __construct(
        private readonly DpaPermissionProvider $provider,
    )
    {
    }

    public function handle(Event $event): void
    {
        if ($event instanceof RegisterPermissionProvidersEvent)
        {
            $event->register($this->provider);
        }
    }
}
