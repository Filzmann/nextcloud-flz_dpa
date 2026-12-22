<?php

declare(strict_types=1);

namespace OCA\FlzDpa\Domain;

use DomainException;
use InvalidArgumentException;

/**
 * Feldfreigaben ohne Dateninhalt und ohne selbst Akteure zu berechtigen.
 * Der spätere Anwendungsservice bindet Fallzugriff und Partei serverseitig.
 * Private Argumentation kann auch durch eine manipulierte Freigabe nicht
 * für die Arbeitgeberseite oder andere Nicht-BR-Mitglieder sichtbar werden.
 */
final class CaseDisclosure
{
    public function snapshot(): array
    {
        return array_keys($this->releasedFields);
    }

    public static function fromSnapshot(array $state): self
    {
        if (!array_is_list($state))
        {
            throw new InvalidArgumentException('Persistierte Feldfreigaben müssen eine Liste bilden.');
        }
        $disclosure = new self();
        foreach ($state as $identifier)
        {
            $field = CaseField::tryFrom(SnapshotValidator::text($identifier, 'released_field'));
            if ($field === null || self::isNonReleasable($field) || isset($disclosure->releasedFields[$identifier]))
            {
                throw new InvalidArgumentException('Eine persistierte Feldfreigabe ist unbekannt, doppelt oder unzulässig.');
            }
            $disclosure->release($field, DpaParty::BR);
        }
        return $disclosure;
    }

    /** @var array<string, true> */
    private array $releasedFields = [];

    public function canRead(CaseField $field, DpaParty $party): bool
    {
        if ($party === DpaParty::BR)
        {
            return true;
        }
        // Der GF-Ablaufbericht ist parteispezifisch für die GF sichtbar; der
        // BR-Ablaufbericht und interne Argumentation bleiben BR-only.
        if ($field === CaseField::REPORT_GF)
        {
            return $party === DpaParty::GF;
        }
        return !self::isNonReleasable($field) && isset($this->releasedFields[$field->value]);
    }

    /** Felder, die niemals freigegeben und deren Sichtbarkeit nicht umgangen werden darf. */
    private static function isNonReleasable(CaseField $field): bool
    {
        return in_array($field, [CaseField::ARGUMENTATION, CaseField::REPORT_BR, CaseField::REPORT_GF], true);
    }

    public function release(CaseField $field, DpaParty $party): void
    {
        $this->assertBr($party);
        if (self::isNonReleasable($field))
        {
            throw new DomainException('BR-interne Argumentationshinweise und die parteispezifischen Ablaufberichte dürfen nicht freigegeben werden.');
        }
        $this->releasedFields[$field->value] = true;
    }

    public function revoke(CaseField $field, DpaParty $party): void
    {
        $this->assertBr($party);
        unset($this->releasedFields[$field->value]);
    }

    private function assertBr(DpaParty $party): void
    {
        if ($party !== DpaParty::BR)
        {
            throw new DomainException('Nur die BR-Seite darf Fallangaben freigeben oder Freigaben zurücknehmen.');
        }
    }
}
