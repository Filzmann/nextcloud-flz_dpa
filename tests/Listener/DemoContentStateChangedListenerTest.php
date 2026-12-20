<?php

declare(strict_types=1);

namespace {
    require_once dirname(__DIR__) . '/bootstrap.php';
}

namespace OCP\EventDispatcher {
    class Event {}
    interface IEventListener { public function handle(Event $event): void; }
}

namespace OCA\FlzDpa\Tests {
    use OCA\FlzDpa\Vendor\Filzmann\Shared\DemoContent\DemoContentPackInterface;

    final class DpaDemoListenerPack implements DemoContentPackInterface
    {
        /** @var list<bool> */
        public array $setActiveCalls = [];
        public function packId(): string { return 'flz_dpa-demo'; }
        public function install(): array { return []; }
        public function cleanup(): array { return []; }
        public function isActive(): bool { return false; }
        public function setActive(bool $active): void { $this->setActiveCalls[] = $active; }
    }
}

namespace {
    use OCA\FlzDpa\Listener\DemoContentStateChangedListener;
    use OCA\FlzDpa\Tests\DpaDemoListenerPack;
    use OCA\FlzDpa\Vendor\Filzmann\Shared\Event\DemoContentStateChangedEvent;
    use OCP\EventDispatcher\Event;

    /* Invariante (DC-01): Der Listener bildet das gemeinsame
     * DemoContentStateChangedEvent 1:1 auf den app-eigenen Pack-Status ab und
     * reagiert nicht auf fremde Events. */
    $pack = new DpaDemoListenerPack();
    $listener = new DemoContentStateChangedListener($pack);

    $listener->handle(new DemoContentStateChangedEvent(true));
    $listener->handle(new DemoContentStateChangedEvent(false));
    if ($pack->setActiveCalls !== [true, false]) {
        throw new RuntimeException('Der Listener muss den Event-Zustand 1:1 auf setActive() abbilden.');
    }

    $listener->handle(new Event());
    if (count($pack->setActiveCalls) !== 2) {
        throw new RuntimeException('Fremde Events dürfen den Demo-Content-Status nicht verändern.');
    }

    echo "DemoContentStateChangedListenerTest: OK\n";
}
