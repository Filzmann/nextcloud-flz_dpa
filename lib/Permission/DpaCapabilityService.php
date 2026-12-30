<?php

declare(strict_types=1);

namespace OCA\FlzDpa\Permission;

use DomainException;
use OCA\FlzDpa\Domain\CaseFile;
use OCA\FlzDpa\Domain\DpaActor;
use OCA\FlzDpa\Domain\DpaParty;

/**
 * Serverseitige Durchsetzung der DPA-Capabilities: jede Capability aus
 * DpaCapability wird hier gegen die Fallpartei (DpaRoleResolver) und den
 * objektbezogenen Fallbezug (eigener Fall / zugeordnete EB) geprüft.
 * Deny by default; unbekannte Capabilities sind immer verweigert.
 */
final class DpaCapabilityService
{
    public function can(string $capability, DpaActor $actor, ?CaseFile $case = null): bool
    {
        return match ($capability) {
            DpaCapability::CASE_LIST,
            DpaCapability::CASE_CREATE,
            DpaCapability::CASE_MANAGE_WRITE,
            DpaCapability::CASE_MANAGE_EXECUTE,
            DpaCapability::CASE_MANAGE_DELETE,
            DpaCapability::RECORD_BR_HOURS => $actor->party === DpaParty::BR,
            // GF-Stunden werden von BR oder GF erfasst (Entscheidungsparteien).
            DpaCapability::RECORD_GF_HOURS => $actor->party === DpaParty::BR || $actor->party === DpaParty::GF,
            // Fall-Detailzugriff steht jedem aufgelösten DPA-Akteur offen; die
            // sichtbaren Felder richtet sich nach der fallbezogenen Feldfreigabe.
            DpaCapability::CASE_READ => true,
            // Beiträge: BR verwaltet den Fall, DPA-Mitglieder nur eigene Fälle,
            // die zugeordnete EB nur ihre Stellungnahme (feldweise in CaseFile).
            DpaCapability::CONTRIBUTE_WRITE => $actor->party === DpaParty::BR
                || ($case !== null && $this->isOwnCase($actor, $case))
                || ($case !== null && $this->isAssignedEb($actor, $case)),
            // Abschluss/Wiedereröffnung bestätigen die Entscheidungsparteien (BR/GF).
            DpaCapability::CONTRIBUTE_EXECUTE => $actor->party === DpaParty::BR || $actor->party === DpaParty::GF,
            DpaCapability::EB_STATEMENT => $case !== null && $this->isAssignedEb($actor, $case),
            default => false,
        };
    }

    public function assert(string $capability, DpaActor $actor, ?CaseFile $case = null): void
    {
        if (!$this->can($capability, $actor, $case))
        {
            throw new DomainException('Die Capability ' . $capability . ' ist für diesen Akteur nicht freigegeben.');
        }
    }

    private function isOwnCase(DpaActor $actor, CaseFile $case): bool
    {
        $employeeUid = $case->snapshot()['employee_uid'] ?? null;
        return is_string($employeeUid) && $employeeUid === $actor->uid;
    }

    private function isAssignedEb(DpaActor $actor, CaseFile $case): bool
    {
        if ($actor->party !== DpaParty::EB)
        {
            return false;
        }
        $ebUid = $case->snapshot()['eb_uid'] ?? null;
        return is_string($ebUid) && $ebUid !== '' && $ebUid === $actor->uid;
    }
}
