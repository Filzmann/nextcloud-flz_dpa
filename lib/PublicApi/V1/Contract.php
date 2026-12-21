<?php

declare(strict_types=1);

namespace OCA\FlzDpa\PublicApi\V1;

/**
 * Öffentlicher V1-Vertrag dieser App (FR-02): zentrale Versionshandshake-
 * Klasse für alle öffentlichen V1-Grenzen der App (z. B. die
 * ProductFamilyCapability). Consumer prüfen zuerst die native App-Aktivierung,
 * dann class_exists(Contract::class), dann Contract::supports(<version>);
 * eine nicht unterstützte Version ist fail-closed (leere/UNKNOWN-Ergebnisse,
 * keine Rechte, keine Fallback-Daten). Änderungen am Vertrag sind additiv:
 * bestehende Felder und Methoden bleiben erhalten.
 */
final class Contract {
    public const APP_ID = 'flz_dpa';
    public const VERSION = '1.0';

    public static function supports(string $requestedVersion): bool {
        return $requestedVersion === self::VERSION;
    }
}
