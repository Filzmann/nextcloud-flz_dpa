<?php

declare(strict_types=1);

namespace OCA\FlzDpa\Domain;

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
            SnapshotValidator::keys($values, ['br_hundredths', 'gf_hundredths']);
            if ($values['br_hundredths'] === null && $values['gf_hundredths'] === null)
            {
                throw new InvalidArgumentException('Ein persistierter Monat muss mindestens einen erfassten Wert besitzen.');
            }
            if ($values['br_hundredths'] !== null)
            {
                $hours->recordBrHours($month, SnapshotValidator::integer($values['br_hundredths'], 'br_hundredths'));
            }
            if ($values['gf_hundredths'] !== null)
            {
                $hours->recordGfHours($month, SnapshotValidator::integer($values['gf_hundredths'], 'gf_hundredths'));
            }
        }
        return $hours;
    }

    /** @var array<string, array{br_hundredths: ?int, gf_hundredths: ?int}> */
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

    public function recordBrHours(string $month, int $hundredths): void
    {
        $this->recordHours($month, $hundredths, 'br_hundredths');
    }

    public function recordGfHours(string $month, int $hundredths): void
    {
        $this->recordHours($month, $hundredths, 'gf_hundredths');
    }

    private function recordHours(string $month, int $hundredths, string $source): void
    {
        $this->assertMonth($month);
        if ($hundredths < 0)
        {
            throw new InvalidArgumentException('Stunden dürfen nicht negativ sein.');
        }

        $record = $this->records[$month] ?? [
            'br_hundredths' => null,
            'gf_hundredths' => null,
        ];
        $record[$source] = $hundredths;
        $this->records[$month] = $record;
    }

    private function assertMonth(string $month): void
    {
        if (preg_match('/\A(?!0000)[0-9]{4}-(?:0[1-9]|1[0-2])\z/', $month) !== 1)
        {
            throw new InvalidArgumentException('Ein Monat muss im Format JJJJ-MM angegeben werden.');
        }
    }
}
