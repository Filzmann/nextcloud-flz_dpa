<?php

declare(strict_types=1);

namespace OCA\FlzDpa\Domain;

use DateTimeImmutable;
use InvalidArgumentException;

/** Validiert ausschließlich die app-eigene persistente Repräsentation. */
final class SnapshotValidator
{
    public static function keys(array $state, array $expected): void
    {
        $actual = array_keys($state);
        sort($actual);
        sort($expected);
        if ($actual !== $expected)
        {
            throw new InvalidArgumentException('Der persistente Fallzustand besitzt unerwartete oder fehlende Felder.');
        }
    }

    public static function text(mixed $value, string $field): string
    {
        if (!is_string($value) || trim($value) === '' || preg_match('//u', $value) !== 1)
        {
            throw new InvalidArgumentException('Ungültiger Text im Zustandsfeld ' . $field . '.');
        }
        return $value;
    }

    public static function integer(mixed $value, string $field, int $minimum = 0): int
    {
        if (!is_int($value) || $value < $minimum)
        {
            throw new InvalidArgumentException('Ungültige Ganzzahl im Zustandsfeld ' . $field . '.');
        }
        return $value;
    }

    public static function boolean(mixed $value, string $field): bool
    {
        if (!is_bool($value))
        {
            throw new InvalidArgumentException('Ungültiger Wahrheitswert im Zustandsfeld ' . $field . '.');
        }
        return $value;
    }

    public static function array(mixed $value, string $field): array
    {
        if (!is_array($value))
        {
            throw new InvalidArgumentException('Ungültige Struktur im Zustandsfeld ' . $field . '.');
        }
        return $value;
    }

    /** @return list<string> nicht-leere, deduplizierte Texte */
    public static function stringList(mixed $value, string $field): array
    {
        if (!is_array($value) || array_is_list($value) === false || $value === [])
        {
            throw new InvalidArgumentException('Ungültige Textliste im Zustandsfeld ' . $field . '.');
        }
        $out = [];
        foreach ($value as $item)
        {
            if (!is_string($item) || trim($item) === '' || preg_match('//u', $item) !== 1)
            {
                throw new InvalidArgumentException('Ungültiger Text in der Liste ' . $field . '.');
            }
            $out[] = trim($item);
        }
        return array_values(array_unique($out));
    }

    public static function instant(mixed $value, string $field): ?DateTimeImmutable
    {
        if ($value === null)
        {
            return null;
        }
        if (!is_string($value) || preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}\.[0-9]{6}[+-][0-9]{2}:[0-9]{2}\z/', $value) !== 1)
        {
            throw new InvalidArgumentException('Ungültiger Zeitpunkt im Zustandsfeld ' . $field . '.');
        }
        $instant = DateTimeImmutable::createFromFormat('Y-m-d\TH:i:s.uP', $value);
        if ($instant === false || $instant->format('Y-m-d\TH:i:s.uP') !== $value)
        {
            throw new InvalidArgumentException('Ungültiger Zeitpunkt im Zustandsfeld ' . $field . '.');
        }
        return $instant;
    }
}
