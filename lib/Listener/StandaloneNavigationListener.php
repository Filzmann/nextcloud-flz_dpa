<?php

declare(strict_types=1);

namespace OCA\FlzDpa\Listener;

use OCA\FlzDpa\Vendor\Filzmann\Shared\SuiteNavigation\StandaloneNavigationListener as SuiteStandaloneNavigationListener;
use OCA\FlzDpa\Vendor\Filzmann\Shared\SuiteNavigation\SuiteMenuReader;
use OCP\App\IAppManager;
use OCP\Capabilities\ICapabilitiesManager;
use OCP\EventDispatcher\IEventListener;
use OCP\IL10N;
use OCP\INavigationManager;
use OCP\IURLGenerator;
use OCP\IUserSession;
use OCP\Navigation\Events\LoadAdditionalEntriesEvent;

/**
 * Dünne app-spezifische Subklasse des Kategorie-A-Moduls SuiteNavigation aus
 * dem gebündelten flz_shared 0.5.0 (Vendor-Autoloader). Die Consumer-Regel
 * des öffentlichen orgsuite-SuiteMenuCapability-Vertrags (Fallback-Regel
 * Simon 2026-12-01) liegt zentral im Vendor-Modul: eigener Hauptnavigationseintrag
 * nur, wenn orgsuite nicht aktiviert ist, das Suite-Menü deaktiviert ist
 * (menu_enabled === false) oder die eigene App-ID fehlt in menu_apps der
 * eigenen Suite. Der Capability-Vertrag wird ausschließlich über die
 * öffentliche OCP-Capabilities-API (Vendor SuiteMenuReader auf
 * ICapabilitiesManager) gelesen. App-lokal bleiben nur App-ID, Suite und
 * der Eintrag selbst. Navigation erteilt keine Rechte.
 *
 * @template-implements IEventListener<LoadAdditionalEntriesEvent>
 */
final class StandaloneNavigationListener extends SuiteStandaloneNavigationListener {
    private const APP_ID = 'flz_dpa';
    private const SUITE = 'flz';
    private const ORDER = 88;

    public function __construct(
        IUserSession $userSession,
        IAppManager $appManager,
        INavigationManager $navigation,
        ?ICapabilitiesManager $capabilities,
        private IURLGenerator $url,
        private IL10N $l10n,
    ) {
        parent::__construct(
            $userSession,
            $appManager,
            $navigation,
            new SuiteMenuReader($capabilities ?? self::emptyCapabilitiesManager()),
            self::APP_ID,
            self::SUITE,
            fn (): array => [
                'id' => self::APP_ID,
                'type' => INavigationManager::TYPE_APPS,
                'app' => self::APP_ID,
                'href' => $this->url->linkToRoute('flz_dpa.page.index'),
                'icon' => $this->url->imagePath(self::APP_ID, 'app.svg'),
                'name' => $this->l10n->t('DPA-Fallsteuerung'),
                'order' => self::ORDER,
            ],
        );
    }

    /**
     * Fallback ohne auflösbarem CapabilitiesManager: leere Capabilities, damit
     * SuiteMenuReader null liefert (bisheriges defensives Verhalten bei
     * fehlerhafter Capability: kein eigener Eintrag bei aktiver OrgSuite).
     */
    private static function emptyCapabilitiesManager(): ICapabilitiesManager {
        return new class implements ICapabilitiesManager {
            public function registerCapability(callable $callable): void {}
            public function getCapabilities(): array {
                return [];
            }
        };
    }
}
