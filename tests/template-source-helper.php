<?php

declare(strict_types=1);

/**
 * Vollstaendiger Template-Quelltext der App in Render-Reihenfolge
 * (index.php mit per require eingebundenen Partials).
 */
function flzdpa_template_source(string $appRoot): string
{
    $dir = $appRoot . '/templates';
    $src = (string)file_get_contents($dir . '/index.php');
    return (string)preg_replace_callback(
        "/require __DIR__ \. '(\/partials\/[^']+\.php)';/",
        static function (array $m) use ($dir): string {
            return (string)file_get_contents($dir . $m[1]);
        },
        $src
    );
}
