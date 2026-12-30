<?php

declare(strict_types=1);

namespace OCA\FlzDpa\PublicApi\V1;

use DomainException;
use InvalidArgumentException;
use OCA\FlzDpa\Db\CaseConflictException;
use OCA\FlzDpa\Service\DpaCaseStoreService;

/**
 * Öffentlicher V1-Vertrag „dpa-extension" (z. B. für brsprechstundenbuch):
 * erfasst eine DPA-Verlängerung („bitte um weitere Absicherung ergänzen")
 * direkt im offenen Fall der betroffenen Assistenzkraft. Der Geltungsmonat
 * richtet sich nach dem einstellbaren Stichtag (Default 15): bis Stichtag
 * aktueller Monat, danach Folgemonat. BR-only; fail-closed (null) bei jedem
 * fachlichen oder technischen Fehler — Consumer behandeln null als
 * „nicht erfasst". Der Vertrag ist additiv: bestehende Felder bleiben erhalten.
 * Nur der erforderliche Consumer-Ausschnitt wird geliefert (keine weiteren
 * Fallinhalte, kein Audit).
 */
final class DpaExtensionProvider
{
    public const CONTRACT = 'dpa-extension';

    public function __construct(
        private readonly DpaCaseStoreService $cases,
    )
    {
    }

    public function contractId(): string
    {
        return self::CONTRACT;
    }

    public function contractVersion(): string
    {
        return Contract::VERSION;
    }

    /**
     * Erfasst eine Verlängerung für die erste offene Fallakte der Person.
     *
     * @return array{case_id:int,revision:int,applies_month:string,note:string}|null
     */
    public function requestExtension(string $employeeUid, string $note): ?array
    {
        try
        {
            $stored = $this->cases->addExtensionForEmployee($employeeUid, $note);
            $extensions = $stored->case->snapshot()['extensions'] ?? [];
            $last = $extensions === [] ? null : $extensions[count($extensions) - 1];
            if (!is_array($last))
            {
                return null;
            }
            return [
                'case_id' => $stored->id,
                'revision' => $stored->revision,
                'applies_month' => (string)($last['applies_month'] ?? ''),
                'note' => (string)($last['note'] ?? ''),
            ];
        }
        catch (DomainException | InvalidArgumentException | CaseConflictException)
        {
            return null;
        }
    }
}
