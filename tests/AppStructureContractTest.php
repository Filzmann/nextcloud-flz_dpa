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

    // Background-Jobs werden auf NC 35 ausschließlich über info.xml deklariert;
    // IRegistrationContext::registerBackgroundJob() existiert nicht mehr.
    if (!str_contains($info, '<background-jobs><job>OCA\\FlzDpa\\BackgroundJob\\DpaRetentionJob</job></background-jobs>')) {
        throw new RuntimeException('DpaRetentionJob muss in info.xml unter <background-jobs> deklariert sein.');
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
