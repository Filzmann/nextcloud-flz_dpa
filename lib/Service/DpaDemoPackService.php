<?php

declare(strict_types=1);

namespace OCA\FlzDpa\Service;

use DateTimeImmutable;
use OCA\FlzDpa\AppInfo\Application;
use OCA\FlzDpa\Db\CaseRepository;
use OCA\FlzDpa\Domain\CaseField;
use OCA\FlzDpa\Domain\CaseFile;
use OCA\FlzDpa\Domain\DpaActor;
use OCA\FlzDpa\Domain\DpaParty;
use OCA\FlzDpa\Vendor\Filzmann\Shared\DemoContent\DemoContentPackInterface;
use OCA\FlzDpa\Vendor\Filzmann\Shared\Service\DemoAccountProvisioningService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;

/**
 * Zweck: Installiert die synthetischen Demo-DPA-Fälle (zwei Fälle des Demokontos
 * flz-demo-dpa-br) und räumt sie vollständig wieder auf.
 * Vertrag: Bestehende fremde Konten und schreibgeschützte Gruppen werden vom
 * Provisioning-Preflight vor jeder Änderung abgewiesen.
 * Demo-Content-Vertrag V1 (DC-01): install()/cleanup() wirken ausschließlich auf
 * app-eigene Daten (Fälle des Demokontos in flz_dpa_cases/flz_dpa_audit) und die über
 * die gemeinsame Suite-Demokonto-Registry registrierten Demokonten; setActive() setzt
 * nur den app-eigenen AppConfig-Status. Alle Demo-Daten sind synthetisch und als solche
 * erkennbar (Demokonto-UIDs, synthetische Beschäftigtenkennung, Beiträge mit „Demo:“-Präfix);
 * reale Personendaten werden weder angelegt noch verarbeitet.
 */
final class DpaDemoPackService implements DemoContentPackInterface {
    public const PACK_ID = 'flz_dpa-demo';
    // Reale Rollengruppen statt Demo-Gruppe, damit sie produktiv weiterverwendet werden.
    public const DEMO_GROUP_BR = 'BR-Mitglieder';
    public const DEMO_GROUP_GF = 'GF-AS';
    public const DEMO_GROUP_EB = 'EB';
    public const DEMO_BR_UID = 'flz-demo-dpa-br';
    public const DEMO_GF_UID = 'flz-demo-dpa-gf';
    public const DEMO_EB_UID = 'flz-demo-dpa-eb';
    /** Synthetische Kennung der demo-beschäftigten Person; kein reales Konto. */
    public const DEMO_EMPLOYEE_UID = 'flz-demo-dpa-employee';
    // Reale Rollengruppe der demo-beschäftigten Person (Pflegefachkraft).
    public const DEMO_EMPLOYEE_GROUP = 'PFK';
    private const ACTIVE_KEY = 'demo_content_active';

    public function __construct(
        private DemoAccountProvisioningService $accounts,
        private CaseRepository $cases,
        private IAppConfig $config,
        private ITimeFactory $clock,
    ) {}

    public function packId(): string {
        return self::PACK_ID;
    }

    /**
     * @return array{accounts:array<string,mixed>,cases:list<int>}
     */
    public function install(): array {
        $accounts = $this->accounts->provision(self::PACK_ID, [
            [
                'uid' => self::DEMO_BR_UID,
                'displayName' => 'Demo DPA-Betriebsrat',
                'groups' => [self::DEMO_GROUP_BR],
            ],
            [
                'uid' => self::DEMO_GF_UID,
                'displayName' => 'Demo DPA-Geschäftsführung',
                'groups' => [self::DEMO_GROUP_GF],
            ],
            [
                'uid' => self::DEMO_EB_UID,
                'displayName' => 'Demo DPA-Einsatzbegleitung',
                'groups' => [self::DEMO_GROUP_EB],
            ],
        ]);

        $actor = new DpaActor(self::DEMO_BR_UID, DpaParty::BR);
        $ebActor = new DpaActor(self::DEMO_EB_UID, DpaParty::EB);
        $now = new DateTimeImmutable('@' . $this->clock->getTime());
        $existing = count($this->cases->idsOwnedBy(self::DEMO_BR_UID));
        $caseIds = $this->cases->idsOwnedBy(self::DEMO_BR_UID);
        foreach (self::demoCases() as $index => $demo) {
            if ($index < $existing) {
                continue; // idempotent: vorhandene Demo-Fälle nicht duplizieren
            }
            $case = new CaseFile(self::DEMO_EMPLOYEE_UID, $demo['reported_at'], $actor, [], [self::DEMO_EMPLOYEE_GROUP], self::DEMO_EB_UID);
            $case->recordBrHours($actor, $case->revision(), $demo['month'], $demo['hundredths']);
            $case->addContribution($ebActor, $case->revision(), CaseField::EB_STATEMENT, $demo['contribution']);
            $stored = $this->cases->create($case, $actor, $now);
            $caseIds[] = $stored->id;
        }

        $this->setActive(true);
        return ['accounts' => $accounts, 'cases' => array_values($caseIds)];
    }

    /**
     * Entfernt die app-eigenen Demo-Fälle (samt Audit) des Demokontos und ruft das
     * Cleanup der registrierten Demokonten/Demo-Gruppen des Packs auf. Idempotent;
     * Fremddaten werden weder hier noch im Provisioning-Service angefasst.
     *
     * @return array{deletedCases:int,deletedUsers:int,deletedGroups:int,keptGroups:list<string>}
     */
    public function cleanup(): array {
        $deletedCases = $this->cases->deleteOwnedBy(self::DEMO_BR_UID);
        $accounts = $this->accounts->cleanup(self::PACK_ID);
        $this->setActive(false);
        return ['deletedCases' => $deletedCases] + $accounts;
    }

    public function isActive(): bool {
        return $this->config->getValueBool(Application::APP_ID, self::ACTIVE_KEY, false);
    }

    public function setActive(bool $active): void {
        $this->config->setValueBool(Application::APP_ID, self::ACTIVE_KEY, $active);
    }

    /**
     * Ausschließlich synthetische Demo-Daten; keine realen Personendaten.
     * @return list<array{reported_at:DateTimeImmutable,month:string,hundredths:int,contribution:string}>
     */
    private static function demoCases(): array {
        return [
            [
                'reported_at' => new DateTimeImmutable('2026-12-02T10:00:00+00:00'),
                'month' => '2026-12',
                'hundredths' => 15000,
                'contribution' => 'Demo: Synthetische Schilderung eines Konflikts im Arbeitsalltag (keine reale Person).',
            ],
            [
                'reported_at' => new DateTimeImmutable('2026-12-09T14:30:00+00:00'),
                'month' => '2026-12',
                'hundredths' => 7500,
                'contribution' => 'Demo: Synthetische Nachfrage zur Pausenregelung (keine reale Person).',
            ],
        ];
    }
}
