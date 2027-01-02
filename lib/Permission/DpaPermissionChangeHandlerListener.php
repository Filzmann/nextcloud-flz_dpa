<?php

declare(strict_types=1);

namespace OCA\FlzDpa\Permission;

use OCA\FlzPermissionMatrix\PublicApi\V1\RegisterPermissionChangeHandlersEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;

/** @template-implements IEventListener<RegisterPermissionChangeHandlersEvent> */
final class DpaPermissionChangeHandlerListener implements IEventListener
{
    public function __construct(
        private DpaPermissionChangeHandler $handler,
    )
    {
    }

    public function handle(Event $event): void
    {
        if ($event instanceof RegisterPermissionChangeHandlersEvent)
        {
            $event->register($this->handler);
        }
    }
}
