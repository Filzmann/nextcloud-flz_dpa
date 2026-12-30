<?php

declare(strict_types=1);

/**
 * Strukturtest für die Migration auf das Kategorie-A-Modul SuiteNavigation
 * aus flz_shared 0.12.0 (orgsuite-SuiteMenuCapability-Consumer-Regel Simon
 * 2026-12-01):
 *
 * Contract: Der app-lokale StandaloneNavigationListener ist eine dünne
 * Subklasse des Vendor-Listeners und konsumiert den öffentlichen
 * SuiteMenuCapability-Vertrag ausschließlich über die öffentliche
 * DI-registrierten nativen CapabilitiesManager OC\CapabilitiesManager (Vendor
 * SuiteMenuReader; NC 35 bietet keine oeffentliche OCP-Reader-Schnittstelle, der
 * NC-Kern injiziert dieselbe Klasse). Server::get und die nicht existente
 * OCP\Capabilities\ICapabilitiesManager duerfen nicht verwendet werden.
 * Ein app-lokaler SuiteMenuGateway existiert nicht.
 *
 * Behavior cases a-j (inkl. menu_apps-Fallback und exaktem Entry-Vergleich)
 * sind in tests/StandaloneNavigationListenerTest.php abgedeckt; diese Datei
 * verifiziert die Wiring-Struktur und Syntax.
 */

echo "SuiteNavigation vendor migration tests for flz_dpa\n";

$root = dirname(__DIR__, 2);
$listenerFile = $root . '/lib/Listener/StandaloneNavigationListener.php';
$listenerContent = file_get_contents($listenerFile);

// The listener must be a thin subclass of the vendor SuiteNavigation listener
$listenerRequired = [
    'extends SuiteStandaloneNavigationListener' => 'Subklasse des Vendor-StandaloneNavigationListener',
    'OCA\\FlzDpa\\Vendor\\Filzmann\\Shared\\SuiteNavigation\\StandaloneNavigationListener' => 'Vendor-Basis-Namespace (flz_shared 0.12.0)',
    'SuiteMenuReader' => 'Konsumiert den Vendor-SuiteMenuReader',
    'OC\\CapabilitiesManager' => 'DI-registrierter nativer CapabilitiesManager (NC 35: keine oeffentliche OCP-Reader-Schnittstelle)',
    'INavigationManager::TYPE_APPS' => 'Korrekte OCP\\INavigationManager-Schnittstelle mit TYPE_APPS',
    "'flz_dpa'" => 'App-ID an den Vendor-Listener',
    'ProductFamily::FAMILY' => 'Produktfamilie aus app-lokaler ProductFamily-Deklaration an den Vendor-Listener',
    'flz_dpa.page.index' => 'Route des Eintrags',
    'DPA-Fallsteuerung' => 'Lokalisierter Name des Eintrags',
    '88' => 'Order constant is preserved',
];
$missing = [];
foreach ($listenerRequired as $element => $description) {
    if (strpos($listenerContent, (string)$element) === false) {
        $missing[] = $description;
    }
}
// NC 35: keine oeffentliche OCP-Reader-Schnittstelle; der Listener nutzt den DI-registrierten OC\CapabilitiesManager. Server::get und OCP\Capabilities\ICapabilitiesManager bleiben verboten.
if (strpos($listenerContent, 'OCP\\Capabilities\\ICapabilitiesManager') !== false
    || strpos($listenerContent, 'Server::get') !== false
    || strpos($listenerContent, 'OCA\\FlzDpa\\Service\\SuiteMenuGateway') !== false
    || strpos($listenerContent, 'OCP\\Navigation\\INavigationManager') !== false) {
    $missing[] = 'Listener darf weder die nicht existente OCP\\Capabilities\\ICapabilitiesManager noch Server::get noch einen SuiteMenuGateway noch OCP\\Navigation\\INavigationManager verwenden; Capability-Vertrag laeuft ueber OC\\CapabilitiesManager';
}
if ($missing !== []) {
    throw new \RuntimeException('Listener-Implementierung fehlt: ' . implode(', ', $missing));
}

// ProductFamily-V1: app-lokale Deklaration der Produktfamilie und Capability-Registrierung
$familyFile = $root . '/lib/ProductFamily/ProductFamily.php';
if (!is_file($familyFile)) {
    throw new \RuntimeException('lib/ProductFamily/ProductFamily.php fehlt (ProductFamily-V1).');
}
$familySource = (string)file_get_contents($familyFile);
if (!str_contains($familySource, "public const FAMILY = 'flz';")) {
    throw new \RuntimeException("ProductFamily.php muss FAMILY = 'flz' deklarieren.");
}
foreach (['NAVIGATION_LABEL', 'ORDER', 'ROUTE', 'MENU'] as $const) {
    if (!str_contains($familySource, 'public const ' . $const . ' =')) {
        throw new \RuntimeException('ProductFamily.php fehlt die Konstante ' . $const . '.');
    }
}
if (!is_file($root . '/lib/Capability/ProductFamilyCapability.php')) {
    throw new \RuntimeException('lib/Capability/ProductFamilyCapability.php fehlt (ProductFamily-V1).');
}
$appSource = (string)file_get_contents($root . '/lib/AppInfo/Application.php');
if (!str_contains($appSource, 'ProductFamilyCapability::class')) {
    throw new \RuntimeException('Application.php muss die ProductFamilyCapability registrieren.');
}

// The app-local SuiteMenuGateway must be gone; the vendor bundle must exist at 0.12.0
if (is_file($root . '/lib/Service/SuiteMenuGateway.php')) {
    throw new \RuntimeException('Ein app-lokaler SuiteMenuGateway darf nicht existieren (Vendor SuiteMenuReader wird genutzt).');
}
$lockFile = $root . '/vendor/flz-shared/flz-shared.lock.json';
if (!is_file($lockFile)) {
    throw new \RuntimeException('Vendor-Bundle vendor/flz-shared fehlt.');
}
$lock = json_decode((string)file_get_contents($lockFile), true, 512, JSON_THROW_ON_ERROR);
if (($lock['packages']['php']['version'] ?? null) !== '0.12.0') {
    throw new \RuntimeException('Vendor-Bundle muss flz_shared PHP-Runtime 0.12.0 sein.');
}
if (($lock['app_id'] ?? null) !== 'flz_dpa'
    || ($lock['app_namespace'] ?? null) !== 'FlzDpa'
    || ($lock['php_namespace'] ?? null) !== 'OCA\\FlzDpa\\Vendor\\Filzmann\\Shared') {
    throw new \RuntimeException('Vendor-Bundle-Lock muss app-id/app-namespace/php_namespace korrekt belegen.');
}
$vendorListener = $root . '/vendor/flz-shared/php/src/SuiteNavigation/StandaloneNavigationListener.php';
$vendorReader = $root . '/vendor/flz-shared/php/src/SuiteNavigation/SuiteMenuReader.php';
foreach ([$vendorListener, $vendorReader] as $file) {
    if (!is_file($file)) {
        throw new \RuntimeException('Vendor-Bundle enthaelt das SuiteNavigation-Modul nicht: ' . $file);
    }
}
// The vendor module must use the correct OCP\INavigationManager interface
$vendorContent = (string)file_get_contents($vendorListener);
if (!str_contains($vendorContent, 'use OCP\\INavigationManager;')
    || str_contains($vendorContent, 'OCP\\Navigation\\INavigationManager')) {
    throw new \RuntimeException('Vendor-StandaloneNavigationListener muss OCP\\INavigationManager (nicht OCP\\Navigation\\INavigationManager) verwenden.');
}

// Wiring: Application lädt den Bundle-Autoloader und registriert den Listener
$application = (string)file_get_contents($root . '/lib/AppInfo/Application.php');
$applicationNormalized = (string)preg_replace('/\s+/', '', $application);
$vendorRequireNormalized = (string)preg_replace('/\s+/', '', "require_once dirname(__DIR__,2).'/vendor/flz-shared/php/vendor/autoload.php'");
if (!str_contains($applicationNormalized, $vendorRequireNormalized)) {
    throw new \RuntimeException('Application.php muss den flz_shared-Bundle-Autoloader im Konstruktor laden.');
}
if (!str_contains($application, 'LoadAdditionalEntriesEvent::class')
    || !str_contains($application, 'StandaloneNavigationListener::class')) {
    throw new \RuntimeException('Standalone-Navigation ist in Application.php nicht registriert.');
}

// Wiring: tests/bootstrap.php registriert den Bundle-Autoloader VOR dem app-lokalen Autoloader
$bootstrap = (string)file_get_contents($root . '/tests/bootstrap.php');
$posBundle = strpos($bootstrap, "vendor/flz-shared/php/vendor/autoload.php");
$posLocal = strpos($bootstrap, 'spl_autoload_register');
if ($posBundle === false || $posLocal === false || $posBundle > $posLocal) {
    throw new \RuntimeException('tests/bootstrap.php muss den Bundle-Autoloader vor dem app-lokalen Autoloader registrieren.');
}

// .gitignore: vendor/* ignoriert, aber vendor/flz-shared/ samt Inhalt negiert
$gitignore = (string)file_get_contents($root . '/.gitignore');
foreach (['/vendor/*', '!/vendor/flz-shared/', '!/vendor/flz-shared/**'] as $line) {
    if (!str_contains($gitignore, $line)) {
        throw new \RuntimeException('.gitignore fehlt die flz-shared-Negation: ' . $line);
    }
}

// Verify syntax
foreach (['lib/Listener/StandaloneNavigationListener.php', 'lib/AppInfo/Application.php'] as $file) {
    $phpCheck = shell_exec('php -l ' . escapeshellarg($root . '/' . $file) . ' 2>&1');
    if (strpos($phpCheck, 'No syntax errors detected') === false) {
        throw new \RuntimeException('Syntax errors in ' . $file . ': ' . $phpCheck);
    }
}

echo "* Listener ist duenne Vendor-Subklasse (flz_shared 0.12.0 SuiteNavigation): PASS\n";
echo "* Capability-Vertrag via DI-registriertem OC\\CapabilitiesManager/SuiteMenuReader (fail-closed), kein Server::get: PASS\n";
echo "* Kein app-lokaler SuiteMenuGateway, Vendor-Bundle 0.12.0 gelockt: PASS\n";
echo "* Wiring (Application-Autoload, bootstrap-Reihenfolge, .gitignore): PASS\n";
echo "* Syntax validation: PASS\n";
echo "\nSuiteNavigation vendor migration tests for flz_dpa completed successfully.\n";
