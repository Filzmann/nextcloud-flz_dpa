<?php

declare(strict_types=1);

namespace OCA\FlzDpa\Domain;

use DateTimeImmutable;
use DateTimeInterface;
use InvalidArgumentException;

/**
 * Monatswerte in Hundertstelstunden ohne Rundung oder implizite Übernahme.
 * Dies ist keine Berechtigungsprüfung; ein Anwendungsservice muss Akteur,
 * Fallzugriff und die Befugnis zum jeweiligen Wert vor dem Aufruf prüfen.
 */
final class CaseMonthlyHours
{
    public function snapshot(): array
    {
        return $this->records;
    }

    public static function fromSnapshot(array $state): self
    {
        $hours = new self();
        foreach ($state as $month => $values)
        {
            if (!is_string($month))
            {
                throw new InvalidArgumentException('Ein persistierter Monat besitzt keine gültige Kennung.');
            }
            $values = SnapshotValidator::array($values, 'monthly_hours');
            // Ermittlungszeitpunkte sind additiv: Legacy-Snapshots ohne diese Schlüssel bleiben gültig.
            $known = ['br_hundredths', 'gf_hundredths', 'br_determined_at', 'gf_determined_at'];
            if (array_diff(array_keys($values), $known) !== [])
            {
                throw new InvalidArgumentException('Der persistente Fallzustand besitzt unerwartete oder fehlende Felder.');
            }
            foreach ($known as $key)
            {
                $values[$key] = $values[$key] ?? null;
            }
            if ($values['br_hundredths'] === null && $values['gf_hundredths'] === null)
            {
                throw new InvalidArgumentException('Ein persistierter Monat muss mindestens einen erfassten Wert besitzen.');
            }
            if ($values['br_hundredths'] !== null)
            {
                $hours->recordBrHours($month, SnapshotValidator::integer($values['br_hundredths'], 'br_hundredths'), self::optionalTimestamp($values['br_determined_at'], 'br_determined_at'));
            }
            if ($values['gf_hundredths'] !== null)
            {
                $hours->recordGfHours($month, SnapshotValidator::integer($values['gf_hundredths'], 'gf_hundredths'), self::optionalTimestamp($values['gf_determined_at'], 'gf_determined_at'));
            }
        }
        return $hours;
    }

    /** @var array<string, array{br_hundredths: ?int, gf_hundredths: ?int, br_determined_at: ?string, gf_determined_at: ?string}> */
    private array $records = [];

    public function months(): array
    {
        $months = array_keys($this->records);
        sort($months, SORT_STRING);
        return $months;
    }

    public function forMonth(string $month): ?array
    {
        $this->assertMonth($month);
        return $this->records[$month] ?? null;
    }

    public function recordBrHours(string $month, int $hundredths, ?string $determinedAt = null): void
    {
        $this->recordHours($month, $hundredths, 'br_hundredths', $determinedAt, 'br_determined_at');
    }

    public function recordGfHours(string $month, int $hundredths, ?string $determinedAt = null): void
    {
        $this->recordHours($month, $hundredths, 'gf_hundredths', $determinedAt, 'gf_determined_at');
    }

    private function recordHours(string $month, int $hundredths, string $source, ?string $determinedAt, string $determinedSource): void
    {
        $this->assertMonth($month);
        if ($hundredths < 0)
        {
            throw new InvalidArgumentException('Stunden dürfen nicht negativ sein.');
        }

        $record = $this->records[$month] ?? [
            'br_hundredths' => null,
            'gf_hundredths' => null,
            'br_determined_at' => null,
            'gf_determined_at' => null,
        ];
        $record[$source] = $hundredths;
        $record[$determinedSource] = self::normalizeTimestamp($determinedAt);
        $this->records[$month] = $record;
    }

    private static function optionalTimestamp(mixed $value, string $key): ?string
    {
        if ($value === null)
        {
            return null;
        }
        if (!is_string($value))
        {
            throw new InvalidArgumentException('Der Ermittlungszeitpunkt muss als ISO-8601-Text übergeben werden: ' . $key);
        }
        return self::normalizeTimestamp($value);
    }

    private static function normalizeTimestamp(?string $value): ?string
    {
        if ($value === null || $value === '')
        {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat(DateTimeInterface::ATOM, $value);
        if ($date === false)
        {
            $date = DateTimeImmutable::createFromFormat('Y-m-d\\TH:i', $value);
        }
        if ($date === false)
        {
            throw new InvalidArgumentException('Der Ermittlungszeitpunkt muss ein gültiges ISO-8601-Datum sein.');
        }
        return $date->format(DateTimeInterface::ATOM);
    }

    private function assertMonth(string $month): void
    {
        if (preg_match('/\A(?!0000)[0-9]{4}-(?:0[1-9]|1[0-2])\z/', $month) !== 1)
        {
            throw new InvalidArgumentException('Ein Monat muss im Format JJJJ-MM angegeben werden.');
        }
    }
}
