<?php

declare(strict_types=1);

$root = dirname(__DIR__, 2);
$catalogs = [];
// First check required English catalogs (en/en_GB gate)
foreach (['en', 'en_GB'] as $locale) {
    $file = "{$root}/l10n/{$locale}.json";
    if (!is_file($file)) {
        throw new RuntimeException("L10N-Katalog fehlt: l10n/{$locale}.json");
    }
    $decoded = json_decode((string)file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
    $catalogs[$locale] = $decoded['translations'] ?? [];
}

// Also check German source-language catalogs exist (de/de_DE)
foreach (['de', 'de_DE'] as $locale) {
    $file = "{$root}/l10n/{$locale}.json";
    if (!is_file($file)) {
        throw new RuntimeException("German source-language L10N catalog missing: l10n/{$locale}.json");
    }
    $decoded = json_decode((string)file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
    $catalogs[$locale] = $decoded['translations'] ?? [];
}

$keys = [];
$collect = static function (string $source, string $file, string $pattern) use (&$keys): void {
    if (preg_match_all($pattern, $source, $matches) === false) {
        throw new RuntimeException("L10N-Quelltexte konnten nicht gelesen werden: {$file}");
    }
    foreach ($matches[1] as $key) {
        $keys[$key] = $file;
    }
};

foreach (glob("{$root}/templates/*.php") ?: [] as $file) {
    $collect((string)file_get_contents($file), $file, '/\$l->t\(\'([^\']+)\'/');
}
foreach (glob("{$root}/lib/*/*.php") ?: [] as $file) {
    $collect((string)file_get_contents($file), $file, '/->t\(\'([^\']+)\'/');
}
foreach (glob("{$root}/js/*.js") ?: [] as $file) {
    if (basename($file) === 'l10n.js') {
        continue;
    }
    $collect((string)file_get_contents($file), $file, '/\bl10n\.t\(\'([^\']+)\'/');
}
$info = (string)file_get_contents("{$root}/appinfo/info.xml");
foreach (['name', 'summary', 'description'] as $tag) {
    if (preg_match('/<' . $tag . '>([^<]+)<\/' . $tag . '>/', $info, $m) === 1) {
        $keys[$m[1]] = 'appinfo/info.xml';
    }
}

if ($keys === []) {
    throw new RuntimeException('Keine L10N-Quelltexte gefunden — die t()-Markierung fehlt vollständig.');
}
foreach ($catalogs as $locale => $translations) {
    foreach ($keys as $key => $file) {
        if (!array_key_exists($key, $translations)) {
            throw new RuntimeException("L10N-Schlüssel fehlt in {$locale} ({$file}): {$key}");
        }
    }
}

echo 'L10nCatalogContractTest: OK (' . count($keys) . " keys)\n";
