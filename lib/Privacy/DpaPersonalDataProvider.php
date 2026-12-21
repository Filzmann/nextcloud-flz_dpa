<?php

declare(strict_types=1);

namespace OCA\FlzDpa\Privacy;

use DomainException;
use InvalidArgumentException;
use OCA\FlzDpa\Db\CaseRepository;
use OCA\FlzDataProtection\PublicApi\V1\PersonalDataEntry;
use OCA\FlzDataProtection\PublicApi\V1\PersonalDataPage;
use OCA\FlzDataProtection\PublicApi\V1\PersonalDataProvider;
use OCA\FlzDataProtection\PublicApi\V1\PersonalDataRequest;
use OCA\FlzDataProtection\PublicApi\V1\ProviderDescriptor;

/**
 * Auskunft (Art. 15) über die eigenen DPA-Fälle des anfragenden
 * Nextcloud-Nutzers: Fälle, in denen die Person die betroffene Assistenzkraft
 * ist, sowie Fälle, die sie eröffnet hat. Beitrags-Freitexte und Audit-Inhalte
 * werden nicht ausgegeben, weil sie Drittpersonen betreffen können; der Status
 * bleibt daher immer 'partial' mit entsprechendem Hinweis.
 */
final class DpaPersonalDataProvider implements PersonalDataProvider
{
    private const CONTENT_RESTRICTIONS = [
        'Freitext-Beiträge der Fallbeteiligten werden nicht ausgegeben, weil sie Drittpersonen betreffen können; nur deren Anzahl erscheint in den Attributen.',
        'Audit-Einträge (Zugriffs- und Änderungsprotokoll) werden nicht inhaltlich ausgegeben; nur deren Anzahl je Fall erscheint in den Attributen.',
        'Dokumentationseinträge der Einsatzbegleitung werden nicht inhaltlich ausgegeben; nur deren Anzahl je Fall erscheint in den Attributen.',
        'Fallfelder, die nicht für die anfragende Partei freigegeben sind, werden nicht ausgegeben.',
    ];

    public function __construct(
        private readonly CaseRepository $cases,
        private readonly ?DpaProcessingMetadataProvider $processingMetadata = null,
        private readonly ?\OCA\FlzDpa\Db\CaseLogRepository $log = null,
    )
    {
    }

    public function descriptor(): ProviderDescriptor
    {
        return new ProviderDescriptor('flz_dpa', 'DPA-Fallsteuerung', '1.0', ['nextcloud-user'], ['personal-data'], 500);
    }

    public function collect(PersonalDataRequest $request): PersonalDataPage
    {
        if ($request->subject()->subjectType() !== 'nextcloud-user')
        {
            return new PersonalDataPage('not_applicable');
        }
        if ($request->cursor() !== null)
        {
            throw new InvalidArgumentException('Die DPA-Fallsteuerung unterstützt kein Cursor-Paging.');
        }
        $uid = $request->subject()->subjectId();
        $ids = array_values(array_unique(array_merge(
            $this->cases->idsForEmployee($uid),
            $this->cases->idsOwnedBy($uid),
        )));
        sort($ids);
        $limited = count($ids) > $request->pageLimit();
        $restrictions = self::CONTENT_RESTRICTIONS;
        if ($limited)
        {
            $restrictions[] = 'Ausgabelimit erreicht; weitere eigene Fälle können vorhanden sein.';
        }
        $policy = $this->casePolicy();
        $recipientCategories = array_column($policy['recipients'], 'category');
        $items = [];
        foreach (array_slice($ids, 0, $request->pageLimit()) as $id)
        {
            $row = $this->cases->rowFor($id);
            if ($row === null)
            {
                continue;
            }
            $payload = json_decode((string)$row['payload'], true);
            if (!is_array($payload))
            {
                continue;
            }
            $items[] = $this->entry((int)$row['id'], $row, $payload, $uid, $recipientCategories, $policy);
        }
        return new PersonalDataPage('partial', $items, $restrictions);
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, mixed> $payload
     * @param list<string> $recipientCategories
     * @param array<string, mixed> $policy
     */
    private function entry(int $id, array $row, array $payload, string $subjectUid, array $recipientCategories, array $policy): PersonalDataEntry
    {
        $reportedAt = $payload['reported_at'] ?? '';
        $lifecycle = is_array($payload['lifecycle'] ?? null) ? $payload['lifecycle'] : [];
        $attributes = [
            'Status' => (string)($lifecycle['status'] ?? $row['state'] ?? ''),
            'Gemeldet am' => $this->dateTime($reportedAt),
            'Anzahl Beiträge' => count($payload['contributions'] ?? []),
            'Anzahl Stunden-Einträge' => count($payload['monthly_hours'] ?? []),
            'Anzahl Audit-Einträge' => $this->cases->countAuditForCase($id),
            'Anzahl Dokumentationseinträge' => $this->log?->countForCase($id) ?? 0,
        ];
        if (($payload['opened_by'] ?? null) === $subjectUid)
        {
            $attributes['Eröffnet von'] = $subjectUid;
        }
        if (($lifecycle['closed_at'] ?? null) !== null)
        {
            $attributes['Abgeschlossen am'] = $this->dateTime($lifecycle['closed_at']);
        }
        if (($payload['closure_reason'] ?? null) !== null)
        {
            $attributes['Abschlussgrund'] = (string)$payload['closure_reason'];
        }
        return new PersonalDataEntry(
            'dpa-fall',
            'Eigener DPA-Fall',
            'fall:' . $id,
            'DPA-Fall vom ' . $this->date($reportedAt),
            is_array($policy['purposes'] ?? null) ? (string)($policy['purposes'][0] ?? 'Bearbeitung des DPA-Falls') : 'Bearbeitung des DPA-Falls',
            'Erfassung durch den Betriebsrat auf Wunsch der Assistenzkraft',
            $recipientCategories,
            (string)($policy['retention']['duration_or_deadline'] ?? ''),
            'Keine Drittlandübermittlung vorgesehen.',
            'Es findet keine automatisierte Entscheidung mit rechtlicher oder vergleichbar erheblicher Wirkung statt.',
            'Beitrags-Freitexte und Audit-Inhalte werden wegen möglichen Drittpersonenbezugs nicht ausgegeben.',
            $attributes,
        );
    }

    /** @return array<string, mixed> */
    private function casePolicy(): array
    {
        $catalog = ($this->processingMetadata ?? new DpaProcessingMetadataProvider())->catalog()->toArray();
        foreach ($catalog['processings'] as $processing)
        {
            if ($processing['processing_id'] === 'dpa_faelle')
            {
                return $processing;
            }
        }
        throw new DomainException('Der Verarbeitungsmetadaten-Katalog ist ungültig.');
    }

    private function date(mixed $value): string
    {
        if ($value instanceof \DateTimeInterface)
        {
            return $value->format('d.m.Y');
        }
        $timestamp = strtotime((string)$value);
        return $timestamp === false ? (string)$value : date('d.m.Y', $timestamp);
    }

    private function dateTime(mixed $value): string
    {
        if ($value instanceof \DateTimeInterface)
        {
            return $value->format('d.m.Y, H:i') . ' Uhr';
        }
        if (is_int($value))
        {
            return date('d.m.Y, H:i', $value) . ' Uhr';
        }
        $timestamp = strtotime((string)$value);
        return $timestamp === false ? (string)$value : date('d.m.Y, H:i', $timestamp) . ' Uhr';
    }
}
