<?php

declare(strict_types=1);

namespace OCA\FlzDpa\PublicApi\V1;

use OCA\FlzDpa\Db\CaseRepository;

/**
 * Öffentlicher V1-Vertrag „dpa-d-marked" (für flzplaner, flzcalendar, flz_akut):
 * liefert die UIDs aller D-markierten Fälle — unabhängig davon, ob bereits eine
 * Absicherung erfasst ist — damit Quell-Apps Schichtangebote an D-markierte
 * Assistenzen mitloggen können. Consumer prüfen zuerst die native App-Aktivierung,
 * dann class_exists(Contract::class) und Contract::supports(<version>); eine nicht
 * unterstützte Version ist fail-closed (leere Liste). Der Vertrag ist additiv:
 * bestehende Felder bleiben erhalten. Nur der erforderliche Consumer-Ausschnitt
 * wird geliefert (keine Fallinhalte, kein Audit, keine Beiträge).
 */
final class DpaDMarkProvider
{
    public const CONTRACT = 'dpa-d-marked';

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
     * @return array{contract:string,version:string,uids:list<string>,capacities:array<string,?int>}
     */
    public function dMarkedUids(): array
    {
        $uids = [];
        $capacities = [];
        foreach ($this->cases->listPayloads() as $row)
        {
            $state = $row['payload'];
            if (($state['d_marked'] ?? false) !== true)
            {
                continue;
            }
            $uid = trim((string)($state['employee_uid'] ?? ''));
            if ($uid !== '')
            {
                $uids[$uid] = true;
                $security = $state['security'] ?? null;
                $capacities[$uid] = is_array($security) && isset($security['capacity_hundredths'])
                    ? (int)$security['capacity_hundredths']
                    : null;
            }
        }
        $uids = array_keys($uids);
        sort($uids, SORT_STRING);
        return [
            'contract' => self::CONTRACT,
            'version' => Contract::VERSION,
            'uids' => $uids,
            'capacities' => $capacities,
        ];
    }

    public function isDMarked(string $uid): bool
    {
        $uid = trim($uid);
        if ($uid === '')
        {
            return false;
        }
        return in_array($uid, $this->dMarkedUids()['uids'], true);
    }
}
