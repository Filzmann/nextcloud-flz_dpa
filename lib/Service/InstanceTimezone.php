<?php

declare(strict_types=1);

namespace OCA\FlzDpa\Service;

use DateTimeImmutable;
use DateTimeZone;
use DateInvalidTimeZoneException;
use OCP\IConfig;

final class InstanceTimezone
{
    private DateTimeZone $zone;

    public function __construct(IConfig $config)
    {
        $name = $config->getSystemValueString('timezone', 'UTC');
        try
        {
            $this->zone = new DateTimeZone($name !== '' ? $name : 'UTC');
        }
        catch (DateInvalidTimeZoneException)
        {
            // Der verbindliche Plattformvertrag schreibt hier UTC vor.
            $this->zone = new DateTimeZone('UTC');
        }
    }

    public function format(DateTimeImmutable $instant): string
    {
        return $instant->setTimezone($this->zone)->format(DATE_ATOM);
    }

    public function toUtc(DateTimeImmutable $instant): DateTimeImmutable
    {
        return $instant->setTimezone(new DateTimeZone('UTC'));
    }
}
