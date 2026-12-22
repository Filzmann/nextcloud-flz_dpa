<?php

declare(strict_types=1);

namespace OCA\FlzDpa\Service;

use DateTimeImmutable;
use DomainException;
use InvalidArgumentException;
use OCA\FlzDpa\Db\CaseAuditAction;
use OCA\FlzDpa\Db\CaseConflictException;
use OCA\FlzDpa\Db\CaseRepository;
use OCA\FlzDpa\Db\StoredCase;
use OCA\FlzDpa\Domain\CaseField;
use OCA\FlzDpa\Domain\DpaActor;
use OCA\FlzDpa\Domain\DpaParty;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IGroupManager;
use OCP\IUserManager;

/**
 * Persistierter Anwendungsservice der ersten Ausbaustufe (ZM-02): verbindet den
 * session-gebundenen DpaCaseService mit dem transaktionalen CaseRepository.
 * Der Akteur stammt ausschließlich aus der nativen Session; Mitarbeiterkennungen
 * werden nativ über IUserManager aufgelöst. Jede Mutation verlangt die aktuelle
 * Revision und wird atomar per Compare-and-swap persistiert (CaseConflictException
 * bei veraltetem Stand, ohne Änderung von Fall oder Audit). Lesen und Schreiben
 * erzeugen app-lokales Audit. Noch kein HTTP-Endpunkt.
 */
final class DpaCaseStoreService
{
    public function __construct(
        private readonly DpaCaseService $cases,
        private readonly CaseRepository $repository,
        private readonly DpaRoleResolver $roles,
        private readonly IUserManager $users,
        private readonly IGroupManager $groups,
        private readonly ITimeFactory $clock,
        private readonly array $caseGroups = [],
        private readonly string $ebGroupId = '',
    )
    {
    }

    /**
     * @param array|string $employeeGroups ein AS-Team oder mehrere AS-Teams (Liste)
     * @param array{complaint_about?:list<string>,problem_kind?:?string,keywords?:?string,recorded_by?:?string} $intake
     */
    public function openCase(string $employeeUid, array|string $employeeGroups, string $ebUid, ?DateTimeImmutable $reportedAt = null, bool $dMarked = false, array $intake = [], ?int $continuationOf = null): StoredCase
    {
        $actor = $this->actor();
        if ($continuationOf !== null)
        {
            // Weiterführung: bisheriger Beschreibungstext des Altfalls wird fixiert
            // (unveränderlicher Präfix), nur die Ergänzung wird angehängt.
            $oldKeywords = $this->repository->load($continuationOf, $actor, $this->now())->case->snapshot()['intake']['keywords'] ?? null;
            $prefix = is_string($oldKeywords) ? trim($oldKeywords) : '';
            $addition = is_string($intake['keywords'] ?? null) ? trim($intake['keywords']) : '';
            $intake['keywords'] = $prefix !== '' && $addition !== '' ? $prefix . "\n\n" . $addition : ($prefix !== '' ? $prefix : ($addition !== '' ? $addition : null));
            $intake['continuation_of'] = $continuationOf;
        }
        $employee = $this->users->get($employeeUid);
        if ($employee === null || !$employee->isEnabled())
        {
            throw new InvalidArgumentException('Die betroffene Person muss ein aktives natives Benutzerkonto besitzen.');
        }
        $groups = is_array($employeeGroups) ? $employeeGroups : [$employeeGroups];
        $groups = array_values(array_unique(array_map(static fn ($g) => is_string($g) ? trim($g) : $g, $groups)));
        if ($groups === [] || array_filter($groups, static fn ($g) => !is_string($g) || $g === '') !== [])
        {
            throw new InvalidArgumentException('Es muss mindestens ein AS-Team übergeben werden.');
        }
        foreach ($groups as $group)
        {
            if (!in_array($group, $this->caseGroups, true))
            {
                throw new InvalidArgumentException('Die Assistenzgruppe darf nicht als Fall geführt werden (nicht in der Whitelist des DSB).');
            }
        }
        $eb = $this->users->get($ebUid);
        if ($eb === null || !$eb->isEnabled())
        {
            throw new InvalidArgumentException('Die Einsatzbegleitung muss ein aktives natives Benutzerkonto besitzen.');
        }
        if ($this->ebGroupId === '' || !$this->groups->groupExists($this->ebGroupId) || !$this->groups->isInGroup($ebUid, $this->ebGroupId))
        {
            throw new InvalidArgumentException('Die Einsatzbegleitung muss Mitglied der konfigurierten EB-Gruppe (role_group_eb) sein.');
        }
        $case = $this->cases->openCase($employeeUid, $groups, $ebUid, $reportedAt, $dMarked, $intake);
        return $this->repository->create($case, $actor, $this->now());
    }

    public function load(int $id): StoredCase
    {
        return $this->repository->load($id, $this->actor(), $this->now());
    }

    /** Rollen-scoped Projektion des persistierten Falls. */
    public function view(int $id): array
    {
        return $this->cases->view($this->load($id)->case);
    }

    /**
     * Fallliste mit Leseaudit pro Fall. Nur BR-Mitglieder sehen eine Liste;
     * andere Parteien erhalten ein leeres Array (Detailzugriff nur über show mit Kennung).
     *
     * @return list<array{id:int,revision:int,status:string,employee:string}>
     */
    public function list(): array
    {
        $actor = $this->actor();
        if ($actor->party !== DpaParty::BR)
        {
            return [];
        }
        $out = [];
        foreach ($this->repository->listIds() as $id)
        {
            $stored = $this->repository->load($id, $actor, $this->now());
            $out[] = [
                'id' => $stored->id,
                'revision' => $stored->revision,
                'status' => $stored->status,
                'employee' => $stored->case->snapshot()['employee_uid'],
            ];
        }
        return $out;
    }

    public function recordBrHours(int $id, int $expectedRevision, string $month, int $hundredths): StoredCase
    {
        return $this->mutate($id, $expectedRevision, CaseAuditAction::UPDATE, fn ($case, $actor, $rev) => $this->cases->recordBrHours($case, $rev, $month, $hundredths));
    }

    public function recordGfHours(int $id, int $expectedRevision, string $month, int $hundredths): StoredCase
    {
        return $this->mutate($id, $expectedRevision, CaseAuditAction::UPDATE, fn ($case, $actor, $rev) => $this->cases->recordGfHours($case, $rev, $month, $hundredths));
    }

    public function addContribution(int $id, int $expectedRevision, CaseField $field, string $text): StoredCase
    {
        return $this->mutate($id, $expectedRevision, CaseAuditAction::UPDATE, function ($case, $actor, $rev) use ($field, $text): void {
            $this->cases->addContribution($case, $rev, $field, $text);
        });
    }

    public function reviseContribution(int $id, int $expectedRevision, int $contributionId, string $text): StoredCase
    {
        return $this->mutate($id, $expectedRevision, CaseAuditAction::UPDATE, fn ($case, $actor, $rev) => $this->cases->reviseContribution($case, $rev, $contributionId, $text));
    }

    public function setDocumentationRequired(int $id, int $expectedRevision, bool $required): StoredCase
    {
        return $this->mutate($id, $expectedRevision, CaseAuditAction::UPDATE, fn ($case, $actor, $rev) => $this->cases->setDocumentationRequired($case, $rev, $required));
    }

    public function releaseField(int $id, int $expectedRevision, CaseField $field): StoredCase
    {
        return $this->mutate($id, $expectedRevision, CaseAuditAction::RELEASE, fn ($case, $actor, $rev) => $this->cases->releaseField($case, $rev, $field));
    }

    public function revokeField(int $id, int $expectedRevision, CaseField $field): StoredCase
    {
        return $this->mutate($id, $expectedRevision, CaseAuditAction::REVOKE, fn ($case, $actor, $rev) => $this->cases->revokeField($case, $rev, $field));
    }

    public function confirmClosure(int $id, int $expectedRevision, string $reason): StoredCase
    {
        return $this->mutate($id, $expectedRevision, CaseAuditAction::CONFIRM_CLOSURE, fn ($case, $actor, $rev) => $this->cases->confirmClosure($case, $rev, $reason));
    }

    public function confirmReopening(int $id, int $expectedRevision): StoredCase
    {
        return $this->mutate($id, $expectedRevision, CaseAuditAction::CONFIRM_REOPENING, fn ($case, $actor, $rev) => $this->cases->confirmReopening($case, $rev));
    }

    public function withdrawConfirmation(int $id, int $expectedRevision): StoredCase
    {
        return $this->mutate($id, $expectedRevision, CaseAuditAction::WITHDRAW_CONFIRMATION, fn ($case, $actor, $rev) => $this->cases->withdrawConfirmation($case, $rev));
    }

    public function setCaseStatus(int $id, int $expectedRevision, string $status): StoredCase
    {
        return $this->mutate($id, $expectedRevision, CaseAuditAction::UPDATE, fn ($case, $actor, $rev) => $this->cases->setCaseStatus($case, $rev, $status));
    }

    public function setDMarked(int $id, int $expectedRevision, bool $marked): StoredCase
    {
        return $this->mutate($id, $expectedRevision, CaseAuditAction::UPDATE, fn ($case, $actor, $rev) => $this->cases->setDMarked($case, $rev, $marked));
    }

    /**
     * @param array{type?:string,hours_hundredths?:?int,gross_cents?:?int,capacity_hundredths?:?int}|null $security
     */
    public function setSecurity(int $id, int $expectedRevision, ?array $security): StoredCase
    {
        return $this->mutate($id, $expectedRevision, CaseAuditAction::UPDATE, fn ($case, $actor, $rev) => $this->cases->setSecurity($case, $rev, $security));
    }

    public function pauseCase(int $id, int $expectedRevision): StoredCase
    {
        return $this->mutate($id, $expectedRevision, CaseAuditAction::PAUSE, fn ($case, $actor, $rev) => $this->cases->pauseCase($case, $rev));
    }

    public function resumeCase(int $id, int $expectedRevision): StoredCase
    {
        return $this->mutate($id, $expectedRevision, CaseAuditAction::RESUME, fn ($case, $actor, $rev) => $this->cases->resumeCase($case, $rev));
    }

    /**
     * Lädt den Fall, wendet die Domain-Mutation mit der erwarteten Revision an und
     * speichert atomar per CAS. Schlägt die Mutation oder das CAS fehl, bleibt der
     * persistierte Stand unverändert.
     */
    private function mutate(int $id, int $expectedRevision, CaseAuditAction $action, callable $operation): StoredCase
    {
        $actor = $this->actor();
        $loaded = $this->repository->load($id, $actor, $this->now());
        if ($expectedRevision !== $loaded->revision)
        {
            throw new CaseConflictException('Die übergebene Revision ist nicht der aktuelle Fallstand.');
        }
        $operation($loaded->case, $actor, $expectedRevision);
        if ($loaded->case->revision() === $expectedRevision)
        {
            // No-Op (z. B. Rücknahme ohne offene Bestätigung): nichts persistieren, kein Audit.
            return $loaded;
        }
        return $this->repository->save($loaded, $actor, $action, $this->now());
    }

    /**
     * Personensuche für die Comboboxen des Aufnahmeformulars. Nur die Partei BR
     * darf suchen; deaktivierte Konten werden nie geliefert. onlyEb filtert auf
     * Mitglieder der EB-Gruppe.
     *
     * @return list<array{uid:string,displayName:string}>
     */
    public function searchUsers(string $query, bool $onlyEb): array
    {
        $actor = $this->actor();
        if ($actor->party !== DpaParty::BR)
        {
            throw new DomainException('Die Personensuche steht nur der Partei BR zur Verfügung.');
        }
        $query = trim($query);
        if ($query === '')
        {
            throw new InvalidArgumentException('Die Suchanfrage darf nicht leer sein.');
        }
        $out = [];
        foreach ($this->users->search($query, 20) as $user)
        {
            if (!$user->isEnabled())
            {
                continue;
            }
            if ($onlyEb && ($this->ebGroupId === '' || !$this->groups->isInGroup($user->getUID(), $this->ebGroupId)))
            {
                continue;
            }
            $out[] = [
                'uid' => $user->getUID(),
                'displayName' => $user->getDisplayName(),
                'groups' => $this->groups->getUserGroupIds($user),
            ];
        }
        return $out;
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
