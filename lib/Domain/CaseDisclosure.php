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
            if ($field === null || $field === CaseField::ARGUMENTATION || isset($disclosure->releasedFields[$identifier]))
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
        return $field !== CaseField::ARGUMENTATION && isset($this->releasedFields[$field->value]);
    }

    public function release(CaseField $field, DpaParty $party): void
    {
        $this->assertBr($party);
        if ($field === CaseField::ARGUMENTATION)
        {
            throw new DomainException('BR-interne Argumentationshinweise dürfen nicht freigegeben werden.');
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
