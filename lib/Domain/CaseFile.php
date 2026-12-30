<?php

declare(strict_types=1);

namespace OCA\FlzDpa\Domain;

use DateTimeImmutable;
use DomainException;
use InvalidArgumentException;

/**
 * Zusammenhängender Fallstand ohne Persistenz, Endpunkte oder Auditablage.
 * Alle veränderlichen Teile bleiben gekapselt, damit Inhaltsänderungen
 * offene Bestätigungen und überholte Feldfreigaben verlässlich entwerten.
 */
final class CaseFile
{
    private const CLOSURE_REASONS = ['agreement', 'departure'];

    /** „Beschwerde über“-Kategorien des Aufnahmeformulars (technische Schlüssel). */
    public const COMPLAINT_ABOUT = ['monthly_volume', 'lage_monthly', 'lage_weekly', 'lage_daily', 'daily_length', 'daily_distribution', 'other'];
    /** Problemarten des Aufnahmeformulars: Erst-/Folge-/Dauerproblem. */
    public const PROBLEM_KINDS = ['erstproblem', 'folgeproblem', 'dauerproblem'];
    private const EMPTY_INTAKE = ['complaint_about' => [], 'problem_kind' => null, 'keywords' => null, 'recorded_by' => null, 'continuation_of' => null];

    /** Vollständiger interner Zustand; niemals unmittelbar als API-Ausgabe verwenden. */
    public function snapshot(): array
    {
        return [
            'schema_version' => 1,
            'employee_uid' => $this->employeeUid,
            'employee_group' => implode(', ', $this->employeeGroups),
            'employee_groups' => array_values($this->employeeGroups),
            'reported_at' => $this->reportedAt->format('Y-m-d\TH:i:s.uP'),
            'opened_by' => $this->openedBy->uid,
            'eb_uid' => $this->ebUid,
            'eb_statement_pending' => $this->ebStatementPending,
            'd_marked' => $this->dMarked,
            'd_marked_at' => $this->dMarkedAt?->format('Y-m-d\\TH:i:s.uP'),
            'security' => $this->security,
            'revision' => $this->revision,
            'lifecycle' => $this->lifecycle->snapshot(),
            'monthly_hours' => $this->hours->snapshot(),
            'hours_authors' => $this->hoursAuthors,
            'released_fields' => $this->disclosure->snapshot(),
            'contributions' => array_values($this->contributions),
            'documentation_required' => $this->documentationRequired,
            'closure_reason' => $this->closureReason,
            'pending_closure_reason' => $this->pendingClosureReason,
            'pending_actor_ids' => $this->pendingActorIds,
            'intake' => $this->intake,
            'extensions' => array_values($this->extensions),
        ];
    }

    public static function fromSnapshot(array $state, array $additionalStatuses = []): self
    {
        // Alt-Snapshots ohne Intake-Schlüssel bleiben gültig (leere Aufnahmefelder).
        $state['intake'] ??= self::EMPTY_INTAKE;
        // Alt-Snapshots ohne d_marked_at hydratisieren mit null.
        $state['d_marked_at'] ??= null;
        // Alt-Snapshots ohne extensions hydratisieren mit leerer Liste.
        $state['extensions'] ??= [];
        // Alt-Snapshots ohne employee_groups hydratisieren aus dem Legacy-String employee_group.
        $state['employee_groups'] ??= [$state['employee_group']];
        SnapshotValidator::keys($state, [
            'schema_version',
            'employee_uid',
            'employee_group',
            'employee_groups',
            'reported_at',
            'opened_by',
            'eb_uid',
            'eb_statement_pending',
            'd_marked',
            'd_marked_at',
            'security',
            'revision',
            'lifecycle',
            'monthly_hours',
            'hours_authors',
            'released_fields',
            'contributions',
            'documentation_required',
            'closure_reason',
            'pending_closure_reason',
            'pending_actor_ids',
            'intake',
            'extensions',
        ]);
        if ($state['schema_version'] !== 1)
        {
            throw new InvalidArgumentException('Die persistente Fallrepräsentation besitzt eine unbekannte Version.');
        }
        $reportedAt = SnapshotValidator::instant($state['reported_at'], 'reported_at');
        if ($reportedAt === null)
        {
            throw new InvalidArgumentException('Ein persistierter Fall benötigt einen Beschwerdezeitpunkt.');
        }
        SnapshotValidator::text($state['employee_group'], 'employee_group');
        $case = new self(
            SnapshotValidator::text($state['employee_uid'], 'employee_uid'),
            $reportedAt,
            new DpaActor(SnapshotValidator::text($state['opened_by'], 'opened_by'), DpaParty::BR),
            $additionalStatuses,
            SnapshotValidator::stringList($state['employee_groups'], 'employee_groups'),
            SnapshotValidator::text($state['eb_uid'], 'eb_uid'),
            SnapshotValidator::boolean($state['eb_statement_pending'], 'eb_statement_pending'),
            SnapshotValidator::boolean($state['d_marked'], 'd_marked'),
            self::validateSecurity($state['security'] ?? null),
            self::validateIntake($state['intake']),
            SnapshotValidator::instant($state['d_marked_at'], 'd_marked_at'),
        );
        $case->revision = SnapshotValidator::integer($state['revision'], 'revision', 1);
        $case->lifecycle = CaseLifecycle::fromSnapshot(SnapshotValidator::array($state['lifecycle'], 'lifecycle'), $additionalStatuses);
        $case->hours = CaseMonthlyHours::fromSnapshot(SnapshotValidator::array($state['monthly_hours'], 'monthly_hours'));
        $case->disclosure = CaseDisclosure::fromSnapshot(SnapshotValidator::array($state['released_fields'], 'released_fields'));
        $case->documentationRequired = SnapshotValidator::boolean($state['documentation_required'], 'documentation_required');
        $case->restoreHoursAuthors(SnapshotValidator::array($state['hours_authors'], 'hours_authors'));
        $case->restoreContributions(SnapshotValidator::array($state['contributions'], 'contributions'));
        $case->extensions = self::validateExtensions($state['extensions']);
        $case->restoreDecisions($state);
        return $case;
    }

    private int $revision = 1;
    /** @var list<string> AS-Teams der betroffenen Person (mindestens eines) */
    private readonly array $employeeGroups;
    private readonly string $ebUid;
    private bool $ebStatementPending;
    private bool $dMarked;
    private ?DateTimeImmutable $dMarkedAt;
    /** @var array{type:string,hours_hundredths:?int,gross_cents:?int,capacity_hundredths:int,vacation_day_hundredths:?int}|null */
    private ?array $security;
    private CaseLifecycle $lifecycle;
    private CaseMonthlyHours $hours;
    private CaseDisclosure $disclosure;
    private array $hoursAuthors = [];
    private array $contributions = [];
    private bool $documentationRequired = false;
    private ?string $closureReason = null;
    private ?string $pendingClosureReason = null;
    private array $pendingActorIds = [];
    /** Aufnahme-Kernfelder des Beschwerdeformulars; BR-only in der Ansicht. @var array{complaint_about:list<string>,problem_kind:?string,keywords:?string,recorded_by:?string} */
    private array $intake;
    /** Verlängerungen (weitere Absicherung) des Falls; BR-only in der Ansicht. @var list<array{note:string,actor_uid:string,created_at:string,applies_month:string}> */
    private array $extensions = [];

    public function __construct(
        private readonly string $employeeUid,
        private readonly DateTimeImmutable $reportedAt,
        private readonly DpaActor $openedBy,
        private readonly array $additionalStatuses = [],
        array $employeeGroups = [],
        string $ebUid = '',
        bool $ebStatementPending = true,
        bool $dMarked = false,
        ?array $security = null,
        array $intake = [],
        ?DateTimeImmutable $dMarkedAt = null,
    )
    {
        $this->assertBr($openedBy);
        if (trim($employeeUid) === '')
        {
            throw new InvalidArgumentException('Ein Fall benötigt die Kennung der betroffenen Assistenzkraft.');
        }
        $groups = [];
        foreach ($employeeGroups as $group)
        {
            if (!is_string($group) || trim($group) === '')
            {
                throw new InvalidArgumentException('Ein Fall benötigt mindestens ein AS-Team als nicht-leeren Text.');
            }
            $groups[] = trim($group);
        }
        $groups = array_values(array_unique($groups));
        if ($groups === [])
        {
            throw new InvalidArgumentException('Ein Fall benötigt mindestens ein AS-Team der betroffenen Person.');
        }
        if (trim($ebUid) === '')
        {
            throw new InvalidArgumentException('Ein Fall benötigt die Kennung der zuständigen Einsatzbegleitung.');
        }
        $this->employeeGroups = $groups;
        $this->ebUid = $ebUid;
        $this->ebStatementPending = $ebStatementPending;
        $this->dMarked = $dMarked;
        $this->dMarkedAt = $dMarkedAt;
        $this->security = self::validateSecurity($security);
        $this->intake = self::validateIntake($intake);
        $this->lifecycle = new CaseLifecycle($this->additionalStatuses);
        $this->hours = new CaseMonthlyHours();
        $this->disclosure = new CaseDisclosure();
    }

    public function revision(): int
    {
        return $this->revision;
    }

    public function view(DpaActor $actor): array
    {
        $view = ['revision' => $this->revision];
        if ($this->disclosure->canRead(CaseField::EMPLOYEE, $actor->party))
        {
            $view['employee'] = $this->employeeUid;
            $view['employee_group'] = implode(', ', $this->employeeGroups);
            $view['employee_groups'] = array_values($this->employeeGroups);
        }
        if ($actor->party === DpaParty::BR)
        {
            $view['reported_at'] = $this->reportedAt->format(DATE_ATOM);
            $view['opened_by'] = $this->openedBy->uid;
            $view['eb_uid'] = $this->ebUid;
            $view['intake'] = $this->intake;
            $view['extensions'] = array_map(static fn (array $e): array => [
                'note' => $e['note'],
                'actor_uid' => $e['actor_uid'],
                'created_at' => (new DateTimeImmutable($e['created_at']))->format(DATE_ATOM),
                'applies_month' => $e['applies_month'],
            ], $this->extensions);
        }
        $view['eb_statement_pending'] = $this->ebStatementPending;
        if ($this->disclosure->canRead(CaseField::STATUS, $actor->party))
        {
            $view['status'] = $this->lifecycle->status();
            $view['closed_at'] = $this->lifecycle->closedAt()?->format(DATE_ATOM);
            $view['closure_reason'] = $this->closureReason;
        }
        if ($this->disclosure->canRead(CaseField::DOCUMENTATION_REQUIRED, $actor->party))
        {
            $view['documentation_required'] = $this->documentationRequired;
        }
        if ($this->disclosure->canRead(CaseField::D_MARKED, $actor->party))
        {
            $view['d_marked'] = $this->dMarked;
            $view['d_marked_at'] = $this->dMarkedAt?->format(DATE_ATOM);
        }
        if ($this->disclosure->canRead(CaseField::SECURITY, $actor->party))
        {
            $view['security'] = $this->security;
        }

        $months = $this->projectMonths($actor);
        if ($months !== [])
        {
            $view['months'] = $months;
        }
        foreach ($this->contributions as $contribution)
        {
            $field = CaseField::from($contribution['field']);
            $isOwn = $contribution['entered_by'] === $actor->uid;
            // Die EB-Partei darf ihre eigenen Stellungnahmen zum Fall lesen (z. B. nach Hydration);
            // fremd erfasste EB-Stellungnahmen bleiben auch derselben Kennung in anderer Rolle verborgen.
            $mayReadOwn = $isOwn && ($field === CaseField::NEGOTIATION
                || ($field === CaseField::EB_STATEMENT && $actor->party === DpaParty::EB && $actor->uid === $this->ebUid));
            if (!$this->disclosure->canRead($field, $actor->party) && !$mayReadOwn)
            {
                continue;
            }
            if ($field === CaseField::ARGUMENTATION && $actor->party !== DpaParty::BR)
            {
                continue;
            }
            $entry = [
                'id' => $contribution['id'],
                'text' => $contribution['text'],
                'is_own' => $isOwn,
                'created_at' => $contribution['created_at'] ?? null,
            ];
            if ($actor->party === DpaParty::BR)
            {
                $entry['entered_by'] = $contribution['entered_by'];
            }
            $view[$field->value][] = $entry;
        }
        return $view;
    }

    public function recordBrHours(DpaActor $actor, int $expectedRevision, string $month, int $hundredths, ?string $determinedAt = null): void
    {
        $this->assertBr($actor);
        $this->recordHours($actor, $expectedRevision, $month, $hundredths, CaseField::BR_HOURS, $determinedAt);
    }

    public function recordGfHours(DpaActor $actor, int $expectedRevision, string $month, int $hundredths, ?string $determinedAt = null): void
    {
        $this->assertDecisionParty($actor);
        $this->recordHours($actor, $expectedRevision, $month, $hundredths, CaseField::GF_HOURS, $determinedAt);
    }

    public function addContribution(DpaActor $actor, int $expectedRevision, CaseField $field, string $text, ?DateTimeImmutable $now = null): int
    {
        $this->assertEditable($expectedRevision);
        $this->assertContribution($actor, $field, $text);
        if ($field === CaseField::EB_STATEMENT && $actor->uid === $this->ebUid)
        {
            $this->ebStatementPending = false;
        }
        $id = count($this->contributions) + 1;
        $this->contributions[$id] = [
            'id' => $id,
            'field' => $field->value,
            'text' => $text,
            'entered_by' => $actor->uid,
            'created_at' => ($now ?? new DateTimeImmutable('now'))->format('Y-m-d\\TH:i:s.uP'),
        ];
        $this->markChanged($field);
        return $id;
    }

    public function reviseContribution(DpaActor $actor, int $expectedRevision, int $id, string $text): void
    {
        $this->assertEditable($expectedRevision);
        $entry = $this->contributions[$id] ?? null;
        if ($entry === null || $entry['entered_by'] !== $actor->uid)
        {
            throw new DomainException('Nur eigene vorhandene Beiträge können geändert werden.');
        }
        $field = CaseField::from($entry['field']);
        if ($field === CaseField::REPORT_BR || $field === CaseField::REPORT_GF)
        {
            // Ablaufbericht: append-only — alte Einträge bleiben unveränderlich.
            throw new DomainException('Einträge im Ablaufbericht können nicht nachträglich geändert werden.');
        }
        $this->assertContribution($actor, $field, $text);
        if ($entry['text'] === $text)
        {
            return;
        }
        $this->contributions[$id]['text'] = $text;
        $this->markChanged($field);
    }

    public function setDocumentationRequired(DpaActor $actor, int $expectedRevision, bool $required): void
    {
        $this->assertBr($actor);
        $this->assertEditable($expectedRevision);
        if ($this->documentationRequired === $required)
        {
            return;
        }
        $this->documentationRequired = $required;
        $this->markChanged(CaseField::DOCUMENTATION_REQUIRED);
    }

    /** Setzt oder entfernt das D-Merkmal (BR); nur BR, nie an abgeschlossenem Fall. */
    public function setDMarked(DpaActor $actor, int $expectedRevision, bool $marked, ?DateTimeImmutable $now = null): void
    {
        $this->assertBr($actor);
        $this->assertEditable($expectedRevision);
        if ($this->dMarked === $marked)
        {
            return;
        }
        $this->dMarked = $marked;
        // Zeiten, in denen die AS das Merkmal „D“ erhält, werden dokumentiert.
        $this->dMarkedAt = $marked ? ($now ?? new DateTimeImmutable('now')) : null;
        $this->markChanged(CaseField::D_MARKED);
    }

    /**
     * Erfasst die Absicherung des Falls (BR). Stunden-Absicherung: hours_hundredths
     * ist Pflicht, Kapazität wird daraus abgeleitet, wenn nicht explizit gesetzt.
     * Bruttolohn-Absicherung: gross_cents ist Pflicht und die Kapazitätshöhe
     * (capacity_hundredths) muss explizit festgehalten werden. null entfernt die Absicherung.
     *
     * @param array{type?:string,hours_hundredths?:?int,gross_cents?:?int,capacity_hundredths?:?int,vacation_day_hundredths?:?int}|null $security
     */
    public function setSecurity(DpaActor $actor, int $expectedRevision, ?array $security): void
    {
        $this->assertBr($actor);
        $this->assertEditable($expectedRevision);
        $normalized = self::validateSecurity($security);
        if ($normalized === $this->security)
        {
            return;
        }
        $this->security = $normalized;
        $this->markChanged(CaseField::SECURITY);
    }

    /**
     * Hält eine Verlängerung (DPA-Verlängerung / weitere Absicherung) fest (BR).
     * Der Vermerk gilt für den übergebenen Monat (applies_month, YYYY-MM); die
     * Stichtagslogik liegt im Anwendungsservice.
     */
    public function addExtension(DpaActor $actor, int $expectedRevision, string $note, string $appliesMonth, ?DateTimeImmutable $now = null): void
    {
        $this->assertBr($actor);
        $this->assertEditable($expectedRevision);
        $note = trim($note);
        if ($note === '' || strlen($note) > 2000)
        {
            throw new InvalidArgumentException('Die Notiz zur Verlängerung muss ein nicht-leerer Text (max. 2000 Zeichen) sein.');
        }
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $appliesMonth) !== 1)
        {
            throw new InvalidArgumentException('Der Geltungsmonat muss als YYYY-MM übergeben werden.');
        }
        $this->extensions[] = [
            'note' => $note,
            'actor_uid' => $actor->uid,
            'created_at' => ($now ?? new DateTimeImmutable('now'))->format('Y-m-d\\TH:i:s.uP'),
            'applies_month' => $appliesMonth,
        ];
        $this->markChanged(null);
    }

    /**
     * @param mixed $extensions
     * @return list<array{note:string,actor_uid:string,created_at:string,applies_month:string}>
     */
    private static function validateExtensions(mixed $extensions): array
    {
        $list = SnapshotValidator::array($extensions, 'extensions');
        $out = [];
        foreach ($list as $entry)
        {
            $entry = SnapshotValidator::array($entry, 'extensions[]');
            SnapshotValidator::keys($entry, ['note', 'actor_uid', 'created_at', 'applies_month']);
            $createdAt = SnapshotValidator::instant($entry['created_at'], 'extensions[].created_at');
            if ($createdAt === null)
            {
                throw new InvalidArgumentException('Eine Verlängerung benötigt einen Erfassungszeitpunkt.');
            }
            $month = SnapshotValidator::text($entry['applies_month'], 'extensions[].applies_month');
            if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) !== 1)
            {
                throw new InvalidArgumentException('Der Geltungsmonat einer Verlängerung muss YYYY-MM sein.');
            }
            $out[] = [
                'note' => SnapshotValidator::text($entry['note'], 'extensions[].note'),
                'actor_uid' => SnapshotValidator::text($entry['actor_uid'], 'extensions[].actor_uid'),
                'created_at' => $entry['created_at'],
                'applies_month' => $month,
            ];
        }
        return $out;
    }

    /**
     * @param mixed $security
     * @return array{type:string,hours_hundredths:?int,gross_cents:?int,capacity_hundredths:int,vacation_day_hundredths:?int}|null
     */
    private static function validateSecurity(mixed $security): ?array
    {
        if ($security === null)
        {
            return null;
        }
        $security = SnapshotValidator::array($security, 'security');
        // Additiv: older snapshots without the key stay valid (default null = Absicherung ÷ 30).
        $security['vacation_day_hundredths'] ??= null;
        SnapshotValidator::keys($security, ['type', 'hours_hundredths', 'gross_cents', 'capacity_hundredths', 'vacation_day_hundredths']);
        $vacationDay = $security['vacation_day_hundredths'] === null
            ? null
            : SnapshotValidator::integer($security['vacation_day_hundredths'], 'security.vacation_day_hundredths', 1);
        $type = SnapshotValidator::text($security['type'], 'security.type');
        if (!in_array($type, ['hours', 'gross'], true))
        {
            throw new InvalidArgumentException('Die Absicherung muss als Stunden- oder Bruttolohn-Absicherung erfasst werden.');
        }
        if ($type === 'hours')
        {
            $hours = SnapshotValidator::integer($security['hours_hundredths'], 'security.hours_hundredths');
            if ($security['gross_cents'] !== null)
            {
                throw new InvalidArgumentException('Eine Stunden-Absicherung darf keinen Bruttolohn enthalten.');
            }
            $capacity = $security['capacity_hundredths'] === null
                ? $hours
                : SnapshotValidator::integer($security['capacity_hundredths'], 'security.capacity_hundredths');
            return ['type' => 'hours', 'hours_hundredths' => $hours, 'gross_cents' => null, 'capacity_hundredths' => $capacity, 'vacation_day_hundredths' => $vacationDay];
        }
        $gross = SnapshotValidator::integer($security['gross_cents'], 'security.gross_cents', 1);
        if ($security['hours_hundredths'] !== null)
        {
            throw new InvalidArgumentException('Eine Bruttolohn-Absicherung darf keine Stundenzahl enthalten.');
        }
        $capacity = SnapshotValidator::integer($security['capacity_hundredths'], 'security.capacity_hundredths');
        if ($capacity < 1)
        {
            throw new InvalidArgumentException('Bei einer Bruttolohn-Absicherung muss die Kapazitätshöhe explizit festgehalten werden.');
        }
        return ['type' => 'gross', 'hours_hundredths' => null, 'gross_cents' => $gross, 'capacity_hundredths' => $capacity, 'vacation_day_hundredths' => $vacationDay];
    }

    /**
     * Normalisiert die Aufnahme-Kernfelder des Beschwerdeformulars.
     *
     * @param mixed $intake
     * @return array{complaint_about:list<string>,problem_kind:?string,keywords:?string,recorded_by:?string,continuation_of:?int}
     */
    private static function validateIntake(mixed $intake): array
    {
        $intake = SnapshotValidator::array($intake, 'intake');
        $intake += self::EMPTY_INTAKE;
        SnapshotValidator::keys($intake, ['complaint_about', 'problem_kind', 'keywords', 'recorded_by', 'continuation_of']);
        $about = SnapshotValidator::array($intake['complaint_about'], 'intake.complaint_about');
        $categories = [];
        foreach ($about as $category)
        {
            if (!is_string($category) || !in_array($category, self::COMPLAINT_ABOUT, true))
            {
                throw new InvalidArgumentException('Unbekannte Beschwerde-über-Kategorie.');
            }
            $categories[] = $category;
        }
        $problemKind = $intake['problem_kind'];
        if ($problemKind !== null && (!is_string($problemKind) || !in_array($problemKind, self::PROBLEM_KINDS, true)))
        {
            throw new InvalidArgumentException('Unbekannte Problemart (Erst-/Folge-/Dauerproblem).');
        }
        $keywords = self::optionalText($intake['keywords'], 'intake.keywords');
        $recordedBy = self::optionalText($intake['recorded_by'], 'intake.recorded_by');
        $continuationOf = $intake['continuation_of'];
        if ($continuationOf !== null && (!is_int($continuationOf) || $continuationOf < 1))
        {
            throw new InvalidArgumentException('Die Weiterführung muss eine positive Fallkennung sein.');
        }
        return ['complaint_about' => array_values(array_unique($categories)), 'problem_kind' => $problemKind, 'keywords' => $keywords, 'recorded_by' => $recordedBy, 'continuation_of' => $continuationOf];
    }

    private static function optionalText(mixed $value, string $field): ?string
    {
        if ($value === null)
        {
            return null;
        }
        if (!is_string($value) || preg_match('//u', $value) !== 1)
        {
            throw new InvalidArgumentException('Ungültiger Text im Aufnahmefeld ' . $field . '.');
        }
        $trimmed = trim($value);
        return $trimmed === '' ? null : $trimmed;
    }

    public function releaseField(DpaActor $actor, int $expectedRevision, CaseField $field): void
    {
        $this->assertBr($actor);
        $this->assertEditable($expectedRevision);
        $alreadyReleased = $this->disclosure->canRead($field, DpaParty::GF);
        $this->disclosure->release($field, $actor->party);
        if (!$alreadyReleased)
        {
            $this->markChanged();
        }
    }

    public function revokeField(DpaActor $actor, int $expectedRevision, CaseField $field): void
    {
        $this->assertBr($actor);
        $this->assertEditable($expectedRevision);
        if ($this->disclosure->canRead($field, DpaParty::GF))
        {
            $this->disclosure->revoke($field, $actor->party);
            $this->markChanged();
        }
    }

    public function confirmClosure(DpaActor $actor, int $expectedRevision, string $reason, DateTimeImmutable $confirmedAt): void
    {
        $this->assertDecisionParty($actor);
        $this->assertRevision($expectedRevision);
        if ($confirmedAt < $this->reportedAt)
        {
            throw new DomainException('Eine Abschlussbestätigung darf nicht vor dem Beschwerdezeitpunkt liegen.');
        }
        if (!in_array($reason, self::CLOSURE_REASONS, true))
        {
            throw new InvalidArgumentException('Der Abschlussgrund ist unbekannt.');
        }
        if ($this->pendingClosureReason !== null && $this->pendingClosureReason !== $reason)
        {
            throw new DomainException('Beide Parteien müssen denselben Abschlussgrund bestätigen.');
        }
        $this->assertSeparateActors($actor);
        $before = $this->lifecycle->pendingParties();
        $this->lifecycle->confirmClosure($actor->party->value, $confirmedAt);
        if ($this->lifecycle->status() === 'closed')
        {
            $this->closureReason = $reason;
            $this->pendingActorIds = [];
            $this->pendingClosureReason = null;
        }
        elseif ($before === $this->lifecycle->pendingParties())
        {
            return;
        }
        else
        {
            $this->pendingActorIds[$actor->party->value] = $actor->uid;
            $this->pendingClosureReason = $reason;
        }
        $this->revision++;
    }

    public function confirmReopening(DpaActor $actor, int $expectedRevision): void
    {
        $this->assertDecisionParty($actor);
        $this->assertRevision($expectedRevision);
        $this->assertSeparateActors($actor);
        $before = $this->lifecycle->pendingParties();
        $this->lifecycle->confirmReopening($actor->party->value);
        if ($this->lifecycle->status() === 'active')
        {
            $this->closureReason = null;
            $this->pendingActorIds = [];
            $this->ebStatementPending = true;
        }
        elseif ($before === $this->lifecycle->pendingParties())
        {
            return;
        }
        else
        {
            $this->pendingActorIds[$actor->party->value] = $actor->uid;
        }
        $this->revision++;
    }

    /**
     * Explizite Rücknahme einer offenen Bestätigung (Abschluss oder Wiederöffnung)
     * durch die betreffende Partei. No-Op ohne offene Bestätigung.
     */
    public function withdrawConfirmation(DpaActor $actor, int $expectedRevision): void
    {
        $this->assertDecisionParty($actor);
        $this->assertRevision($expectedRevision);
        $before = $this->lifecycle->pendingParties();
        $this->lifecycle->withdrawConfirmation($actor->party->value);
        if ($before === $this->lifecycle->pendingParties())
        {
            return;
        }
        unset($this->pendingActorIds[$actor->party->value]);
        if ($this->pendingActorIds === [])
        {
            $this->pendingClosureReason = null;
        }
        $this->revision++;
    }

    /** Setzt einen konfigurierten zusätzlichen Status; nur BR, nie "closed". */
    public function setStatus(DpaActor $actor, int $expectedRevision, string $status): void
    {
        $this->assertBr($actor);
        $this->assertEditable($expectedRevision);
        $before = $this->lifecycle->status();
        $this->lifecycle->setAdditionalStatus($status);
        if ($before === $this->lifecycle->status())
        {
            return;
        }
        $this->markChanged(CaseField::STATUS);
    }

    public function pause(DpaActor $actor, int $expectedRevision): void
    {
        $this->changeActivity($actor, $expectedRevision, true);
    }

    public function resume(DpaActor $actor, int $expectedRevision): void
    {
        $this->changeActivity($actor, $expectedRevision, false);
    }

    /**
     * Automatische Pausierung im Folgemonat nach dem Beschwerdezeitpunkt, wenn keine
     * DPA-Verlängerung für den laufenden Monat vorliegt. Systemaktion ohne BR-Akteur;
     * ausschließlich dem Hintergrundjob vorbehalten (kein HTTP-Endpunkt).
     */
    public function pauseAutomatically(int $expectedRevision): void
    {
        $this->assertEditable($expectedRevision);
        if ($this->lifecycle->status() !== 'active')
        {
            return;
        }
        $this->lifecycle->pause();
        $this->markChanged(CaseField::STATUS);
    }

    private function changeActivity(DpaActor $actor, int $expectedRevision, bool $pause): void
    {
        $this->assertBr($actor);
        $this->assertEditable($expectedRevision);
        if ($this->lifecycle->status() === ($pause ? 'paused' : 'active'))
        {
            return;
        }
        if ($pause)
        {
            $this->lifecycle->pause();
        }
        else
        {
            $this->lifecycle->resume();
            $this->ebStatementPending = true;
        }
        $this->markChanged(CaseField::STATUS);
    }

    private function recordHours(DpaActor $actor, int $expectedRevision, string $month, int $hundredths, CaseField $field, ?string $determinedAt = null): void
    {
        $this->assertEditable($expectedRevision);
        $source = $field === CaseField::BR_HOURS ? 'br_hundredths' : 'gf_hundredths';
        $before = $this->hours->forMonth($month)[$source] ?? null;
        if (
            $field === CaseField::GF_HOURS
            && $actor->party === DpaParty::GF
            && $before !== null
            && ($this->hoursAuthors[$month][$source] ?? null) !== $actor->uid
        )
        {
            throw new DomainException('GF-Mitglieder dürfen nur ihre eigenen bereits erfassten Stundenwerte ändern.');
        }
        if ($field === CaseField::BR_HOURS)
        {
            $this->hours->recordBrHours($month, $hundredths, $determinedAt);
        }
        else
        {
            $this->hours->recordGfHours($month, $hundredths, $determinedAt);
        }
        if ($before === $hundredths && ($this->hoursAuthors[$month][$source] ?? null) === $actor->uid)
        {
            return;
        }
        $this->hoursAuthors[$month][$source] = $actor->uid;
        $this->markChanged($field);
    }

    private function projectMonths(DpaActor $actor): array
    {
        $projection = [];
        foreach ($this->hours->months() as $month)
        {
            $record = $this->hours->forMonth($month);
            foreach ([CaseField::BR_HOURS, CaseField::GF_HOURS] as $field)
            {
                $source = $field === CaseField::BR_HOURS ? 'br_hundredths' : 'gf_hundredths';
                $isOwn = $field === CaseField::GF_HOURS
                    && $actor->party === DpaParty::GF
                    && ($this->hoursAuthors[$month][$source] ?? null) === $actor->uid;
                if ($record[$source] !== null && ($isOwn || $this->disclosure->canRead($field, $actor->party)))
                {
                    $projection[$month][$source] = $record[$source];
                    $determinedSource = $field === CaseField::BR_HOURS ? 'br_determined_at' : 'gf_determined_at';
                    if (($record[$determinedSource] ?? null) !== null)
                    {
                        $projection[$month][$determinedSource] = $record[$determinedSource];
                    }
                }
            }
        }
        return $projection;
    }

    private function assertContribution(DpaActor $actor, CaseField $field, string $text): void
    {
        self::assertContributionValue($field, $text);
        if ($field === CaseField::ARGUMENTATION)
        {
            $this->assertBr($actor);
        }
        if ($field === CaseField::REPORT_BR)
        {
            $this->assertBr($actor);
        }
        if ($field === CaseField::REPORT_GF && $actor->party !== DpaParty::GF)
        {
            throw new DomainException('Der GF-Ablaufbericht darf nur von der Geschäftsführung befüllt werden.');
        }
        if ($field === CaseField::EB_STATEMENT
            && $actor->party !== DpaParty::BR
            && !($actor->party === DpaParty::EB && $actor->uid === $this->ebUid))
        {
            throw new DomainException('Eine EB-Stellungnahme darf nur der Betriebsrat oder die im Fall festgehaltene Einsatzbegleitung abgeben.');
        }
    }

    private static function assertContributionValue(CaseField $field, string $text): void
    {
        if (!in_array($field, [CaseField::ARGUMENTATION, CaseField::EB_STATEMENT, CaseField::NEGOTIATION, CaseField::REPORT_BR, CaseField::REPORT_GF], true))
        {
            throw new InvalidArgumentException('Dieses Fallfeld ist kein Textbeitrag.');
        }
        if (trim($text) === '' || preg_match('//u', $text) !== 1)
        {
            throw new InvalidArgumentException('Ein Beitrag benötigt einen gültigen nicht leeren Text.');
        }
    }

    private function restoreHoursAuthors(array $authors): void
    {
        $records = $this->hours->snapshot();
        SnapshotValidator::keys($authors, array_keys($records));
        foreach ($records as $month => $values)
        {
            $entry = SnapshotValidator::array($authors[$month], 'hours_authors');
            $sources = array_keys(array_filter($values, static fn (mixed $value, string $key): bool => in_array($key, ['br_hundredths', 'gf_hundredths'], true) && $value !== null, ARRAY_FILTER_USE_BOTH));
            SnapshotValidator::keys($entry, $sources);
            foreach ($entry as $source => $uid)
            {
                $this->hoursAuthors[$month][$source] = SnapshotValidator::text($uid, 'hours_author');
            }
        }
    }

    private function restoreContributions(array $contributions): void
    {
        if (!array_is_list($contributions))
        {
            throw new InvalidArgumentException('Persistierte Beiträge müssen eine geordnete Liste bilden.');
        }
        foreach ($contributions as $index => $entry)
        {
            $entry = SnapshotValidator::array($entry, 'contribution');
            // created_at ist additiv: Alt-Snapshots ohne Erfassungsdatum hydratisieren mit null.
            if (array_diff(['id', 'field', 'text', 'entered_by'], array_keys($entry)) !== []
                || array_diff(array_keys($entry), ['id', 'field', 'text', 'entered_by', 'created_at']) !== [])
            {
                throw new InvalidArgumentException('Ein persistierter Beitrag besitzt unerwartete oder fehlende Felder.');
            }
            $id = SnapshotValidator::integer($entry['id'], 'contribution_id', 1);
            $field = CaseField::tryFrom(SnapshotValidator::text($entry['field'], 'contribution_field'));
            if ($id !== $index + 1 || $field === null)
            {
                throw new InvalidArgumentException('Ein persistierter Beitrag besitzt eine ungültige Zuordnung.');
            }
            $text = SnapshotValidator::text($entry['text'], 'contribution_text');
            self::assertContributionValue($field, $text);
            $createdAt = array_key_exists('created_at', $entry)
                ? SnapshotValidator::instant($entry['created_at'], 'contribution_created_at')
                : null;
            $this->contributions[$id] = [
                'id' => $id,
                'field' => $field->value,
                'text' => $text,
                'entered_by' => SnapshotValidator::text($entry['entered_by'], 'contribution_author'),
                'created_at' => $createdAt?->format('Y-m-d\\TH:i:s.uP'),
            ];
        }
    }

    private function restoreDecisions(array $state): void
    {
        foreach (['closure_reason', 'pending_closure_reason'] as $field)
        {
            if ($state[$field] !== null && !in_array($state[$field], self::CLOSURE_REASONS, true))
            {
                throw new InvalidArgumentException('Ein persistierter Abschlussgrund ist unbekannt.');
            }
        }
        $isClosed = $this->lifecycle->status() === 'closed';
        $pending = $this->lifecycle->pendingParties();
        if (
            $isClosed !== ($state['closure_reason'] !== null)
            || ((!$isClosed && $pending !== []) !== ($state['pending_closure_reason'] !== null))
        )
        {
            throw new InvalidArgumentException('Persistierter Abschlussgrund und Fallstatus widersprechen sich.');
        }
        $actors = SnapshotValidator::array($state['pending_actor_ids'], 'pending_actor_ids');
        SnapshotValidator::keys($actors, $pending);
        foreach ($actors as $party => $uid)
        {
            $this->pendingActorIds[$party] = SnapshotValidator::text($uid, 'confirming_actor');
        }
        $lifecycleState = $this->lifecycle->snapshot();
        foreach (['closed_at', 'first_confirmation_at'] as $field)
        {
            $instant = SnapshotValidator::instant($lifecycleState[$field], $field);
            if ($instant !== null && $instant < $this->reportedAt)
            {
                throw new InvalidArgumentException('Ein persistierter Bestätigungszeitpunkt liegt vor der Beschwerde.');
            }
        }
        $this->closureReason = $state['closure_reason'];
        $this->pendingClosureReason = $state['pending_closure_reason'];
    }

    private function assertBr(DpaActor $actor): void
    {
        if ($actor->party !== DpaParty::BR)
        {
            throw new DomainException('Diese Fallaktion erfordert ein BR-Mitglied im DPA.');
        }
    }

    private function assertDecisionParty(DpaActor $actor): void
    {
        if ($actor->party === DpaParty::OTHER || $actor->party === DpaParty::EB)
        {
            throw new DomainException('Diese Fallaktion erfordert BR oder Geschäftsführung.');
        }
    }

    private function assertRevision(int $expectedRevision): void
    {
        if ($expectedRevision !== $this->revision)
        {
            throw new DomainException('Der Fallstand wurde zwischenzeitlich geändert.');
        }
    }

    private function assertEditable(int $expectedRevision): void
    {
        $this->assertRevision($expectedRevision);
        if ($this->lifecycle->status() === 'closed')
        {
            throw new DomainException('Ein abgeschlossener Fall muss vor einer Bearbeitung gemeinsam wieder geöffnet werden.');
        }
    }

    private function assertSeparateActors(DpaActor $actor): void
    {
        foreach ($this->pendingActorIds as $party => $uid)
        {
            if ($party !== $actor->party->value && $uid === $actor->uid)
            {
                throw new DomainException('Eine Person darf nicht beide Parteien einer gemeinsamen Entscheidung bestätigen.');
            }
        }
    }

    private function markChanged(?CaseField $field = null): void
    {
        if ($field !== null)
        {
            $this->disclosure->revoke($field, DpaParty::BR);
        }
        $this->lifecycle->discardPendingConfirmations();
        $this->pendingActorIds = [];
        $this->pendingClosureReason = null;
        $this->revision++;
    }
}
