<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

use OCA\FlzDpa\Service\InstanceTimezone;
use OCP\IConfig;

/* Invariante: fachliche Darstellung nutzt ausschließlich die native Instanz-
 * Zeitzone; ungültige/leere Werte fallen gemäß Parent-Vertrag auf UTC zurück.
 * Der Test führt den Adapter mit synthetischem IConfig aus, keinen Browser. */
$config = new class implements IConfig
{
    public string $value = 'Europe/Berlin';

    public function getSystemValueString(string $key, string $default = ''): string
    {
        if ($key !== 'timezone' || $default !== 'UTC')
        {
            throw new RuntimeException('Die fachliche Zeitzone muss aus der kanonischen Systemeinstellung stammen.');
        }
        return $this->value;
    }
};
$instant = new DateTimeImmutable('2026-12-31T23:30:00+00:00');
foreach ([
    'Europe/Berlin' => '2027-01-01T00:30:00+01:00',
    'UTC' => '2026-12-31T23:30:00+00:00',
    '' => '2026-12-31T23:30:00+00:00',
    'invalid-zone' => '2026-12-31T23:30:00+00:00',
] as $configured => $expected)
{
    $config->value = $configured;
    $zone = new InstanceTimezone($config);
    if ($zone->format($instant) !== $expected)
    {
        throw new RuntimeException('Die Instanz-Zeitzone wurde nicht korrekt angewendet.');
    }
    if ($zone->toUtc($instant)->format(DATE_ATOM) !== '2026-12-31T23:30:00+00:00')
    {
        throw new RuntimeException('Die interne Zeitnormalisierung darf den Zeitpunkt nicht verändern.');
    }
}

echo "InstanceTimezoneTest: OK\n";
