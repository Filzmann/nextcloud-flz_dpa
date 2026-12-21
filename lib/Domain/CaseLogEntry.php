<?php

declare(strict_types=1);

namespace OCA\FlzDpa\Domain;

use DateTimeImmutable;
use InvalidArgumentException;
use Throwable;

/**
 * Manueller Dokumentationseintrag zu einem Fall (Merkmal „D“), erfasst durch
 * die Einsatzbegleitung: „Einsatz angeboten“, „Vorstellung erfolgt am“ (mit
 * Datum) oder „Ergebnis“ (Team, Vertretung, +-0, Ausschluss) mit optionaler
 * Notiz. Fachliche Werte sind fest kodiert; Freitext bleibt zweckgebunden.
 */
final class CaseLogEntry
{
    public const KIND_OFFER = 'offer';
    public const KIND_PRESENTATION = 'presentation';
    public const KIND_RESULT = 'result';
    public const KINDS = [self::KIND_OFFER, self::KIND_PRESENTATION, self::KIND_RESULT];

    public const RESULT_TEAM = 'team';
    public const RESULT_VERTRETUNG = 'vertretung';
    public const RESULT_PLUS_MINUS_ZERO = 'plus_minus_zero';
    public const RESULT_AUSSCHLUSS = 'ausschluss';
    public const RESULTS = [self::RESULT_TEAM, self::RESULT_VERTRETUNG, self::RESULT_PLUS_MINUS_ZERO, self::RESULT_AUSSCHLUSS];

    private const MAX_NOTE_LENGTH = 2000;

    /**
     * @return array{kind:string,occurred_at:?string,result:?string,note:?string}
     */
    public static function normalize(string $kind, ?string $occurredAt, ?string $result, ?string $note): array
    {
        $kind = trim($kind);
        if (!in_array($kind, self::KINDS, true))
        {
            throw new InvalidArgumentException('Die Eintragsart ist ungültig.');
        }
        $occurredAt = self::normalizeOccurredAt($occurredAt);
        $result = trim((string)$result);
        if ($kind === self::KIND_RESULT)
        {
            if (!in_array($result, self::RESULTS, true))
            {
                throw new InvalidArgumentException('Das Ergebnis ist ungültig.');
            }
        }
        elseif ($result !== '')
        {
            throw new InvalidArgumentException('Nur Ergebnis-Einträge dürfen ein Ergebnis führen.');
        }
        else
        {
            $result = null;
        }
        if ($kind === self::KIND_PRESENTATION && $occurredAt === null)
        {
            throw new InvalidArgumentException('Zur Vorstellung muss ein Datum angegeben werden.');
        }
        $note = trim((string)$note);
        if ($note === '')
        {
            $note = null;
        }
        elseif ((function_exists('mb_strlen') ? mb_strlen($note) : strlen($note)) > self::MAX_NOTE_LENGTH)
        {
            throw new InvalidArgumentException('Die Notiz ist zu lang.');
        }
        return [
            'kind' => $kind,
            'occurred_at' => $occurredAt,
            'result' => $result,
            'note' => $note,
        ];
    }

    private static function normalizeOccurredAt(?string $occurredAt): ?string
    {
        if ($occurredAt === null || trim($occurredAt) === '')
        {
            return null;
        }
        try
        {
            return (new DateTimeImmutable(trim($occurredAt)))->format(DATE_ATOM);
        }
        catch (Throwable)
        {
            throw new InvalidArgumentException('Der Zeitpunkt ist kein gültiger ISO-8601-Wert.');
        }
    }

    /**
     * @param array<string,mixed> $row
     * @return array{id:int,case_id:int,kind:string,occurred_at:?string,result:?string,note:?string,actor_uid:string,created_at:int}
     */
    public static function view(array $row): array
    {
        return [
            'id' => (int)$row['id'],
            'case_id' => (int)$row['case_id'],
            'kind' => (string)$row['kind'],
            'occurred_at' => $row['occurred_at'] !== null ? (string)$row['occurred_at'] : null,
            'result' => $row['result'] !== null ? (string)$row['result'] : null,
            'note' => $row['note'] !== null ? (string)$row['note'] : null,
            'actor_uid' => (string)$row['actor_uid'],
            'created_at' => (int)$row['created_at'],
        ];
    }
}
