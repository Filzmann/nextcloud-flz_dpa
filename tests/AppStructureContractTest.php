<?php

declare(strict_types=1);

namespace {
    require_once __DIR__ . '/bootstrap.php';

    $root = dirname(__DIR__);

    // Menü-Verankerung: dynamischer Standalone-Listener (neue Apps ohne LocalBase);
    // keine statische <navigations>-Deklaration (sonst Duplikat zur OrgSuite-FLZ-Liste)
    $info = (string)file_get_contents($root . '/appinfo/info.xml');
    if (str_contains($info, '<navigations>')) {
        throw new RuntimeException('Statische Navigation würde den dynamischen Standalone-Vertrag duplizieren.');
    }
    if (!is_file($root . '/img/app.svg')) {
        throw new RuntimeException('App-Icon fehlt: img/app.svg');
    }
    $application = (string)file_get_contents($root . '/lib/AppInfo/Application.php');
    if (!str_contains($application, 'LoadAdditionalEntriesEvent::class')
        || !str_contains($application, 'StandaloneNavigationListener::class')) {
        throw new RuntimeException('Standalone-Navigation ist in Application.php nicht registriert.');
    }
    if (!is_file($root . '/lib/Listener/StandaloneNavigationListener.php')) {
        throw new RuntimeException('StandaloneNavigationListener fehlt.');
    }
    $routes = require $root . '/appinfo/routes.php';
    $routeNames = array_map(static fn(array $r): string => $r['name'], $routes['routes']);
    if (!in_array('page#index', $routeNames, true)) {
        throw new RuntimeException('Route page#index ist nicht in routes.php registriert.');
    }

    // Aufnahme-Formular (Fall eröffnen) liegt als Overlay-Partial vor und wird verdrahtet
    $overlayPartial = $root . '/templates/partials/frontend/case-open-overlay.php';
    if (!is_file($overlayPartial)) {
        throw new RuntimeException('Overlay-Partial für die Fall-Aufnahme fehlt: templates/partials/frontend/case-open-overlay.php');
    }
    $overlay = (string)file_get_contents($overlayPartial);
    foreach (['id="flz-dpa-case-open-overlay"', 'role="dialog"', 'aria-modal="true"', 'hidden', 'id="flz-dpa-case-open-close"', 'id="flz-dpa-case-open"'] as $needle) {
        if (!str_contains($overlay, $needle)) {
            throw new RuntimeException("Aufnahme-Overlay-Partial muss {$needle} enthalten.");
        }
    }
    // „Beschwerde aufgenommen von" ist das eröffnende BR-Mitglied: vorbefülltes Hidden-Feld.
    foreach (['id="flz-dpa-case-recorded-by" name="recordedBy" type="hidden"', '$_[' . "'currentUserUid'"] as $needle) {
        if (!str_contains($overlay, $needle)) {
            throw new RuntimeException("Aufnahme-Overlay-Partial muss {$needle} enthalten.");
        }
    }
    // Das D-Merkmal wird nicht mehr in der Neuaufnahme gesetzt, sondern als Button im
    // Fall-Detail: Die Aufnahme darf kein D-Checkbox-Feld mehr enthalten.
    if (str_contains($overlay, 'flz-dpa-case-d-marked')) {
        throw new RuntimeException('Aufnahme-Overlay darf kein D-Merkmal-Feld mehr enthalten (Button im Fall-Detail).');
    }
    // AS-Teams als Tag-Feld: Badges sitzen im Eingabefeld, dahinter liegt das Such-Input.
    foreach (['id="flz-dpa-case-groups-field"', 'id="flz-dpa-case-groups-badges"', 'id="flz-dpa-case-groups-search"'] as $needle) {
        if (!str_contains($overlay, $needle)) {
            throw new RuntimeException("Aufnahme-Overlay-Partial muss {$needle} enthalten.");
        }
    }
    // Stichworte als RTE (contenteditable + Hidden-Input), Weiterführungs-Auswahl mit fixiertem Alttext.
    foreach (['id="flz-dpa-case-keywords-rte"', 'data-dpa-rte', 'flz-dpa-case-about-grid', 'flz-dpa-case-keywords-row', 'id="flz-dpa-case-reported" name="reportedAt" type="datetime-local"'] as $needle) {
        if (!str_contains($overlay, $needle)) {
            throw new RuntimeException("Aufnahme-Overlay-Partial muss {$needle} enthalten.");
        }
    }
    // Problemart und Weiterführungs-Auswahl entfallen aus der Neuaufnahme (Weiterführung
    // läuft über die Eintragsart „DPA-Verlängerung“ im Sprechstundenbuch bzw. Button im Fall).
    foreach (['name="problemKind"', 'id="flz-dpa-case-continuation"'] as $needle) {
        if (str_contains($overlay, $needle)) {
            throw new RuntimeException("Aufnahme-Overlay-Partial darf {$needle} nicht mehr enthalten.");
        }
    }
    $pageController = (string)file_get_contents($root . '/lib/Controller/PageController.php');
    if (!str_contains($pageController, "'currentUserUid'")) {
        throw new RuntimeException('PageController muss currentUserUid an das Template liefern.');
    }
    $panel = (string)file_get_contents($root . '/templates/partials/frontend/panel-cases.php');
    if (!str_contains($panel, "require __DIR__ . '/case-open-overlay.php'")) {
        throw new RuntimeException('panel-cases.php muss das Aufnahme-Overlay einbinden.');
    }
    // Fall-Detail als Overlay (Klick auf einen Fall öffnet es, wie im Sprechstundenbuch).
    $detailPartial = $root . '/templates/partials/frontend/case-detail-overlay.php';
    if (!is_file($detailPartial)) {
        throw new RuntimeException('Fall-Detail-Overlay-Partial fehlt: templates/partials/frontend/case-detail-overlay.php');
    }
    $detailOverlay = (string)file_get_contents($detailPartial);
    foreach (['id="flz-dpa-case-detail-overlay"', 'role="dialog"', 'id="flz-dpa-case-detail-close"', 'id="flz-dpa-case-detail-content"'] as $needle) {
        if (!str_contains($detailOverlay, $needle)) {
            throw new RuntimeException("Fall-Detail-Overlay-Partial muss {$needle} enthalten.");
        }
    }
    if (!str_contains($panel, "require __DIR__ . '/case-detail-overlay.php'")) {
        throw new RuntimeException('panel-cases.php muss das Fall-Detail-Overlay einbinden.');
    }
    if (!str_contains($panel, 'id="flz-dpa-case-open-trigger"')) {
        throw new RuntimeException('panel-cases.php braucht den Auslöser-Button für das Aufnahme-Overlay.');
    }
    $index = (string)file_get_contents($root . '/templates/index.php');
    if (strpos($index, "script('flz_dpa','shared/overlay')") === false
        || strpos($index, "script('flz_dpa','shared/overlay')") > strpos($index, "script('flz_dpa','cases')")) {
        throw new RuntimeException('js/shared/overlay.js muss vor js/cases.js in templates/index.php geladen werden.');
    }

    // Background-Jobs werden auf NC 35 ausschließlich über info.xml deklariert;
    // IRegistrationContext::registerBackgroundJob() existiert nicht mehr.
    if (!str_contains($info, '<background-jobs><job>OCA\\FlzDpa\\BackgroundJob\\DpaRetentionJob</job><job>OCA\\FlzDpa\\BackgroundJob\\DpaAutoPauseJob</job></background-jobs>')) {
        throw new RuntimeException('DpaRetentionJob und DpaAutoPauseJob müssen in info.xml unter <background-jobs> deklariert sein.');
    }
    if (str_contains($application, 'registerBackgroundJob')) {
        throw new RuntimeException('registerBackgroundJob() existiert in NC 35 nicht mehr; Application.php darf sie nicht aufrufen.');
    }

    // Guard: neue Apps dürfen LocalBase nicht nutzen (Umstellung auf flz_shared/flz_organization)
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/lib', FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) {
        if ($file->getExtension() !== 'php') continue;
        if (str_contains((string)file_get_contents($file->getPathname()), 'OCA\\LocalBase')) {
            throw new RuntimeException('LocalBase-Referenz in lib/ verboten: ' . $file->getPathname());
        }
    }
    foreach (['appinfo/info.xml', 'appinfo/routes.php'] as $meta) {
        if (str_contains((string)file_get_contents($root . '/' . $meta), 'localbase')) {
            throw new RuntimeException('LocalBase-Referenz in ' . $meta . ' verboten.');
        }
    }

    echo "AppStructureContractTest: OK\n";
}
