<?php

declare(strict_types=1);

namespace OCA\FlzPermissionMatrix\PublicApi\V1;

use OCP\EventDispatcher\Event;
use Throwable;

final class RegisterPermissionChangeHandlersEvent extends Event {
    public const CONTRACT_VERSION = '1.0';

    /** @var array<string, PermissionChangeHandler> */
    private array $handlers = [];
    /** @var array<string, string> */
    private array $registrationFailures = [];

    public function register(PermissionChangeHandler $handler): void {
        try {
            $descriptor = $handler->descriptor();
            $appId = $descriptor->appId();
            if (
                $descriptor->contractVersion() !== self::CONTRACT_VERSION
                || !in_array('right-change', $descriptor->capabilities(), true)
                || isset($this->handlers[$appId])
                || isset($this->registrationFailures[$appId])
            ) {
                $this->registrationFailures[$appId] = 'Handler incompatible.';
                unset($this->handlers[$appId]);
                return;
            }
            $this->handlers[$appId] = $handler;
        } catch (Throwable) {
            $this->registrationFailures[$handler::class] = 'Handler incompatible.';
        }
    }

    /** @return array<string, PermissionChangeHandler> */
    public function handlers(): array { return $this->handlers; }
    /** @return array<string, string> */
    public function registrationFailures(): array { return $this->registrationFailures; }
}
