<?php

declare(strict_types=1);

namespace OCA\FlzDpa\PublicApi\V1;

use OCA\FlzDpa\Db\CaseRepository;

/**
 * Öffentlicher V1-Vertrag „dpa-case-capacity" (für flz_kapazitaet): liefert die
 * Kapazitätsdatensätze aller D-markierten Fälle mit erfasster Absicherung.
 * Consumer prüfen zuerst die native App-Aktivierung, dann
 * class_exists(Contract::class) und Contract::supports(<version>); eine nicht
 * unterstützte Version ist fail-closed (leere Liste, keine Rechte, keine
 * Fallback-Daten). Der Vertrag ist additiv: bestehende Felder bleiben erhalten.
 * Nur der erforderliche Consumer-Ausschnitt wird geliefert (kein Audit, keine
 * Beiträge, keine BR-Argumentation).
 */
final class DpaCapacityProvider
{
    public const CONTRACT = 'dpa-case-capacity';

    public function __construct(
        private readonly CaseRepository $cases,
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
     * @return array{contract:string,version:string,cases:list<array{case_id:int,employee_uid:string,employee_group:string,status:string,d_marked:bool,security:array{type:string,hours_hundredths:?int,gross_cents:?int,capacity_hundredths:int,vacation_day_hundredths:?int},capacity_hundredths:int,vacation_day_hundredths:?int}>}
     */
    public function capacityRecords(): array
    {
        $records = [];
        foreach ($this->cases->listPayloads() as $row)
        {
            $state = $row['payload'];
            $security = $state['security'] ?? null;
            if (($state['d_marked'] ?? false) !== true || !is_array($security))
            {
                continue;
            }
            $records[] = [
                'case_id' => $row['id'],
                'employee_uid' => (string)$state['employee_uid'],
                'employee_group' => (string)$state['employee_group'],
                'status' => (string)($state['lifecycle']['status'] ?? ''),
                'd_marked' => true,
                'security' => $security,
                'capacity_hundredths' => (int)$security['capacity_hundredths'],
                // Additiv: optionaler Urlaubstagswert pro Fall; null = Default Absicherung ÷ 30.
                'vacation_day_hundredths' => isset($security['vacation_day_hundredths']) && is_int($security['vacation_day_hundredths']) ? $security['vacation_day_hundredths'] : null,
            ];
        }
        return [
            'contract' => self::CONTRACT,
            'version' => Contract::VERSION,
            'cases' => $records,
        ];
    }
}
