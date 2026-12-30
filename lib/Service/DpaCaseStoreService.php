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
use OCA\FlzDpa\Permission\DpaCapability;
use OCA\FlzDpa\Permission\DpaCapabilityService;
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
    private readonly DpaCapabilityService $capabilities;

    public function __construct(
        private readonly DpaCaseService $cases,
        private readonly CaseRepository $repository,
        private readonly DpaRoleResolver $roles,
        private readonly IUserManager $users,
        private readonly IGroupManager $groups,
        private readonly ITimeFactory $clock,
        private readonly array $caseGroups = [],
        private readonly string $ebGroupId = '',
        private readonly int $extensionCutoffDay = 15,
        private readonly ?DpaNotificationService $notifications = null,
        ?DpaCapabilityService $capabilities = null,
    )
    {
        $this->capabilities = $capabilities ?? new DpaCapabilityService();
    }

    /**
     * @param array|string $employeeGroups ein AS-Team oder mehrere AS-Teams (Liste)
     * @param array{complaint_about?:list<string>,problem_kind?:?string,keywords?:?string,recorded_by?:?string} $intake
     */
    public function openCase(string $employeeUid, array|string $employeeGroups, string $ebUid, ?DateTimeImmutable $reportedAt = null, bool $dMarked = false, array $intake = [], ?int $continuationOf = null): StoredCase
    {
        $actor = $this->actor();
        $this->capabilities->assert(DpaCapability::CASE_CREATE, $actor);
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
        $stored = $this->repository->create($case, $actor, $this->now());
        $this->notifications?->notifyEbNewCase($ebUid, $stored->id);
        return $stored;
    }

    public function load(int $id): StoredCase
    {
        return $this->repository->load($id, $this->actor(), $this->now());
    }

    /** Rollen-scoped Projektion des persistierten Falls; Kennungen um Anzeigenamen ergänzt. */
    public function view(int $id): array
    {
        $actor = $this->actor();
        $this->capabilities->assert(DpaCapability::CASE_READ, $actor);
        $view = $this->cases->view($this->load($id)->case);
        if (is_string($view['employee'] ?? null))
        {
            $view['employee_display_name'] = $this->users->get($view['employee'])?->getDisplayName() ?? $view['employee'];
        }
        if (is_string($view['eb_uid'] ?? null))
        {
            $view['eb_display_name'] = $this->users->get($view['eb_uid'])?->getDisplayName() ?? $view['eb_uid'];
        }
        return $view;
    }

    /**
     * Fallliste mit Leseaudit pro Fall. Nur BR-Mitglieder sehen eine Liste;
     * andere Parteien erhalten ein leeres Array (Detailzugriff nur über show mit Kennung).
     *
     * @return list<array{id:int,revision:int,status:string,employee:string}>
     */
    public function list(): array
    {
        return $this->listPage(0, 0)['cases'];
    }

    /**
     * Paginierte Fallliste (für >100 Fälle mit Nachladen). Nur BR sieht eine Liste.
     *
     * @return array{cases:list<array{id:int,revision:int,status:string,employee:string,employee_display_name:string}>,total:int,limit:int,offset:int}
     */
    public function listPage(int $limit = 50, int $offset = 0): array
    {
        $actor = $this->actor();
        if (!$this->capabilities->can(DpaCapability::CASE_LIST, $actor))
        {
            return ['cases' => [], 'total' => 0, 'limit' => $limit, 'offset' => $offset];
        }
        $limit = $limit > 0 ? min($limit, 200) : 50;
        $offset = max(0, $offset);
        $total = $this->repository->countCases();
        $out = [];
        foreach ($this->repository->listIds($limit, $offset) as $id)
        {
            $stored = $this->repository->load($id, $actor, $this->now());
            $employeeUid = $stored->case->snapshot()['employee_uid'];
            $out[] = [
                'id' => $stored->id,
                'revision' => $stored->revision,
                'status' => $stored->status,
                'employee' => $employeeUid,
                'employee_display_name' => $this->users->get($employeeUid)?->getDisplayName() ?? $employeeUid,
            ];
        }
        return ['cases' => $out, 'total' => $total, 'limit' => $limit, 'offset' => $offset];
    }

    public function recordBrHours(int $id, int $expectedRevision, string $month, int $hundredths, ?string $determinedAt = null): StoredCase
    {
        return $this->mutate($id, $expectedRevision, CaseAuditAction::UPDATE, fn ($case, $actor, $rev) => $this->cases->recordBrHours($case, $rev, $month, $hundredths, $determinedAt), DpaCapability::RECORD_BR_HOURS);
    }

    public function recordGfHours(int $id, int $expectedRevision, string $month, int $hundredths, ?string $determinedAt = null): StoredCase
    {
        return $this->mutate($id, $expectedRevision, CaseAuditAction::UPDATE, fn ($case, $actor, $rev) => $this->cases->recordGfHours($case, $rev, $month, $hundredths, $determinedAt), DpaCapability::RECORD_GF_HOURS);
    }

    public function addContribution(int $id, int $expectedRevision, CaseField $field, string $text): StoredCase
    {
        return $this->mutate($id, $expectedRevision, CaseAuditAction::UPDATE, function ($case, $actor, $rev) use ($field, $text): void {
            $this->cases->addContribution($case, $rev, $field, $text);
        }, DpaCapability::CONTRIBUTE_WRITE);
    }

    public function reviseContribution(int $id, int $expectedRevision, int $contributionId, string $text): StoredCase
    {
        return $this->mutate($id, $expectedRevision, CaseAuditAction::UPDATE, fn ($case, $actor, $rev) => $this->cases->reviseContribution($case, $rev, $contributionId, $text), DpaCapability::CONTRIBUTE_WRITE);
    }

    public function setDocumentationRequired(int $id, int $expectedRevision, bool $required): StoredCase
    {
        return $this->mutate($id, $expectedRevision, CaseAuditAction::UPDATE, fn ($case, $actor, $rev) => $this->cases->setDocumentationRequired($case, $rev, $required), DpaCapability::CASE_MANAGE_WRITE);
    }

    public function releaseField(int $id, int $expectedRevision, CaseField $field): StoredCase
    {
        return $this->mutate($id, $expectedRevision, CaseAuditAction::RELEASE, fn ($case, $actor, $rev) => $this->cases->releaseField($case, $rev, $field), DpaCapability::CASE_MANAGE_WRITE);
    }

    public function revokeField(int $id, int $expectedRevision, CaseField $field): StoredCase
    {
        return $this->mutate($id, $expectedRevision, CaseAuditAction::REVOKE, fn ($case, $actor, $rev) => $this->cases->revokeField($case, $rev, $field), DpaCapability::CASE_MANAGE_WRITE);
    }

    public function confirmClosure(int $id, int $expectedRevision, string $reason): StoredCase
    {
        return $this->mutate($id, $expectedRevision, CaseAuditAction::CONFIRM_CLOSURE, fn ($case, $actor, $rev) => $this->cases->confirmClosure($case, $rev, $reason), DpaCapability::CONTRIBUTE_EXECUTE);
    }

    public function confirmReopening(int $id, int $expectedRevision): StoredCase
    {
        return $this->mutate($id, $expectedRevision, CaseAuditAction::CONFIRM_REOPENING, fn ($case, $actor, $rev) => $this->cases->confirmReopening($case, $rev), DpaCapability::CONTRIBUTE_EXECUTE);
    }

    public function withdrawConfirmation(int $id, int $expectedRevision): StoredCase
    {
        return $this->mutate($id, $expectedRevision, CaseAuditAction::WITHDRAW_CONFIRMATION, fn ($case, $actor, $rev) => $this->cases->withdrawConfirmation($case, $rev), DpaCapability::CASE_MANAGE_DELETE);
    }

    public function setCaseStatus(int $id, int $expectedRevision, string $status): StoredCase
    {
        return $this->mutate($id, $expectedRevision, CaseAuditAction::UPDATE, fn ($case, $actor, $rev) => $this->cases->setCaseStatus($case, $rev, $status), DpaCapability::CASE_MANAGE_EXECUTE);
    }

    public function setDMarked(int $id, int $expectedRevision, bool $marked): StoredCase
    {
        return $this->mutate($id, $expectedRevision, CaseAuditAction::UPDATE, fn ($case, $actor, $rev) => $this->cases->setDMarked($case, $rev, $marked), DpaCapability::CASE_MANAGE_WRITE);
    }

    /**
     * @param array{type?:string,hours_hundredths?:?int,gross_cents?:?int,capacity_hundredths?:?int}|null $security
     */
    public function setSecurity(int $id, int $expectedRevision, ?array $security): StoredCase
    {
        return $this->mutate($id, $expectedRevision, CaseAuditAction::UPDATE, fn ($case, $actor, $rev) => $this->cases->setSecurity($case, $rev, $security), DpaCapability::CASE_MANAGE_WRITE);
    }

    public function pauseCase(int $id, int $expectedRevision): StoredCase
    {
        return $this->mutate($id, $expectedRevision, CaseAuditAction::PAUSE, fn ($case, $actor, $rev) => $this->cases->pauseCase($case, $rev), DpaCapability::CASE_MANAGE_EXECUTE);
    }

    /**
     * Hält eine Verlängerung (DPA-Verlängerung / weitere Absicherung) im Fall fest (BR).
     * Geltungsmonat: bis zum einstellbaren Stichtag (Default 15.) der aktuelle Monat,
     * danach der Folgemonat — gerechnet in der Instanz-Zeitzone.
     */
    public function addExtension(int $id, int $expectedRevision, string $note): StoredCase
    {
        $appliesMonth = $this->appliesMonth($this->now());
        $stored = $this->mutate($id, $expectedRevision, CaseAuditAction::UPDATE, fn ($case, $actor, $rev) => $this->cases->addExtension($case, $rev, $note, $appliesMonth), DpaCapability::CASE_MANAGE_WRITE);
        $ebUid = $stored->case->snapshot()['eb_uid'] ?? null;
        if (is_string($ebUid) && $ebUid !== '')
        {
            $this->notifications?->notifyEbExtension($ebUid, $stored->id);
        }
        return $stored;
    }

    /**
     * Verlängerung über die öffentliche V1-Schnittstelle (z. B. Eintragsart
     * „DPA-Verlängerung“ im Sprechstundenbuch): hängt den Vermerk an den offenen
     * Fall der betroffenen Person an. Nur BR; ohne offenen Fall InvalidArgumentException.
     */
    public function addExtensionForEmployee(string $employeeUid, string $note): StoredCase
    {
        $actor = $this->actor();
        $this->capabilities->assert(DpaCapability::CASE_MANAGE_WRITE, $actor);
        $target = null;
        foreach ($this->repository->listPayloads() as $row)
        {
            $state = $row['payload'];
            if (($state['employee_uid'] ?? null) !== $employeeUid)
            {
                continue;
            }
            if (($state['lifecycle']['status'] ?? 'active') === 'closed')
            {
                continue;
            }
            $target = ['id' => (int)$row['id'], 'revision' => (int)($state['revision'] ?? 1)];
            break;
        }
        if ($target === null)
        {
            throw new InvalidArgumentException('Für diese Person ist kein offener Fall vorhanden.');
        }
        return $this->addExtension($target['id'], $target['revision'], $note);
    }

    /** Geltungsmonat einer Verlängerung: bis Stichtag aktueller Monat, danach Folgemonat. */
    private function appliesMonth(DateTimeImmutable $now): string
    {
        $cutoff = min(28, max(1, $this->extensionCutoffDay));
        $firstOfMonth = new DateTimeImmutable($now->format('Y-m-01'), $now->getTimezone());
        if ((int)$now->format('j') <= $cutoff)
        {
            return $firstOfMonth->format('Y-m');
        }
        return $firstOfMonth->modify('first day of next month')->format('Y-m');
    }

    public function resumeCase(int $id, int $expectedRevision): StoredCase
    {
        return $this->mutate($id, $expectedRevision, CaseAuditAction::RESUME, fn ($case, $actor, $rev) => $this->cases->resumeCase($case, $rev), DpaCapability::CASE_MANAGE_EXECUTE);
    }

    /**
     * Automatische Pausierung (Hintergrundjob): aktive Fälle, deren Beschwerdezeitpunkt
     * in einem früheren Monat liegt und für die keine DPA-Verlängerung mit
     * Geltungsmonat >= laufendem Monat existiert, werden im Folgemonat pausiert.
     * Die Monate werden wie bei der Verlängerungs-Stichtagslogik aus dem UTC-Zeitstempel
     * gebildet. Idempotent; das Audit trägt den System-Akteur. Ein CAS-Konflikt durch
     * eine nebenläufige Änderung wird übersprungen und greift beim nächsten Lauf erneut.
     *
     * @return int Anzahl der in diesem Lauf pausierten Fälle
     */
    public function autoPauseDueCases(): int
    {
        $system = new DpaActor('system', DpaParty::SYSTEM);
        $currentMonth = $this->now()->format('Y-m');
        $paused = 0;
        foreach ($this->repository->listPayloads() as $row)
        {
            $state = $row['payload'];
            if (!is_array($state) || (($state['lifecycle']['status'] ?? 'active') !== 'active'))
            {
                continue;
            }
            $reportedAt = $state['reported_at'] ?? null;
            $reportedMonth = is_string($reportedAt) ? substr($reportedAt, 0, 7) : '';
            if ($reportedMonth === '' || $currentMonth <= $reportedMonth)
            {
                continue;
            }
            $extensions = is_array($state['extensions'] ?? null) ? $state['extensions'] : [];
            $covered = false;
            foreach ($extensions as $extension)
            {
                $appliesMonth = is_array($extension) ? ($extension['applies_month'] ?? '') : '';
                if (is_string($appliesMonth) && $appliesMonth !== '' && $appliesMonth >= $currentMonth)
                {
                    $covered = true;
                    break;
                }
            }
            if ($covered)
            {
                continue;
            }
            try
            {
                $this->mutateAs(
                    $system,
                    (int)$row['id'],
                    (int)($state['revision'] ?? 0),
                    CaseAuditAction::PAUSE,
                    static fn ($case, $actor, $rev) => $case->pauseAutomatically($rev),
                );
                $paused++;
            }
            catch (CaseConflictException)
            {
                continue;
            }
        }
        return $paused;
    }

    /**
     * Lädt den Fall, wendet die Domain-Mutation mit der erwarteten Revision an und
     * speichert atomar per CAS. Schlägt die Mutation oder das CAS fehl, bleibt der
     * persistierte Stand unverändert.
     */
    private function mutate(int $id, int $expectedRevision, CaseAuditAction $action, callable $operation, ?string $capability = null): StoredCase
    {
        return $this->mutateAs($this->actor(), $id, $expectedRevision, $action, $operation, $capability);
    }

    private function mutateAs(DpaActor $actor, int $id, int $expectedRevision, CaseAuditAction $action, callable $operation, ?string $capability = null): StoredCase
    {
        $loaded = $this->repository->load($id, $actor, $this->now());
        if ($expectedRevision !== $loaded->revision)
        {
            throw new CaseConflictException('Die übergebene Revision ist nicht der aktuelle Fallstand.');
        }
        if ($capability !== null)
        {
            $this->capabilities->assert($capability, $actor, $loaded->case);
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
        if (!$this->capabilities->can(DpaCapability::CASE_CREATE, $actor))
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
