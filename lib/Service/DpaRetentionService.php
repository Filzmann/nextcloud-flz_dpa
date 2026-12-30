<?php

declare(strict_types=1);

namespace OCA\FlzDpa\Service;

use DateTimeImmutable;
use OCA\FlzDpa\Db\CaseRepository;
use OCP\AppFramework\Utility\ITimeFactory;
use Psr\Log\LoggerInterface;

/**
 * Retention der ersten Ausbaustufe (ZM-02): Falldaten und fallbezogene
 * Zugriffs-/Änderungsprotokolle werden sechs Monate nach dem endgültigen
 * gemeinsamen Abschluss gelöscht. Der Lauf bestimmt bei jedem Aufruf alle
 * fälligen Löschungen neu und ist damit idempotent sowie nach einem Restore
 * erneut ausführbar (abgelaufene Löschungen werden erneut bestimmt).
 * Backups werden infrastrukturell auf maximal ein Jahr begrenzt und liegen
 * außerhalb dieser App.
 */
final class DpaRetentionService
{
    private const RETENTION_MONTHS = 6;

    public function __construct(
        private readonly CaseRepository $repository,
        private readonly ITimeFactory $clock,
        private readonly LoggerInterface $logger,
    )
    {
    }

    public function deleteExpiredCases(): int
    {
        $threshold = (new DateTimeImmutable('@' . $this->clock->getTime()))
            ->modify('-' . self::RETENTION_MONTHS . ' months');
        $deleted = $this->repository->deleteClosedBefore($threshold);
        if ($deleted > 0)
        {
            $this->logger->info('DPA-Retention: überfällige abgeschlossene Fälle samt Audit gelöscht.', ['deleted' => $deleted]);
        }
        return $deleted;
    }
}
