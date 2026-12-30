<?php

declare(strict_types=1);

namespace OCA\FlzDpa\Service;

use DateTimeImmutable;
use DomainException;
use OCA\FlzDpa\Db\CaseLogRepository;
use OCA\FlzDpa\Db\CaseRepository;
use OCA\FlzDpa\Domain\CaseLogEntry;
use OCA\FlzDpa\Domain\DpaActor;
use OCA\FlzDpa\Domain\DpaParty;
use OCP\AppFramework\Utility\ITimeFactory;

/**
 * Manuelle Falldokumentation für D-markierte Fälle: Die Einsatzbegleitung (EB)
 * kann zu einem Fall Einträge erfassen (Einsatz angeboten, Vorstellung erfolgt
 * am, Ergebnis mit optionaler Notiz). Lesen dürfen BR und EB. Jeder Eintrag wird
 * app-lokal auditiert (log_entry_added), ohne die Fall-Revision zu verändern.
 */
final class DpaCaseLogService
{
    public function __construct(
        private readonly CaseRepository $cases,
        private readonly CaseLogRepository $log,
        private readonly DpaRoleResolver $roles,
        private readonly ITimeFactory $clock,
    )
    {
    }

    /**
     * @return array{id:int,case_id:int,kind:string,occurred_at:?string,result:?string,note:?string,actor_uid:string,created_at:int}
     */
    public function addEntry(int $caseId, string $kind, ?string $occurredAt, ?string $result, ?string $note): array
    {
        $actor = $this->actor();
        if ($actor->party !== DpaParty::EB)
        {
            throw new DomainException('Nur Einsatzbegleitungen dürfen Dokumentationseinträge erfassen.');
        }
        $entry = CaseLogEntry::normalize($kind, $occurredAt, $result, $note);
        $at = $this->now();
        if ($entry['occurred_at'] === null)
        {
            $entry['occurred_at'] = $at->format(DATE_ATOM);
        }
        $stored = $this->cases->load($caseId, $actor, $at);
        $row = $this->log->add($caseId, $entry, $actor->uid, $at);
        $this->cases->auditLogEntry($stored, $actor, $at);
        return CaseLogEntry::view($row);
    }

    /**
     * @return list<array{id:int,case_id:int,kind:string,occurred_at:?string,result:?string,note:?string,actor_uid:string,created_at:int}>
     */
    public function listForCase(int $caseId): array
    {
        $actor = $this->actor();
        if (!in_array($actor->party, [DpaParty::BR, DpaParty::EB], true))
        {
            throw new DomainException('Keine Leseberechtigung für die Falldokumentation.');
        }
        $this->cases->load($caseId, $actor, $this->now());
        return array_map(static fn (array $row): array => CaseLogEntry::view($row), $this->log->listForCase($caseId));
    }

    private function actor(): DpaActor
    {
        return $this->roles->currentActor() ?? throw new DomainException('Kein berechtigter DPA-Akteur in der aktuellen Sitzung.');
    }

    private function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('@' . $this->clock->getTime());
    }
}
