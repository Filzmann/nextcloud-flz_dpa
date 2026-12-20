<?php

declare(strict_types=1);

namespace OCA\FlzDpa\BackgroundJob;

use OCA\FlzDpa\Service\DpaRetentionService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;

/**
 * Täglicher Retention-Lauf (ZM-02): bestimmt bei jedem Lauf alle fälligen
 * Löschungen neu (sechs Monate nach endgültigem Abschluss) und ist damit
 * idempotent sowie nach einem Restore erneut wirksam.
 */
final class DpaRetentionJob extends TimedJob
{
    public function __construct(
        ITimeFactory $time,
        private readonly DpaRetentionService $retention,
    )
    {
        parent::__construct($time);
        $this->setInterval(24 * 60 * 60);
    }

    protected function run($argument): void
    {
        $this->retention->deleteExpiredCases();
    }
}
