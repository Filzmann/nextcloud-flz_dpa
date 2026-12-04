<?php

declare(strict_types=1);

namespace OCP\EventDispatcher {
	class Event {}
	interface IEventListener { public function handle(Event $event): void; }
}

namespace OCP\Navigation\Events {
	class LoadAdditionalEntriesEvent extends \OCP\EventDispatcher\Event {}
}

namespace OCP\App {
	interface IAppManager {
		public function isEnabledForUser(string $appId, ?\OCP\IUser $user = null): bool;
	}
}

namespace OC {
	class CapabilitiesManager {
		public function registerCapability(callable $callable): void {}
		public function getCapabilities(bool $public = false, bool $initialState = false): array { return []; }
	}
}

namespace OCP {
	// Korrekte NC-Schnittstelle: OCP\INavigationManager (nicht die Interface-Variante im OCP\Navigation-Namespace).
	interface INavigationManager {
		public const TYPE_APPS = 'link';
		public function add(callable $entry): void;
	}
	interface IUser {}
	interface IUserSession { public function getUser(): ?IUser; }
	interface IURLGenerator {
		public function linkToRoute(string $routeName, array $arguments = []): string;
		public function imagePath(string $appName, string $file): string;
	}
	interface IL10N {
		public function t(string $text, array $parameters = []): string;
	}
}

namespace {
	use OCA\FlzDpa\Listener\StandaloneNavigationListener;
	use OCP\App\IAppManager;
	use OC\CapabilitiesManager;
	use OCP\EventDispatcher\Event;
	use OCP\IL10N;
	use OCP\INavigationManager;
	use OCP\IURLGenerator;
	use OCP\IUser;
	use OCP\IUserSession;
	use OCP\Navigation\Events\LoadAdditionalEntriesEvent;

	require_once __DIR__ . '/bootstrap.php';

	// Test fixtures
	$user = new class implements IUser {};
	$session = new class($user) implements IUserSession {
		public function __construct(private IUser $user) {}
		public function getUser(): ?IUser { return $this->user; }
	};
	$noSession = new class implements IUserSession {
		public function getUser(): ?IUser { return null; }
	};
	$url = new class implements IURLGenerator {
		public function linkToRoute(string $routeName, array $arguments = []): string { return $routeName; }
		public function imagePath(string $appName, string $file): string { return "$appName/$file"; }
	};
	$l10n = new class implements IL10N {
		public function t(string $text, array $parameters = []): string {
			return $text;
		}
	};

	/**
	 * Helper to create an app manager mock
	 */
	function createAppManager(bool $orgsuiteEnabled): IAppManager {
		return new class($orgsuiteEnabled) implements IAppManager {
			public function __construct(private bool $enabled) {}
			public function isEnabledForUser(string $appId, ?IUser $user = null): bool {
				return $this->enabled && $appId === 'orgsuite';
			}
		};
	}

	/**
	 * Helper to create a capabilities manager mock (optionally throwing)
	 */
	function createCapabilitiesManager(array $capabilities, bool $throws = false): CapabilitiesManager {
		return new class($capabilities, $throws) extends CapabilitiesManager {
			public function __construct(private array $capabilities, private bool $throws) {}
			public function registerCapability(callable $callable): void {}
			public function getCapabilities(bool $public = false, bool $initialState = false): array {
				if ($this->throws) { throw new \RuntimeException('capabilities broken'); }
				return $this->capabilities;
			}
		};
	}

	/**
	 * Helper to create a navigation manager mock
	 */
	function createNavigationManager(): INavigationManager {
		return new class implements INavigationManager {
			public array $entries = [];
			public function add(callable $entry): void {
				$this->entries[] = $entry;
			}
		};
	}

	/**
	 * Assert that navigation has expected entries
	 */
	function assertNavigationCount(INavigationManager $nav, int $expectedCount, string $testName): void {
		if (count($nav->entries) !== $expectedCount) {
			throw new RuntimeException("$testName: Expected $expectedCount entries, got " . count($nav->entries));
		}
	}

	/**
	 * Assert navigation entry details
	 */
	function assertNavigationEntry(INavigationManager $nav, int $index, array $expected, string $testName): void {
		if (!isset($nav->entries[$index])) {
			throw new RuntimeException("$testName: Entry at index $index not found");
		}
		$entry = ($nav->entries[$index])();
		foreach ($expected as $key => $value) {
			if (($entry[$key] ?? null) !== $value) {
				throw new RuntimeException("$testName: Entry[$key] expected '" . var_export($value, true) . "', got '" . var_export($entry[$key] ?? null, true) . "'");
			}
		}
	}

	/** Exakt bisheriger Navigationseintrag der App. */
	$expectedEntry = [
		'id' => 'flz_dpa',
		'type' => 'link',
		'app' => 'flz_dpa',
		'href' => 'flz_dpa.page.index',
		'icon' => 'flz_dpa/app.svg',
		'name' => 'DPA-Fallsteuerung',
		'order' => 88,
	];

	// Fremdes Event wird ignoriert.
	$nav = createNavigationManager();
	$listener = new StandaloneNavigationListener($session, createAppManager(false), $nav, createCapabilitiesManager([]), $url, $l10n);
	$listener->handle(new Event());
	assertNavigationCount($nav, 0, 'Test (0) fremdes Event');

	// Kein eingeloggter Nutzer: keine Navigation.
	$nav = createNavigationManager();
	$listener = new StandaloneNavigationListener($noSession, createAppManager(false), $nav, createCapabilitiesManager([]), $url, $l10n);
	$listener->handle(new LoadAdditionalEntriesEvent());
	assertNavigationCount($nav, 0, 'Test (0b) ohne Session');

	// Test case (a): orgsuite disabled -> own entry registered (existing behavior)
	$nav_a = createNavigationManager();
	$listener_a = new StandaloneNavigationListener($session, createAppManager(false), $nav_a, createCapabilitiesManager([]), $url, $l10n);
	$listener_a->handle(new LoadAdditionalEntriesEvent());
	assertNavigationCount($nav_a, 1, 'Test (a)');
	assertNavigationEntry($nav_a, 0, $expectedEntry, 'Test (a)');

	// Test case (b): orgsuite enabled + capability menu_enabled=true -> NO own entry
	$nav_b = createNavigationManager();
	$listener_b = new StandaloneNavigationListener($session, createAppManager(true), $nav_b, createCapabilitiesManager(['orgsuite' => ['menu_enabled' => true]]), $url, $l10n);
	$listener_b->handle(new LoadAdditionalEntriesEvent());
	assertNavigationCount($nav_b, 0, 'Test (b)');

	// Test case (c): orgsuite enabled + capability menu_enabled=false -> own entry registered
	$nav_c = createNavigationManager();
	$listener_c = new StandaloneNavigationListener($session, createAppManager(true), $nav_c, createCapabilitiesManager(['orgsuite' => ['menu_enabled' => false]]), $url, $l10n);
	$listener_c->handle(new LoadAdditionalEntriesEvent());
	assertNavigationCount($nav_c, 1, 'Test (c)');
	assertNavigationEntry($nav_c, 0, $expectedEntry, 'Test (c)');

	// Test case (d): orgsuite enabled + Capability-Zugriff wirft -> NO own entry (defensive default)
	$nav_d = createNavigationManager();
	$listener_d = new StandaloneNavigationListener($session, createAppManager(true), $nav_d, createCapabilitiesManager([], throws: true), $url, $l10n);
	$listener_d->handle(new LoadAdditionalEntriesEvent());
	assertNavigationCount($nav_d, 0, 'Test (d)');

	// Test case (d2): orgsuite enabled + Capability fehlt komplett -> NO own entry
	$nav_d2 = createNavigationManager();
	$listener_d2 = new StandaloneNavigationListener($session, createAppManager(true), $nav_d2, createCapabilitiesManager([]), $url, $l10n);
	$listener_d2->handle(new LoadAdditionalEntriesEvent());
	assertNavigationCount($nav_d2, 0, 'Test (d2)');

	// Test case (e): orgsuite enabled + menu_enabled=true + menu_apps enthaelt flz_dpa -> NO own entry
	$nav_e = createNavigationManager();
	$listener_e = new StandaloneNavigationListener($session, createAppManager(true), $nav_e, createCapabilitiesManager(['orgsuite' => ['menu_enabled' => true, 'menu_apps' => ['flz' => ['flzcalendar', 'flz_dpa'], 'br' => ['brtop']]]]), $url, $l10n);
	$listener_e->handle(new LoadAdditionalEntriesEvent());
	assertNavigationCount($nav_e, 0, 'Test (e)');

	// Test case (f): orgsuite enabled + menu_enabled=true + menu_apps ohne flz_dpa -> eigener Eintrag (Fallback gegen stilles Verschwinden, SuiteMenu-Vertrag 2026-12-01)
	$nav_f = createNavigationManager();
	$listener_f = new StandaloneNavigationListener($session, createAppManager(true), $nav_f, createCapabilitiesManager(['orgsuite' => ['menu_enabled' => true, 'menu_apps' => ['flz' => ['flzcalendar', 'flzplaner'], 'br' => ['brtop']]]]), $url, $l10n);
	$listener_f->handle(new LoadAdditionalEntriesEvent());
	assertNavigationCount($nav_f, 1, 'Test (f)');
	assertNavigationEntry($nav_f, 0, $expectedEntry, 'Test (f)');

	// Test case (g): orgsuite enabled + menu_enabled=true + menu_apps fehlt (alte OrgSuite) -> NO own entry (Abwaertskompatibilitaet)
	$nav_g = createNavigationManager();
	$listener_g = new StandaloneNavigationListener($session, createAppManager(true), $nav_g, createCapabilitiesManager(['orgsuite' => ['menu_enabled' => true]]), $url, $l10n);
	$listener_g->handle(new LoadAdditionalEntriesEvent());
	assertNavigationCount($nav_g, 0, 'Test (g)');

	// Test case (h): menu_enabled ist kein bool -> ungueltige Capability, kein eigener Eintrag
	$nav_h = createNavigationManager();
	$listener_h = new StandaloneNavigationListener($session, createAppManager(true), $nav_h, createCapabilitiesManager(['orgsuite' => ['menu_enabled' => 'yes', 'menu_apps' => ['flz' => []]]]), $url, $l10n);
	$listener_h->handle(new LoadAdditionalEntriesEvent());
	assertNavigationCount($nav_h, 0, 'Test (h)');

	// Test case (i): null CapabilitiesManager (Fallback-Reader) + orgsuite disabled -> eigener Eintrag
	$nav_i = createNavigationManager();
	$listener_i = new StandaloneNavigationListener($session, createAppManager(false), $nav_i, null, $url, $l10n);
	$listener_i->handle(new LoadAdditionalEntriesEvent());
	assertNavigationCount($nav_i, 1, 'Test (i)');
	assertNavigationEntry($nav_i, 0, $expectedEntry, 'Test (i)');

	// Test case (j): null CapabilitiesManager (Fallback-Reader) + orgsuite enabled -> kein eigener Eintrag
	$nav_j = createNavigationManager();
	$listener_j = new StandaloneNavigationListener($session, createAppManager(true), $nav_j, null, $url, $l10n);
	$listener_j->handle(new LoadAdditionalEntriesEvent());
	assertNavigationCount($nav_j, 0, 'Test (j)');

	// Typ-Check: TYPE_APPS muss dem NC-Kern entsprechen ('link').
	if (INavigationManager::TYPE_APPS !== 'link') {
		throw new RuntimeException('OCP\\INavigationManager::TYPE_APPS muss "link" sein.');
	}

	echo "StandaloneNavigationListener tests passed\n";
}
