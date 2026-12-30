<?php

declare(strict_types=1);

namespace OCA\FlzDpa\Service;

use DateTimeImmutable;
use DomainException;
use InvalidArgumentException;
use OCA\FlzDpa\Domain\CaseField;
use OCA\FlzDpa\Domain\CaseFile;
use OCA\FlzDpa\Domain\DpaActor;
use OCP\AppFramework\Utility\ITimeFactory;

/**
 * Session-gebundene Anwendungsschicht für den In-Memory-Fallstand.
 * Es gibt bewusst keinen übergebenen Benutzer- oder Parteiparameter.
 * Persistente Atomizität, Objektauflösung, Audit und HTTP/CSRF sind noch
 * nicht integriert; dieser Service ist kein öffentlicher Endpunkt.
 */
final class DpaCaseService
{
    public function __construct(
        private readonly DpaRoleResolver $roles,
        private readonly InstanceTimezone $timezone,
        private readonly ITimeFactory $clock,
        private readonly array $additionalStatuses = [],
    )
    {
    }

    /**
     * @param array|string $employeeGroups ein AS-Team oder mehrere AS-Teams (Liste)
     * @param array{complaint_about?:list<string>,problem_kind?:?string,keywords?:?string,recorded_by?:?string} $intake
     */
    public function openCase(string $employeeUid, array|string $employeeGroups, string $ebUid, ?DateTimeImmutable $reportedAt = null, bool $dMarked = false, array $intake = []): CaseFile
    {
        $actor = $this->actor();
        $now = $this->now();
        $reportedAt ??= $now;
        if ($reportedAt > $now)
        {
            throw new InvalidArgumentException('Ein Beschwerdezeitpunkt darf nicht in der Zukunft liegen.');
        }
        $groups = is_array($employeeGroups) ? $employeeGroups : [$employeeGroups];
        return new CaseFile($employeeUid, $this->timezone->toUtc($reportedAt), $actor, $this->additionalStatuses, $groups, $ebUid, true, $dMarked, null, $intake, $dMarked ? $now : null);
    }

    public function view(CaseFile $case): array
    {
        $projection = $case->view($this->actor());
        foreach (['reported_at', 'closed_at'] as $field)
        {
            if (isset($projection[$field]))
            {
                $projection[$field] = $this->timezone->format(new DateTimeImmutable($projection[$field]));
            }
        }
        // Beitrags-/Berichts-Zeitstempel in der Instanz-Zeitzone ausweisen.
        foreach ($projection as $field => $value)
        {
            if (!is_array($value) || $value === [] || !isset($value[0]['created_at']))
            {
                continue;
            }
            foreach ($value as $i => $entry)
            {
                if (is_string($entry['created_at'] ?? null))
                {
                    $projection[$field][$i]['created_at'] = $this->timezone->format(new DateTimeImmutable($entry['created_at']));
                }
            }
        }
        return $projection;
    }

    public function recordBrHours(CaseFile $case, int $expectedRevision, string $month, int $hundredths, ?string $determinedAt = null): void
    {
        $case->recordBrHours($this->actor(), $expectedRevision, $month, $hundredths, $determinedAt);
    }

    public function recordGfHours(CaseFile $case, int $expectedRevision, string $month, int $hundredths, ?string $determinedAt = null): void
    {
        $case->recordGfHours($this->actor(), $expectedRevision, $month, $hundredths, $determinedAt);
    }

    public function addContribution(CaseFile $case, int $expectedRevision, CaseField $field, string $text): int
    {
        return $case->addContribution($this->actor(), $expectedRevision, $field, $text, $this->now());
    }

    public function reviseContribution(CaseFile $case, int $expectedRevision, int $id, string $text): void
    {
        $case->reviseContribution($this->actor(), $expectedRevision, $id, $text);
    }

    public function setDocumentationRequired(CaseFile $case, int $expectedRevision, bool $required): void
    {
        $case->setDocumentationRequired($this->actor(), $expectedRevision, $required);
    }

    public function setDMarked(CaseFile $case, int $expectedRevision, bool $marked): void
    {
        $case->setDMarked($this->actor(), $expectedRevision, $marked, $this->now());
    }

    /** Verlängerung (weitere Absicherung) festhalten; Geltungsmonat siehe DpaCaseStoreService. */
    public function addExtension(CaseFile $case, int $expectedRevision, string $note, string $appliesMonth): void
    {
        $case->addExtension($this->actor(), $expectedRevision, $note, $appliesMonth, $this->now());
    }

    /**
     * @param array{type?:string,hours_hundredths?:?int,gross_cents?:?int,capacity_hundredths?:?int}|null $security
     */
    public function setSecurity(CaseFile $case, int $expectedRevision, ?array $security): void
    {
        $case->setSecurity($this->actor(), $expectedRevision, $security);
    }

    public function releaseField(CaseFile $case, int $expectedRevision, CaseField $field): void
    {
        $case->releaseField($this->actor(), $expectedRevision, $field);
    }

    public function revokeField(CaseFile $case, int $expectedRevision, CaseField $field): void
    {
        $case->revokeField($this->actor(), $expectedRevision, $field);
    }

    public function confirmClosure(CaseFile $case, int $expectedRevision, string $reason): void
    {
        $case->confirmClosure($this->actor(), $expectedRevision, $reason, $this->now());
    }

    public function confirmReopening(CaseFile $case, int $expectedRevision): void
    {
        $case->confirmReopening($this->actor(), $expectedRevision);
    }

    public function withdrawConfirmation(CaseFile $case, int $expectedRevision): void
    {
        $case->withdrawConfirmation($this->actor(), $expectedRevision);
    }

    public function setCaseStatus(CaseFile $case, int $expectedRevision, string $status): void
    {
        $case->setStatus($this->actor(), $expectedRevision, $status);
    }

    public function pauseCase(CaseFile $case, int $expectedRevision): void
    {
        $case->pause($this->actor(), $expectedRevision);
    }

    public function resumeCase(CaseFile $case, int $expectedRevision): void
    {
        $case->resume($this->actor(), $expectedRevision);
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
